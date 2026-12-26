# Public themes on an independent VazinCMS site

## Choosing a theme

An owner of a single-site SQLite installation can open **Themes and modules** at `/admin/marketplace` and choose a bundled theme. The choice is saved for that site. Template Builder, Canvas layouts, site design and the site's own name, menus and cover image remain in place.

| Theme | What changes |
| --- | --- |
| Default | The homepage uses a split introduction, responsive cover art and optional content sections. |
| Editorial | The latest three public headlines appear beside the introduction. Articles use a narrower reading column. |
| Storefront | The introduction links to up to three active products with prices and availability when Commerce has a catalog. |

A fresh installation links to its local posts and search pages. A saved call to action takes precedence. Hero text, section titles, links, feature pairs, steps, statistics and questions can use the site's existing locale-specific settings. An uploaded cover stays in place and moves the headlines or products below it. An empty catalog or a site without public posts falls back to the built-in illustration. Authored columns, galleries and imported WordPress blocks render on the homepage as well as on individual pages. WordPress shortcodes are never evaluated as native shortcodes.

Search uses the current page address, site and language. The homepage, archive, recent-posts shortcode, RSS and JSON feed skip restricted and future posts. A protected page renders its password prompt before the body is passed to the theme or Canvas. Store and course navigation keeps the selected language. Catalog labels are available in Persian, English, Arabic and Russian. User-written titles, summaries and third-party messages retain their own language.

## Verification before a release

1. Run the Vazin UI policy checker and verify the release manifest. Check `tests/public-theme-ui-contract.php`, `tests/site-appearance-standalone-contract.php`, `tests/site-scoped-content-repository-contract.php`, `tests/site-scoped-write-portable-contract.php` and `scripts/release-check.sh`.
2. Install in an isolated site. Check the initial actions, select each theme in the owner dashboard and verify the public header and footer. Repeat with saved design, template and Canvas overrides.
3. In a real browser check 390 × 844 and 1440 × 1000 in both color schemes. Verify local font loading, controls, direction, keyboard navigation, reduced motion, contrast and wrapping. Test a post, category, archive, protected route, missing page and search result.
4. Use synthetic products, a test course and offline invoices. Check a sold-out product, digital product, a fractional price, enrollment, previews and a private lesson. Check that removing active products removes the preview.
5. Edit a media description, clear it and re-enter it. Reload the library and picker and check that the original file and URL are unchanged.

The browser checks above are separate from CI. Changes are shipped through a versioned core release. The bundled extension directories are preserved by the normal upgrade process.

## راهنمای کوتاه

در نصب مستقل تک‌سایتی، مالک از بخش «قالب‌ها و افزونه‌ها» قالب پیش‌فرض، نشریه یا فروشگاه را انتخاب می‌کند. در قالب فروشگاهی، اگر افزونهٔ فروشگاه فعال باشد، حداکثر سه محصول فعال روی صفحهٔ اول دیده می‌شود. در قالب نشریه، فهرست نوشته‌ها و عرض ستون مطالعه تغییر می‌کند.

در قالب نشریه، سه نوشتهٔ عمومی تازه کنار تیتر اصلی قرار می‌گیرند. در فروشگاه، همین بخش قیمت و موجودی محصولات را نشان می‌دهد. اگر تصویر اصلی را انتخاب کرده باشید، نوشته‌ها و محصولات پایین تصویر قرار می‌گیرند.

نام و محتوای سایت، تصویر اصلی بارگذاری‌شده و تنظیمات ذخیره‌شدهٔ طراحی و صفحه‌ساز حفظ می‌شوند. در نصب خالی، دکمه‌ها به نوشته‌ها و جست‌وجوی همان سایت می‌رسند. از کتابخانهٔ رسانه می‌توانید توضیح تصویر را بدون بارگذاری دوباره ویرایش یا پاک کنید.
