"""Extract asset tags from saved HTML without network access."""
from hashlib import sha256
from html.parser import HTMLParser


class AssetTags(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=False)
        self.external = []
        self.inline = []
        self.collecting = None
        self.buffer = []

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == "script":
            if values.get("src"):
                self.external.append(("script", values["src"]))
            else:
                self.collecting = ("script", values.get("id", ""), values.get("type", ""))
                self.buffer = []
        if tag == "style":
            self.collecting = ("style", values.get("id", ""), "")
            self.buffer = []
        if tag == "link" and values.get("rel") == "stylesheet" and values.get("href"):
            self.external.append(("style", values["href"]))

    def handle_data(self, data):
        if self.collecting:
            self.buffer.append(data)

    def handle_endtag(self, tag):
        if self.collecting and tag == self.collecting[0]:
            content = "".join(self.buffer)
            self.inline.append((*self.collecting, sha256(content.encode()).hexdigest(), len(content)))
            self.collecting = None
            self.buffer = []


if __name__ == '__main__':
    raise SystemExit('Offline library only. See tests/README.md and ISTODATA Infrastructure for approved dev access.')
