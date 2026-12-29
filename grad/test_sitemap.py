import json
import re
from tempfile import TemporaryDirectory
import unittest
from xml.etree import ElementTree as ET

from pathlib import Path
from sitemap import build, ROOT, SITE


def urls(root):
    return [e.text for e in ET.parse(root / 'sitemap.xml').iterfind('.//{http://www.sitemaps.org/schemas/sitemap/0.9}loc')]


class SitemapTest(unittest.TestCase):
    def test_public_pages(self):
        links = urls(ROOT)
        self.assertIn('Sitemap: ' + SITE + 'sitemap.xml', (ROOT / 'robots.txt').read_text())
        self.assertTrue({SITE + slug for slug in ['', 'akademia/', 'atelie/', 'detektivi/', 'magazin/']} <= set(links))
        self.assertEqual(len(links), len(set(links)))
        for link in links:
            self.assertTrue(link.startswith(SITE) and '?' not in link and '#' not in link)
            page = ROOT / link.removeprefix(SITE)
            source = (page / 'index.html' if page.is_dir() else page).read_text()
            info = json.loads(re.search(r'<script type="application/ld\+json">(.*?)</script>', source, re.S)[1])
            self.assertEqual(info['url'], link)
            self.assertIn('name="description" content="' + info['description'] + '"', source)
            self.assertTrue(info['isAccessibleForFree'])
            if link == SITE:
                self.assertEqual(info['@type'], 'WebSite')
            else:
                self.assertIn('LearningResource', info['@type'])
                self.assertEqual(info['typicalAgeRange'], '6-9')

    def test_new_and_private_pages(self):
        with TemporaryDirectory() as tmp:
            root = Path(tmp)
            for name in ['index.html', 'new/index.html', 'new/demo.html']:
                page = root / name
                page.parent.mkdir(exist_ok=True)
                page.write_text(f'<link rel="canonical" href="{SITE}{name.removesuffix("index.html")}">')
            (root / 'hidden.html').write_text('<meta name="robots" content="noindex, nofollow">')
            build(root)
            self.assertEqual(urls(root), [SITE, SITE+'new/', SITE+'new/demo.html'])
            (root / 'new/index.html').write_text('<link rel="canonical" href="https://zanimalnik.com/">')
            with self.assertRaises(ValueError):
                build(root)


if __name__ == '__main__':
    unittest.main()
