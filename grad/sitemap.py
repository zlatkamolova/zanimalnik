"""Rebuild the town's sitemap from the static pages before each upload."""
from html.parser import HTMLParser
from pathlib import Path
import xml.etree.ElementTree as ET

ROOT = Path(__file__).parent / "www"
SITE = "https://grad.zanimalnik.com/"


class Page(HTMLParser):
    def __init__(self):
        super().__init__()
        self.canonicals = []
        self.skip = False

    def handle_starttag(self, tag, attrs):
        data = dict(attrs)
        if tag == "link" and data.get("rel") == "canonical":
            self.canonicals.append(data.get("href"))
        if tag == "meta" and data.get("name", "").lower() == "robots":
            rules = data.get("content", "").lower().replace(",", " ").split()
            if "noindex" in rules or "none" in rules:
                self.skip = True


def build(root=ROOT):
    urls = []
    for path in root.rglob("*.html"):
        page = Page()
        page.feed(path.read_text(encoding="utf-8"))
        if page.skip:
            continue
        relative = path.relative_to(root).as_posix()
        url = SITE + (relative.removesuffix("index.html") if path.name == "index.html" else relative)
        if page.canonicals != [url]:
            raise ValueError(f"{path}: expected one canonical link to {url}")
        urls.append(url)
    if SITE not in urls:
        raise ValueError("Missing indexable town square")
    sitemap = ET.Element("urlset", xmlns="http://www.sitemaps.org/schemas/sitemap/0.9")
    for url in sorted(urls):
        ET.SubElement(ET.SubElement(sitemap, "url"), "loc").text = url
    ET.indent(sitemap)
    (root / "sitemap.xml").write_bytes(ET.tostring(sitemap, encoding="utf-8", xml_declaration=True) + b"\n")


if __name__ == "__main__":
    build()
