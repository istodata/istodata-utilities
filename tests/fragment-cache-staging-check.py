"""Locate an explicitly selected element in saved HTML without network access."""
from html.parser import HTMLParser
import re

VOID_TAGS = {
    "area", "base", "br", "col", "embed", "hr", "img", "input", "link",
    "meta", "param", "source", "track", "wbr",
}


class TargetParser(HTMLParser):
    def __init__(self, element_id):
        if not re.fullmatch(r'[a-zA-Z0-9_-]+', element_id):
            raise ValueError('Specify a fixture element ID')
        self.element_id = element_id
        super().__init__(convert_charrefs=False)
        self.depth = 0
        self.start = None
        self.end = None

    def handle_starttag(self, tag, attrs):
        if self.end is not None:
            return
        values = dict(attrs)
        if self.start is None:
            if values.get("data-id") != self.element_id:
                return
            self.start = self.getpos()
            self.depth = 1
        elif tag not in VOID_TAGS:
            self.depth += 1

    def handle_startendtag(self, tag, attrs):
        if self.start is None and dict(attrs).get("data-id") == self.element_id:
            raise AssertionError("Target is unexpectedly self-closing")

    def handle_endtag(self, tag):
        if self.start is None or self.end is not None:
            return
        self.depth -= 1
        if self.depth == 0:
            self.end = self.getpos()


def offset(html, position):
    line, column = position
    lines = html.splitlines(keepends=True)
    return sum(map(len, lines[: line - 1])) + column


if __name__ == '__main__':
    raise SystemExit('Offline library only. See tests/README.md and ISTODATA Infrastructure for approved dev access.')
