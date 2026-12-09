"""The audited WPML exception must not hide rendering or asset regressions."""

import json
import unittest
from email.utils import formatdate

from staging_inline_parity import capture_inline


CAPTURED_AT = 1760000000


def expiry_after(seconds):
    return formatdate(CAPTURED_AT + seconds, usegmt=True)


def page(expiry, language='el', style='color:red'):
    data = {'wp-wpml_current_language': {'value': language, 'expires': expiry, 'path': '/'}}
    return (
        f'<style>{style}</style>\n'
        f'<script id="wpml-cookie-js-extra">var wpml_cookies = {json.dumps(data)};</script>\n'
        '<script id="native" type="text/javascript">window.native=1</script>'
    )


class InlineParity(unittest.TestCase):
    def test_fresh_expiry_only_is_audited(self):
        a = capture_inline(page(expiry_after(86400)), captured_at=CAPTURED_AT)
        b = capture_inline(page(expiry_after(86380)), captured_at=CAPTURED_AT)
        self.assertNotEqual(a['raw_sha256'], b['raw_sha256'])
        self.assertEqual(a['comparable_sha256'], b['comparable_sha256'])
        self.assertEqual(len(a['audited_request_time_fields']), 1)

    def test_language_style_script_and_order_remain_significant(self):
        expiry = expiry_after(86400)
        baseline = page(expiry)
        assets = baseline.splitlines()
        reference = capture_inline(baseline, captured_at=CAPTURED_AT)['comparable_sha256']
        for changed in (
            page(expiry, language='en'),
            page(expiry, style='color:blue'),
            baseline.replace('native=1', 'native=2'),
            '\n'.join(reversed(assets)),
        ):
            with self.subTest(changed=changed):
                self.assertNotEqual(reference, capture_inline(changed, captured_at=CAPTURED_AT)['comparable_sha256'])

    def test_attribute_changes_remain_significant(self):
        baseline = page(expiry_after(86400))
        reference = capture_inline(baseline, captured_at=CAPTURED_AT)['comparable_sha256']
        for old, new in (('id="native"', 'id="renamed"'),
                         ('type="text/javascript"', 'type="module"'),
                         ('<style>', '<style media="print">')):
            with self.subTest(attribute=old):
                changed = baseline.replace(old, new)
                self.assertNotEqual(reference, capture_inline(changed, captured_at=CAPTURED_AT)['comparable_sha256'])

    def test_data_id_does_not_activate_the_expiry_exception(self):
        a = page(expiry_after(86400)).replace('id="wpml-cookie-js-extra"', 'data-id="wpml-cookie-js-extra"')
        b = a.replace(expiry_after(86400), expiry_after(86380))
        first = capture_inline(a, captured_at=CAPTURED_AT)
        second = capture_inline(b, captured_at=CAPTURED_AT)
        self.assertEqual(first['audited_request_time_fields'], [])
        self.assertEqual(second['audited_request_time_fields'], [])
        self.assertNotEqual(first['comparable_sha256'], second['comparable_sha256'])

    def test_stale_missing_or_unexpected_lifetime_is_rejected(self):
        for expiry in (expiry_after(0), expiry_after(864000), 'invalid', None):
            with self.subTest(expiry=expiry), self.assertRaises((AssertionError, ValueError)):
                capture_inline(page(expiry), captured_at=CAPTURED_AT)


if __name__ == '__main__':
    unittest.main()
