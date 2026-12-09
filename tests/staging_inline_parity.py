"""Compare inline assets while auditing WPML cookie expiry."""

import hashlib
import json
import re
import time
from email.utils import parsedate_to_datetime
from html.parser import HTMLParser


class _InlineAssets(HTMLParser):
    def __init__(self, document):
        super().__init__(convert_charrefs=False)
        self.document = document
        self.line_offsets = [0] + [match.end() for match in re.finditer(r'\n', document)]
        self.assets = []
        self.pending = None
        self.feed(document)
        self.close()

    def handle_starttag(self, tag, attrs):
        if tag in ('script', 'style'):
            opening = self.get_starttag_text()
            line, column = self.getpos()
            self.pending = (tag, attrs, opening, self.line_offsets[line - 1] + column + len(opening))

    def handle_startendtag(self, tag, attrs):
        if tag in ('script', 'style'):
            self.assets.append((tag, attrs, self.get_starttag_text(), '', ''))

    def handle_endtag(self, tag):
        if self.pending is None or tag != self.pending[0]:
            return
        _, attrs, opening, body_start = self.pending
        line, column = self.getpos()
        closing_start = self.line_offsets[line - 1] + column
        closing_end = self.document.index('>', closing_start) + 1
        self.assets.append((tag, attrs, opening, self.document[body_start:closing_start],
                            self.document[closing_start:closing_end]))
        self.pending = None


def capture_inline(document, *, captured_at=None):
    """Compare complete asset tags in order, ignoring only WPML's cookie expiry."""
    raw, comparable, audited = [], [], []
    reference_time = time.time() if captured_at is None else captured_at
    for index, (tag, attrs, opening, body, closing) in enumerate(_InlineAssets(document).assets):
        digest = hashlib.sha256((opening + body + closing).encode()).hexdigest()
        raw.append(digest)
        normalized = body
        script_ids = [value for name, value in attrs if name == 'id']
        if tag == 'script' and script_ids == ['wpml-cookie-js-extra']:
            config = re.search(r'var wpml_cookies = (\{[^\n]*\});', body)
            assert config, 'Unrecognized WPML cookie configuration'
            data = json.loads(config[1])
            cookie = data.get('wp-wpml_current_language')
            assert isinstance(cookie, dict), 'WPML language cookie missing'
            expiry = cookie.get('expires')
            assert isinstance(expiry, str), 'WPML expiry missing'
            remaining = parsedate_to_datetime(expiry).timestamp() - reference_time
            assert 86400 - 120 <= remaining <= 86400 + 5, 'Unexpected WPML expiry lifetime'
            encoded = json.dumps(expiry)
            expiry_field = re.search(r'"expires"\s*:\s*(' + re.escape(encoded) + r')', config[1])
            assert expiry_field and config[1].count(encoded) == 1, 'Ambiguous WPML expiry'
            start = config.start(1) + expiry_field.start(1)
            end = config.start(1) + expiry_field.end(1)
            normalized = body[:start] + '"REQUEST_TIME_PLUS_ONE_DAY"' + body[end:]
            audited.append(dict(index=index, script_id='wpml-cookie-js-extra',
                                expiry=expiry, remaining_seconds=remaining, raw_sha256=digest,
                                captured_at=captured_at))
        comparable.append(hashlib.sha256((opening + normalized + closing).encode()).hexdigest())
    return dict(raw_sha256=raw, comparable_sha256=comparable, audited_request_time_fields=audited)
