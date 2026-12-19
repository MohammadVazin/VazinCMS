"""Offline tests for the WordPress snapshot CLI."""

import contextlib
from email.message import Message
import importlib.util
import io
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
from urllib.parse import parse_qs, urlsplit
import xml.etree.ElementTree as ET


script = Path(__file__).resolve().parents[1] / "scripts" / "wordpress-export.py"
spec = importlib.util.spec_from_file_location("wp_export", script)
wp = importlib.util.module_from_spec(spec)
spec.loader.exec_module(wp)
SITE = "https://blog.example.test/news"


def post(n, kind="post"):
    return {
        "id": n, "type": kind, "status": "publish", "slug": f"entry-{n}",
        "link": f"{SITE}/?p={n}&lang=fa", "title": {"rendered": "خبر &amp; Review"},
        "content": {"rendered": "<h2>عنوان</h2><p>News &amp; research</p>", "protected": False},
    }


def response(rows, total=None, status=200):
    total = len(rows) if total is None else total
    result = io.BytesIO(json.dumps(rows).encode())
    result.status = status
    result.headers = Message()
    result.headers["Content-Type"] = "application/json; charset=UTF-8"
    result.headers["X-WP-Total"] = str(total)
    result.headers["X-WP-TotalPages"] = str((total + wp.PER_PAGE - 1) // wp.PER_PAGE)
    return result


class WordPressExport(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.path = Path(directory.name) / "snapshot.xml"
        mock = patch.object(wp, "HTTPSConnection")
        self.connection = mock.start()
        self.addCleanup(mock.stop)
        self.client = self.connection.return_value

    def run_cli(self, *responses, site=SITE):
        self.client.getresponse.side_effect = responses
        out, err = io.StringIO(), io.StringIO()
        with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
            code = wp.main([site, str(self.path)])
        return code, out.getvalue(), err.getvalue()

    def test_pagination_origin_and_xml(self):
        with patch.object(wp, "PER_PAGE", 2):
            protected = post(2)
            protected["content"] = {"protected": True, "rendered": "NEVER COPY"}
            code, out, err = self.run_cli(
                response([post(1), protected], 3), response([post(3)], 3),
                response([post(4, "page")]), site=SITE + "/",
            )
        self.assertEqual(code, 0, err)
        report = json.loads(out)
        self.assertEqual((report["posts"], report["pages"], report["protected_skipped"]), (2, 1, 1))
        self.assertEqual(report["wxr_bytes"], self.path.stat().st_size)
        self.assertEqual(self.connection.call_count, 3)
        for call in self.connection.call_args_list:
            self.assertEqual(call.args, ("blog.example.test", None))
            self.assertEqual(call.kwargs["timeout"], wp.TIMEOUT)
        for call, kind, page in zip(self.client.request.call_args_list, ("posts", "posts", "pages"), (1, 2, 1)):
            self.assertEqual(call.args[0], "GET")
            request = urlsplit(call.args[1])
            self.assertEqual(request.path, "/news/wp-json/wp/v2/" + kind)
            self.assertEqual(parse_qs(request.query)["page"], [str(page)])
            self.assertEqual(parse_qs(request.query)["status"], ["publish"])
            self.assertEqual(call.kwargs["headers"], {"Accept": "application/json"})
        data = self.path.read_bytes()
        self.assertNotIn(b"NEVER COPY", data)
        channel = ET.fromstring(data).find("channel")
        ns = {"wp": wp.WP, "content": wp.CONTENT}
        self.assertEqual(channel.findtext("wp:base_blog_url", namespaces=ns), SITE)
        items = channel.findall("item")
        self.assertEqual([it.findtext("wp:post_id", namespaces=ns) for it in items], ["1", "3", "4"])
        self.assertEqual(items[2].findtext("wp:post_type", namespaces=ns), "page")
        self.assertTrue(all(it.findtext("wp:status", namespaces=ns) == "draft" for it in items))
        self.assertEqual(items[0].findtext("title"), "خبر & Review")
        self.assertEqual(items[0].findtext("link"), post(1)["link"])
        self.assertEqual(items[0].findtext("wp:post_name", namespaces=ns), "entry-1")
        self.assertEqual(items[0].findtext("content:encoded", namespaces=ns), post(1)["content"]["rendered"])

    def test_invalid_urls_do_not_connect(self):
        for site in ("http://example.test", "https://user:pass@example.test", SITE + "?token=bad",
                     SITE + "#fragment", SITE + "/%2E%2E/admin", "https:///missing-host"):
            with self.subTest(site=site):
                self.assertEqual(self.run_cli(site=site)[0], 1)
        self.connection.assert_not_called()

    def test_redirect_is_never_followed(self):
        redirect = response([], status=302)
        redirect.headers["Location"] = "https://elsewhere.example.test/"
        self.assertIn("302", self.run_cli(redirect)[2])
        self.assertEqual(self.client.request.call_count, 1)
        self.assertFalse(self.path.exists())

    def test_partial_or_ambiguous_snapshot_is_rejected(self):
        missing = response([post(1)])
        del missing.headers["X-WP-TotalPages"]
        for data in ((missing,), (response([post(1)], 2),), (response([post(1), post(1)]),),
                     (response([dict(post(1), status="private")]),),
                     (response([dict(post(1), content={"rendered": "unknown"})]),),
                     (response([post(1)]), TimeoutError("timed out")),
                     (response([post(1)]), response([], status=403)),
                     (response([]), response([]))):
            with self.subTest(data=data):
                code, _, error = self.run_cli(*data)
                self.assertEqual(code, 1)
                self.assertTrue(error)
                self.assertFalse(self.path.exists())

    def test_size_and_count_limits(self):
        for key in ("MAX_RESPONSE", "MAX_DOWNLOAD", "MAX_WXR", "MAX_ITEMS", "MAX_PAGES"):
            with self.subTest(limit=key), patch.object(wp, key, 1):
                result = self.run_cli(response([post(1), post(2)], 51 if key == "MAX_PAGES" else 2), response([]))
                self.assertEqual(result[0], 1)
                self.assertFalse(self.path.exists())

    def test_empty_collection_and_deterministic_snapshot(self):
        self.assertEqual(self.run_cli(response([]), response([post(41, "page")]))[0], 0)
        original = self.path.read_bytes()
        self.path = self.path.with_name("again.wxr")
        self.assertEqual(self.run_cli(response([]), response([post(41, "page")]))[0], 0)
        self.assertEqual(self.path.read_bytes(), original)

    def test_protected_only_and_invalid_xml(self):
        for content in ({"protected": True}, {"protected": False, "rendered": "invalid\0"}):
            with self.subTest(content=content):
                result = self.run_cli(response([dict(post(1), content=content)]), response([]))
                self.assertEqual(result[0], 1)
                self.assertFalse(self.path.exists())

    def test_existing_destination_is_unchanged(self):
        self.path.write_bytes(b"existing")
        self.assertEqual(self.run_cli()[0], 1)
        self.connection.assert_not_called()
        self.assertEqual(self.path.read_bytes(), b"existing")


if __name__ == "__main__":
    unittest.main()
