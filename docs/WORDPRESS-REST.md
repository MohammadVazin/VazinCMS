# Import a public WordPress snapshot

Use this local command to prepare VazinCMS drafts from a WordPress site you own or have permission to migrate. It requires Python 3.10+ and the standard library. The source must have the public WordPress REST API enabled at its canonical HTTPS address.

1. On your computer, open a terminal in the VazinCMS directory. Replace the first argument with the blog URL, including its subdirectory if applicable. Choose a **new** file outside the public web root.

   ```sh
   python3 scripts/wordpress-export.py https://example.org/blog ../snapshot.xml
   ```

2. Read the JSON summary. `posts` and `pages` count exported items. `protected_skipped` counts excluded password-protected items. Check those counts against your source. Keep a separate backup before importing.
3. In a separate VazinCMS test site, open **Content migration**, select the XML file and choose the language. Import the drafts. Inspect formatting, links, slugs and public visibility before deciding whether to publish. Keep PHP DOM enabled for editable structured blocks.

The command only reads [posts](https://developer.wordpress.org/rest-api/reference/posts/) and [pages](https://developer.wordpress.org/rest-api/reference/pages/) using HTTPS GET on the supplied host. It never follows redirects, fetches embedded media, sends credentials or writes to WordPress. Run it locally with a trusted source you supply yourself. Do not expose it as a web endpoint accepting arbitrary URLs.

The WXR file stores the blog URL, source IDs, permalinks, slugs, titles and rendered HTML. All entries use draft status. VazinCMS converts supported markup to editable text blocks and may normalize slugs. Links, media, menus, authors, taxonomies, theme settings and plugin data require separate review or migration. The snapshot does not synchronize changes.

On this branch, repeated exports from the same blog to the same site and language keep previously mapped posts unchanged, including local edits. New IDs create drafts. Use the same canonical URL each time. Different source addresses can create duplicates. The released 12.0.4 importer only recognizes an identical file. Rehearse on an isolated copy first.

## راهنمای فارسی

روی رایانهٔ خود با پایتون ۳٫۱۰ یا جدیدتر، دستور بالا را در پوشهٔ پروژه اجرا کنید. نشانی اصلی وبلاگی را وارد کنید که اجازهٔ انتقال محتوایش را دارید. مسیر خروجی باید فایل تازه‌ای بیرون از ریشهٔ عمومی وب باشد. ابزار فقط نوشته‌ها و برگه‌های عمومی را می‌خواند و به رمز یا دسترسی مدیریت وردپرس نیاز ندارد.

در بخش ورود محتوا، فایل خروجی و زبان را انتخاب کنید. ابتدا پیش‌نویس‌ها را در یک سایت آزمایشی بررسی کنید. این ابزار همگام‌سازی خودکار، انتقال رسانه، انتقال منو یا انتقال دسته‌ها و برچسب‌ها را انجام نمی‌دهد. برای دسته‌ها و برچسب‌ها از خروجی اصلی وردپرس استفاده کنید. در نسخهٔ منتشرشدهٔ ۱۲.۰.۴ ورود خروجی تغییرکرده ممکن است محتوای تکراری بسازد.

## Limits and troubleshooting

- Each [REST page](https://developer.wordpress.org/rest-api/using-the-rest-api/pagination/) requests 50 records. The tool accepts up to 10 pages per collection and 500 source records combined, including protected records. It checks both WordPress pagination headers and rejects duplicate IDs or inconsistent counts.
- Each response is limited to 2,000,000 bytes. Total download is limited to 10,000,000 bytes. The WXR file must fit within 5,000,000 bytes. The socket timeout is 15 seconds per blocking operation.
- On a redirect, use the canonical blog address. For missing headers or content fields, check whether WordPress or a proxy restricts public REST responses. Retry when editing activity pauses. Larger sites can use WordPress **Tools → Export** with narrower filters.
- A nonzero exit indicates failure. Use a fresh destination for each retry. Existing files are never replaced.

Run the offline checks from the VazinCMS directory with `python3 -B tests/test_wordpress_export.py`.
