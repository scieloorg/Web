"""Run against the local SciELO container with bases_modelo: python3 tests/translate_http_regression.py PORT."""

import sys
import unittest
from html.parser import HTMLParser
from http.client import HTTPConnection
from urllib.parse import parse_qs, urlencode, urlsplit


class Links(HTMLParser):
    def __init__(self, body):
        super().__init__()
        self.links = []
        self.feed(body.decode("utf-8", errors="replace"))

    def handle_starttag(self, tag, attrs):
        href = dict(attrs).get("href", "")
        if tag == "a" and href.startswith("/scieloOrg/php/translateCallAndLog.php?"):
            self.links.append(parse_qs(urlsplit(href).query, keep_blank_values=True))


class TranslationTest(unittest.TestCase):
    def request(self, fields, post=False, cookie=None):
        path = "/scieloOrg/php/translate.php"
        data = urlencode(fields)
        headers = {"Cookie": cookie} if cookie else {}
        conn = HTTPConnection("127.0.0.1", PORT, timeout=30)
        try:
            if post:
                headers["Content-Type"] = "application/x-www-form-urlencoded"
                conn.request("POST", path, data, headers)
            else:
                conn.request("GET", path + "?" + data, headers=headers)
            response = conn.getresponse()
            return response.status, response.getheader("Set-Cookie", ""), Links(response.read()).links
        finally:
            conn.close()

    def test_links_and_cookie(self):
        for lang in ("pt", "en", "es"):
            fields = dict(lang=lang, pid="S0100-879X2007000500003", tlang="en",
                          script="sci_abstract", date='A&B "PID" <2026>')
            status, cookie, links = self.request(fields, post=lang == "es")
            self.assertEqual(status, 200)
            self.assertIn("clientLanguage=" + lang, cookie)
            self.assertIn("HttpOnly", cookie)
            self.assertIn("SameSite=Lax", cookie)
            self.assertEqual({q["translator"][0] for q in links}, {"google", "win"})
            for q in links:
                for key in fields:
                    self.assertEqual(q[key], [fields[key]])
                src = urlsplit(q["url"][0])
                self.assertEqual(src.path, "/scielo.php")
                self.assertEqual(parse_qs(src.query), dict(script=["sci_abstract"], pid=[fields["pid"]],
                                                           lng=[lang], nrm=["iso"], tlng=["en"]))
                self.assertTrue(q["tlang2"][0])

    def test_language_fallback(self):
        status, cookie, links = self.request({"lang": "unsupported"}, cookie="clientLanguage=es")
        self.assertEqual(status, 200)
        self.assertNotIn("clientLanguage=", cookie)
        self.assertEqual(links[0]["lang"], ["es"])
        self.assertEqual(links[0]["script"], ["sci_arttext"])
        status, cookie, links = self.request({}, cookie="clientLanguage=invalid")
        self.assertEqual(status, 200)
        self.assertIn(links[0]["lang"][0], ("pt", "en", "es"))

    def test_invalid_parameters(self):
        for key in ("pid", "script", "tlang"):
            self.assertEqual(self.request({key: 'A & B'})[0], 400)
        self.assertEqual(self.request({"date[]": "a"})[0], 400)


if __name__ == "__main__":
    PORT = int(sys.argv.pop(1))
    unittest.main()
