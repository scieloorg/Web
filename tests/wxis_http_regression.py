"""Run against a local SciELO container with bases_modelo: python3 tests/wxis_http_regression.py PORT."""

import re
import sys
import unittest
import xml.etree.ElementTree as ET
from http.client import HTTPConnection
from urllib.parse import parse_qs, urlencode, urlsplit


ISSN = "0100-879X"
ISSUE = ISSN + "20070005"
ARTICLE = "S" + ISSUE + "00003"
JOURNAL = b"Brazilian Journal of Medical and Biological Research"
TITLE = "Pipeline for macro- and microarray analyses"


class WxisHttpTest(unittest.TestCase):
    def request(self, path, method="GET", fields=None):
        conn = HTTPConnection("127.0.0.1", PORT, timeout=35)
        try:
            body = urlencode(fields) if fields is not None else None
            headers = {"Content-Type": "application/x-www-form-urlencoded"} if fields is not None else {}
            if getattr(self, "cookie", None):
                headers["Cookie"] = self.cookie
            conn.request(method, path, body, headers)
            response = conn.getresponse()
            if response.getheader("Set-Cookie"):
                self.cookie = response.getheader("Set-Cookie").split(";", 1)[0]
            self.location = response.getheader("Location")
            return response.status, response.read()
        finally:
            conn.close()

    def test_cgi_denied(self):
        for path in ("/cgi-bin/wxis.exe", "/cgi-bin/wxis.exe/iah/",
                     "/cgi-bin/wxis.exe/iah/?IsisScript=iah/admin.xis"):
            for method in ("GET", "POST"):
                with self.subTest(path=path, method=method):
                    status, _ = self.request(path, method)
                    self.assertEqual(status, 403)

    def test_classic_search(self):
        for base, term, expected in (("title", "Brazilian", JOURNAL), ("article", "Pipeline", TITLE.encode())):
            with self.subTest(base=base):
                query = urlencode({"IsisScript": "iah/iah.xis", "base": base, "lang": "i"})
                status, _ = self.request("/cgi-bin/wxis.exe/iah/?" + query)
                self.assertEqual(status, 302)
                target = urlsplit(self.location)
                self.assertEqual(target.path, "/iah/search.php")
                status, form = self.request(target.path + "?" + target.query)
                self.assertEqual(status, 200)
                self.assertIn(b'<form action="/iah/search.php" method="POST">', form)
                status, results = self.request(target.path, "POST", {
                    "base": base, "lang": "i", "exprSearch": term, "conectSearch": "and"
                })
                self.assertEqual(status, 200)
                self.assertIn(expected.lower(), results.lower())

    def test_classic_pagination(self):
        fields = {"base": "article", "lang": "i", "exprSearch": "blood", "conectSearch": "and"}
        status, first = self.request("/iah/search.php", "POST", fields)
        self.assertEqual(status, 200)
        def navigate(body, source, target, pid):
            self.assertIn(f'name="target_page" value="{target}"'.encode(), body)
            token = re.search(rb'name="csrf" value="([^"]+)"', body)[1].decode()
            status, _ = self.request("/iah/search.php", "POST", dict(fields, page=source, target_page=target,
                                                                      csrf=token, **{"references[]": pid}))
            self.assertEqual(status, 303)
            return self.location

        first_pid = re.search(rb'name="references\[\]" value="([^"]+)"', first)[1].decode()
        link = navigate(first, "1", "2", first_pid)
        self.assertEqual(parse_qs(urlsplit(link).query), {k: [v] for k, v in dict(fields, page="2").items()})
        status, second = self.request(link)
        self.assertEqual(status, 200)
        self.assertIn(b"page  2 of 2", second)
        def records(body):
            return set(re.findall(rb"pid=(S[0-9Xx-]{22})", body))
        self.assertEqual(len(records(first)), 10)
        self.assertTrue(records(second))
        self.assertTrue(records(first).isdisjoint(records(second)))
        second_pid = re.search(rb'name="references\[\]" value="([^"]+)"', second)[1].decode()
        status, back = self.request(navigate(second, "2", "1", second_pid))
        self.assertIn(f'checked value="{first_pid}"'.encode(), back)
        self.assertEqual(status, 200)
        self.assertEqual(records(back), records(first))
        status, _ = self.request("/iah/search.php?page=invalid")
        self.assertEqual(status, 400)

    def test_mail_form_and_csrf(self):
        fields = {"base": "article", "exprSearch": "blood", "lang": "i", "page": "2"}
        status, page = self.request("/iah/search.php?" + urlencode(fields))
        self.assertEqual(status, 200)
        self.assertIn(b'name="references[]" value="S0100-879X2007000500017"', page)
        self.assertIn(b'href="#iah-mail"', page)
        self.assertIn(b'name="csrf"', page)
        status, _ = self.request("/iah/search.php", "POST", dict(fields, mail_results="1"))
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
