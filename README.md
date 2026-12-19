# VazinCMS v12.0.7

**An open-source CMS for multilingual publishing on your own hosting.** VazinCMS includes a visual block editor, built-in publishing roles, and a standalone PHP installation that creates its own SQLite database.

[Download 12.0.7 ZIP](https://github.com/MohammadVazin/VazinCMS/releases/download/v12.0.7/VazinCMS-12.0.7.zip) · [SHA-256](https://github.com/MohammadVazin/VazinCMS/releases/download/v12.0.7/VazinCMS-12.0.7.zip.sha256) · [Browser installation](docs/INSTALL.md) · [راهنمای نصب فارسی](docs/INSTALL-FA.md) · [Official website](https://cms.vazin.online)

---

## What you can do with VazinCMS

See the [standalone audit and release limits](docs/STANDALONE-REVIEW.md) for what works on a clean site. The ZIP includes the [read-only WordPress REST export tool](docs/WORDPRESS-REST.md). See the [owner tools and upgrade guide](docs/OWNER-TOOLS.md) before upgrading an existing standalone site.

- Build pages with blocks and patterns, preview edits, and organize content with menus, categories and tags.
- Publish in multiple languages, including Persian and Arabic with right-to-left layouts.
- Give editors and authors their own roles, review drafts, and schedule publication.
- Build modules using the [Schema v2 SDK](docs/MODULE-SDK-V2-FA.md). See the [security policy](SECURITY.md) for private disclosure and supported versions.

---

## Upgrade a standalone site

On eligible 12.0.6 installations, open **Dashboard → Core updates** to [install 12.0.7 in one click](docs/DASHBOARD-UPDATES.md). For an offline upgrade from an unmodified standalone 12.0.4, 12.0.5 or 12.0.6 installation, extract 12.0.7 separately. Read [backup and recovery](docs/UPGRADE-ROLLBACK.md) or [راهنمای پشتیبان‌گیری و ارتقا](docs/UPGRADE-ROLLBACK-FA.md) before stopping traffic and workers. A content export cannot replace a full site snapshot.

## Install a new site

**Using a hosting file manager?** See the [browser installation guide](docs/INSTALL.md) or [راهنمای فارسی](docs/INSTALL-FA.md).

### Terminal quick start

Download the named **VazinCMS ZIP** and its SHA-256 file from [GitHub Releases](https://github.com/MohammadVazin/VazinCMS/releases/latest). Extract into a fresh directory. Standalone installation uses SQLite and runs as the site's own user with PHP 8.2+ and the `pdo_sqlite`, `mbstring`, `curl`, `openssl` and `simplexml` extensions.

```bash
sha256sum -c VazinCMS-12.0.7.zip.sha256
unzip VazinCMS-12.0.7.zip
cd VazinCMS-12.0.7
read -rs -p "New admin password: " CMS_SETUP_PASSWORD; printf '\n'
printf '%s\n' "$CMS_SETUP_PASSWORD" | bash deploy/install.sh --standalone \
  --url=https://example.com --email=owner@example.com --site-name="My Site" --password-stdin
unset CMS_SETUP_PASSWORD
```

Set the web server's document root to `public/` inside the extracted site, route requests for non-files to `public/index.php`, and use the same site user for PHP and installation. Open `/login` with the email and password supplied during installation.

For a local preview from this branch, install with `--url=http://127.0.0.1:8080` and run `php -S 127.0.0.1:8080 -t public scripts/preview-router.php` in the project directory. The router sends virtual theme and module assets through the application. Use a configured Apache or Nginx server for production.

The installer creates the local administrator, SQLite database, canonical host and first published page. It refuses to overwrite an existing site. Vazin ID and VazinPay are optional integrations. [راهنمای نصب فارسی](docs/INSTALL-FA.md)

---

## Official Open-Core Modules (`extensions/modules/`)

- **`vazin-commerce`** — Products, SKUs, stock inventory, coupons, cart, orders, pluggable `PaymentGatewayInterface`, and `vazin-commerce/product-grid` visual block.
- **`vazin-lms`** — Courses, curriculum lessons, student enrollments, progress tracking, completion certificates, and `vazin-lms/course-grid` block.
- **`vazin-booking`** — Bookable services, time-slot capacity enforcement, reservation tracking codes, and `vazin-booking/service-scheduler` block.
- **`vazin-forms`** — Schema-driven interactive forms, honeypot anti-spam, submissions inbox, and `vazin-forms/form` block.
- **`vazin-comments`** — Comments, Q&A, 1–5 star product/course/post ratings, moderation queue, and `vazin-comments/reviews` block.
- **`vazin-analytics`** — Privacy-first cookieless analytics (pageviews, top pages, device stats) with zero external JS bloat.
- **`vazin-memberships`** — VIP subscription plans, time-bound member grants, and `vazin-memberships/paywall` gated content block.
- **`seo`** — Sitemaps, Robots, Canonical/OpenGraph metadata, and SEO advisories.
- **`publishing`** — Editorial workflows, scheduled publishing, and multi-channel syndication.
- **`content-migration`** — Import supported posts and pages from WordPress WXR XML. Verify media, URL redirects, themes, and plugin data separately before moving a live site.

### Official Bundled Themes (`extensions/themes/`)
- **`vazin-default`** — Clean, fast multilingual universal starter theme.
- **`vazin-editorial`** — Typography-first theme built for news portals, magazines, and blogs.
- **`vazin-storefront`** — Conversion-focused theme for e-commerce, academies, and SaaS sites.

Scaffold a Schema v2 module.
```bash
php bin/vazin module:make my-directory --name="Business Directory"
```

---

## راهنمای فارسی VazinCMS

**وزین سی‌ام‌اس** سیستم مدیریت محتوای متن‌باز برای انتشار چندزبانه با ویرایشگر بلوکی و نصب مستقل روی هاست سازگار با PHP و SQLite است. [راهنمای نصب فارسی](docs/INSTALL-FA.md)

### امکانات

[وضعیت نصب مستقل و محدودیت‌های نسخه](docs/STANDALONE-REVIEW.md) و [ابزار دریافت محتوای عمومی وردپرس](docs/WORDPRESS-REST.md) را بررسی کنید. تغییرات این شاخه در بستهٔ منتشرشدهٔ ۱۲.۰.۴ وجود ندارند.

- ویرایشگر بلوکی، الگوهای صفحه، پیش‌نمایش، منو، دسته و برچسب.
- انتشار محتوای چندزبانه با چیدمان راست‌به‌چپ برای فارسی و عربی.
- نقش‌های تحریریه، بازبینی پیش‌نویس و انتشار زمان‌بندی‌شده.
- ورود برگه‌ها و نوشته‌های پشتیبانی‌شده از فایل WXR وردپرس. پیش از انتقال سایت، رسانه‌ها، نشانی‌ها، قالب و داده‌های افزونه‌ها را بررسی کنید.

### ابزار خط فرمان توسعه‌دهندگان (`bin/vazin`)
```bash
php bin/vazin status
php bin/vazin blueprint:list
php bin/vazin blueprint:apply academy
php bin/vazin module:list
php bin/vazin module:make custom-crm --name="مدیریت مشتریان"
php bin/vazin security:audit
```

### مجوز و حقوق مالکیت
کپی‌رایت © ۲۰۲۶ **Vazin Online**. کد هسته و ماژول‌های عمومی تحت مجوز [AGPL-3.0-or-later](LICENSE) منتشر شده است. استفاده از نام و نشان تجاری تابع [TRADEMARKS.md](TRADEMARKS.md) است.
