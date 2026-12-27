"""Run against a local SciELO container with bases_modelo: python3 tests/wxis_http_regression.py PORT."""

import sys
import unittest
import xml.etree.ElementTree as ET
from http.client import HTTPConnection


ISSN = "0100-879X"
ISSUE = ISSN + "20070005"
ARTICLE = "S" + ISSUE + "00003"
JOURNAL = b"Brazilian Journal of Medical and Biological Research"
TITLE = "Pipeline for macro- and microarray analyses"


class WxisHttpTest(unittest.TestCase):
    def request(self, path, method="GET"):
        conn = HTTPConnection("127.0.0.1", PORT, timeout=35)
        try:
            conn.request(method, path)
            response = conn.getresponse()
            return response.status, response.read()
        finally:
            conn.close()

    def test_cgi_denied(self):
        for path in ("/cgi-bin/wxis.exe", "/cgi-bin/wxis.exe/iah/"):
            for method in ("GET", "POST"):
                with self.subTest(path=path, method=method):
                    status, _ = self.request(path, method)
                    self.assertEqual(status, 403)

    def test_journal_query(self):
        status, page = self.request(f"/scielo.php?script=sci_serial&pid={ISSN}&lng=en")
        self.assertEqual(status, 200)
        self.assertIn(JOURNAL + b" - Home Page", page)

    def test_article_query(self):
        status, page = self.request(f"/scielo.php?script=sci_abstract&pid={ARTICLE}&lng=en")
        self.assertEqual(status, 200)
        self.assertIn(TITLE.encode(), page)

    def test_current_rss(self):
        status, body = self.request(f"/rss.php?pid={ISSN}&lang=en")
        self.assertEqual(status, 200)
        channel = ET.fromstring(body).find("channel")
        self.assertEqual(channel.findtext("title"), JOURNAL.decode())
        self.assertTrue(channel.findall("item"))

    def test_issue_rss(self):
        status, body = self.request(f"/rss.php?pid={ISSUE}&lang=en")
        self.assertEqual(status, 200)
        root = ET.fromstring(body)
        self.assertEqual(root.tag, "rss")
        self.assertEqual(root.findtext("channel/title"), JOURNAL.decode())
        self.assertIn(TITLE, [item.text.strip() for item in root.findall("channel/item/title")])

    def test_bibtex_export(self):
        status, body = self.request(f"/export.php?pid={ARTICLE}&format=BibTex")
        self.assertEqual(status, 200)
        for field in (b"@article{VICENTINI2007", TITLE.encode(), JOURNAL, ARTICLE.encode()):
            self.assertIn(field, body)


if __name__ == "__main__":
    PORT = int(sys.argv.pop(1))
    unittest.main()
