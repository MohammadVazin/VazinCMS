#!/usr/bin/env python3
"""Export an authorized site's public WordPress REST v2 content for VazinCMS."""

import argparse
import html
from http.client import HTTPException, HTTPSConnection
import json
from pathlib import Path
import sys
from urllib.parse import quote, unquote, urlencode, urlsplit
import xml.etree.ElementTree as ET


PER_PAGE = 50
MAX_ITEMS = 500
MAX_PAGES = 10  # per collection
MAX_RESPONSE = 2_000_000
MAX_DOWNLOAD = 10_000_000
MAX_WXR = 5_000_000
TIMEOUT = 15
WP = "https://wordpress.org/export/1.2/"
CONTENT = "http://purl.org/rss/1.0/modules/content/"


def parse_site(url):
    if any(c.isspace() or ord(c) < 32 or c in "\\?#" for c in url):
        raise ValueError("Use the HTTPS blog URL without a query or fragment.")
    site = urlsplit(url)
    if (site.scheme != "https" or not site.hostname or site.username is not None
            or "%" in site.netloc or site.port == 0):
        raise ValueError("Provide an HTTPS blog URL without credentials.")
    path = unquote(site.path, errors="strict").rstrip("/")
    if (any(s in (".", "..") for s in path.split("/")) or "\\" in path
            or "//" in path or any(ord(c) < 32 for c in path)):
        raise ValueError("Invalid blog path.")
    return site._replace(path=quote(path))


def fetch(site, kind, page, remaining):
    query = urlencode({
        "context": "view", "status": "publish", "order": "asc", "orderby": "id",
        "page": page, "per_page": PER_PAGE, "_fields": "id,type,status,link,slug,title,content",
    })
    path = f"{site.path}/wp-json/wp/v2/{kind}s?{query}"
    connection = HTTPSConnection(site.hostname, site.port, timeout=TIMEOUT)
    try:
        connection.request("GET", path, headers={"Accept": "application/json"})
        response = connection.getresponse()
        if response.status != 200:
            raise ValueError(
                f"{kind}s page {page}: HTTP {response.status}. "
                "Check the canonical blog URL and REST access. Redirects are disabled."
            )
        if response.headers.get_content_type() != "application/json":
            raise ValueError("Expected a WordPress REST JSON response.")
        try:
            total = int(response.headers["X-WP-Total"])
            pages = int(response.headers["X-WP-TotalPages"])
        except (ValueError, TypeError) as error:
            raise ValueError("Missing or invalid WordPress pagination headers.") from error
        limit = min(MAX_RESPONSE, remaining)
        data = response.read(limit + 1)
        if len(data) > limit:
            raise ValueError("REST response or total download exceeds the byte limit.")
        return json.loads(data.decode("utf-8")), total, pages, len(data)
    finally:
        connection.close()


def append_item(channel, row, kind, seen):
    if not isinstance(row, dict) or row.get("type") != kind or row.get("status") != "publish":
        raise ValueError(f"Unexpected or non-public {kind} in REST response.")
    post_id = row.get("id")
    if type(post_id) is not int or post_id <= 0 or post_id in seen:
        raise ValueError("Missing, invalid or duplicate WordPress ID. Retry a stable export.")
    seen.add(post_id)
    content = row.get("content")
    if not isinstance(content, dict) or type(content.get("protected")) is not bool:
        raise ValueError(f"Missing content protection status for {kind} {post_id}.")
    if content["protected"]:
        return False
    title = row.get("title")
    link, slug = row.get("link"), row.get("slug")
    if not isinstance(title, dict) or not all(isinstance(s, str) for s in
            (title.get("rendered"), content.get("rendered"), link, slug)):
        raise ValueError(f"Missing rendered fields for {kind} {post_id}.")
    target = urlsplit(link)
    if (target.scheme not in ("https", "http") or not target.hostname
            or target.username is not None or len(link.encode()) > 1000):
        raise ValueError(f"Invalid permalink for {kind} {post_id}.")
    item = ET.SubElement(channel, "item")
    for key, value in (
        ("title", html.unescape(title["rendered"])), ("link", link),
        ("wp:post_id", str(post_id)), ("wp:post_type", kind), ("wp:post_name", slug),
        ("wp:status", "draft"), ("content:encoded", content["rendered"]),
    ):
        ET.SubElement(item, key).text = value
    return True


def export(url):
    site = parse_site(url)
    rss = ET.Element("rss", {"version": "2.0", "xmlns:wp": WP, "xmlns:content": CONTENT})
    channel = ET.SubElement(rss, "channel")
    for tag in ("title", "link", "wp:base_site_url", "wp:base_blog_url"):
        ET.SubElement(channel, tag).text = site.geturl()
    ET.SubElement(channel, "wp:wxr_version").text = "1.2"
    seen = set()
    report = {"posts": 0, "pages": 0, "protected_skipped": 0, "download_bytes": 0}
    for kind in ("post", "page"):
        expected = None
        for page in range(1, MAX_PAGES + 1):
            rows, total, pages, size = fetch(site, kind, page, MAX_DOWNLOAD - report["download_bytes"])
            report["download_bytes"] += size
            if expected is None:
                expected = total
                if total + len(seen) > MAX_ITEMS or pages > MAX_PAGES:
                    raise ValueError("Export exceeds the item or page limit. Use a smaller WordPress export.")
            if (total < 0 or total != expected or pages != (total + PER_PAGE - 1) // PER_PAGE
                    or not isinstance(rows, list) or len(rows) != min(PER_PAGE, total - (page - 1) * PER_PAGE)):
                raise ValueError(f"Inconsistent pagination on {kind}s page {page}. Retry a stable export.")
            for row in rows:
                key = kind + "s" if append_item(channel, row, kind, seen) else "protected_skipped"
                report[key] += 1
            if page >= pages:
                break
    if report["posts"] + report["pages"] == 0:
        raise ValueError(f"No public content to export. Protected items skipped: {report['protected_skipped']}.")
    data = ET.tostring(rss, encoding="utf-8", xml_declaration=True)
    if len(data) > MAX_WXR:
        raise ValueError(f"WXR exceeds {MAX_WXR} bytes. Export a smaller collection from WordPress.")
    ET.fromstring(data)  # Reject invalid XML characters before creating the destination.
    report.update(wxr_bytes=len(data), max_items=MAX_ITEMS, max_wxr_bytes=MAX_WXR,
                  max_pages_per_collection=MAX_PAGES, max_response_bytes=MAX_RESPONSE,
                  max_download_bytes=MAX_DOWNLOAD)
    return data, report


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("site", help="Canonical HTTPS blog URL, including any subdirectory")
    parser.add_argument("output", type=Path, help="New .xml or .wxr file outside the web root")
    args = parser.parse_args(argv)
    try:
        if args.output.suffix.lower() not in (".xml", ".wxr"):
            raise ValueError("Choose a .xml or .wxr destination.")
        if args.output.exists() or args.output.is_symlink():
            raise ValueError("Destination exists. Choose a new file.")
        data, report = export(args.site)
        with args.output.open("xb") as output:
            output.write(data)
    except (ValueError, HTTPException, OSError, ET.ParseError, RecursionError) as error:
        print(f"WordPress export failed: {error}", file=sys.stderr)
        return 1
    print(json.dumps(report, sort_keys=True))
    return 0


if __name__ == "__main__":
    sys.exit(main())
