"""Run against the local PHP server: python3 tests/readcube_http_regression.py PORT."""

import sys
import unittest
from html.parser import HTMLParser
from http.client import HTTPConnection
from urllib.parse import urlencode


class Metadata(HTMLParser):
    def __init__(self, body):
        super().__init__()
        self.meta = {}
        self.feed(body)

    def handle_starttag(self, tag, attrs):
        if tag == "meta":
            fields = dict(attrs)
            self.meta[fields.get("name") or fields.get("http-equiv")] = fields["content"]


class ReadCubeTest(unittest.TestCase):
    def request(self, fields, method="GET"):
        conn = HTTPConnection("127.0.0.1", PORT, timeout=10)
        try:
            path = "/readcube/epdf.php"
            query = urlencode(fields)
            if method == "POST":
                conn.request(method, path, query, {"Content-Type": "application/x-www-form-urlencoded"})
            else:
                conn.request(method, path + "?" + query)
            response = conn.getresponse()
            return response.status, Metadata(response.read().decode("utf-8")).meta
        finally:
            conn.close()

    def test_document(self):
        doi = '10.1234/A&B("edição")'
        fields = {"pid": "123", "doi": doi, "pdf_path": "rev/v1/edição A.pdf", "lang": 'pt"BR'}
        expected = "/pdf/rev/v1/edi%C3%A7%C3%A3o%20A.pdf"
        for method in ("GET", "POST"):
            with self.subTest(method=method):
                status, meta = self.request(fields, method)
                self.assertEqual(status, 200)
                self.assertEqual(meta, {"Refresh": "0;URL=" + expected, "PDF_URL": expected,
                                        "DOI": doi, "LANG": fields["lang"]})

    def test_pdf_filename_delimiters(self):
        status, meta = self.request({"pdf_path": 'journal/A&B "notes"#1.pdf'})
        expected = "/pdf/journal/A%26B%20%22notes%22%231.pdf"
        self.assertEqual(status, 200)
        self.assertEqual(meta["PDF_URL"], expected)
        self.assertEqual(meta["Refresh"], "0;URL=" + expected)

    def test_optional_metadata(self):
        self.assertEqual(self.request({"pdf_path": "v1/a.pdf"}),
                         (200, {"Refresh": "0;URL=/pdf/v1/a.pdf", "PDF_URL": "/pdf/v1/a.pdf", "DOI": ""}))

    def test_invalid_input(self):
        for path in ("", "/doc.pdf", "../doc.pdf", "rev/./doc.pdf", "rev/%2e%2e/doc.pdf", "rev\\doc.pdf"):
            with self.subTest(path=path):
                self.assertEqual(self.request({"pdf_path": path}), (400, {}))
        for key in ("pdf_path", "doi", "lang"):
            self.assertEqual(self.request({"pdf_path": "a.pdf", key + "[]": "a"}), (400, {}))


if __name__ == "__main__":
    PORT = int(sys.argv.pop(1))
    unittest.main()
