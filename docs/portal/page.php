<?php
declare(strict_types=1);

$repo = 'https://github.com/MohammadVazin/VazinCMS';
$tag = $repo . '/releases/tag/v' . $version;
$zip = !empty($mirror) ? '/download/VazinCMS.zip'
    : $repo . '/releases/download/v' . $version . '/VazinCMS-' . $version . '.zip';
$guide = $repo . '/blob/v' . $version . '/docs/' . ($fa ? 'INSTALL-FA.md' : 'INSTALL.md');
$persian = '/about/fa/';
$origin = 'https://cms.vazin.online';
$canonical = $origin . ($fa ? $persian : '/');
$description = $fa
    ? 'وزین سی‌ام‌اس، سیستم مدیریت محتوای آزاد برای ساخت و میزبانی مستقل سایت‌های چندزبانه است.'
    : 'VazinCMS is an open-source content management system for building and self-hosting multilingual websites.';
$t = static fn(string $english, string $farsi): string => $fa ? $farsi : $english;
?>
<!doctype html>
<?= $fa ? '<html lang="fa" dir="rtl">' : '<html lang="en" dir="ltr">' ?>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?= $description ?>">
  <title><?= $t('VazinCMS | Open-source CMS', 'وزین سی‌ام‌اس | سیستم مدیریت محتوای متن‌باز') ?></title>
  <link rel="canonical" href="<?= $canonical ?>">
  <link rel="alternate" hreflang="en" href="<?= $origin ?>/">
  <link rel="alternate" hreflang="fa" href="<?= $origin . $persian ?>">
  <link rel="alternate" hreflang="x-default" href="<?= $origin ?>/">
  <link rel="preload" href="/assets/Vazirmatn.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="/project-assets/vazin-ui.css">
  <link rel="stylesheet" href="/project-assets/portal.css">
</head>
<body>
  <a class="skip-link" href="#main"><?= $t('Skip to content', 'رفتن به محتوای اصلی') ?></a>
  <header class="shell header">
    <a class="brand" href="<?= $fa ? $persian : '/' ?>" lang="en" dir="ltr">VazinCMS</a>
    <nav aria-label="<?= $t('Main navigation', 'پیمایش اصلی') ?>">
      <a href="#download"><?= $t('Download', 'دریافت') ?></a>
      <a href="/docs"><?= $t('Documentation', 'مستندات انگلیسی') ?></a>
      <a href="<?= $repo ?>" lang="en" dir="ltr">GitHub</a>
      <a href="<?= $fa ? '/' : $persian ?>" lang="<?= $fa ? 'en' : 'fa' ?>" dir="<?= $fa ? 'ltr' : 'rtl' ?>"><?= $fa ? 'English' : 'فارسی' ?></a>
    </nav>
  </header>
  <main class="shell" id="main">
    <section class="hero" aria-labelledby="intro">
      <h1 id="intro"><?= $t('Publish in more than one language. Host it yourself.', 'به چند زبان منتشر کنید و سایت را خودتان میزبانی کنید.') ?></h1>
      <p><?= $t('Build and publish with VazinCMS, a free, open-source CMS with a visual block editor, multilingual content and built-in publishing roles.', 'با وزین سی‌ام‌اس، سیستم مدیریت محتوای رایگان و متن‌باز، سایت خود را با ویرایشگر بلوکی، محتوای چندزبانه و نقش‌های انتشار بسازید.') ?></p>
      <div class="actions">
        <a class="button primary" href="<?= $zip ?>"><?= $t('Download ZIP', '<span>دریافت فایل <bdi dir="ltr">ZIP</bdi></span>') ?></a>
        <a class="button" href="<?= $guide ?>"><?= $t('Installation guide', 'راهنمای نصب') ?></a>
      </div>
    </section>
    <section class="features" aria-label="<?= $t('Publishing features', 'امکانات انتشار') ?>">
      <article>
        <h2><?= $t('Visual editing', 'ویرایش دیداری') ?></h2>
        <p><?= $t('Compose pages with blocks and patterns, preview changes and publish when ready.', 'صفحه‌ها را با بلوک‌ها و الگوها بسازید، تغییرات را پیش‌نمایش کنید و هر وقت آماده بودید منتشر کنید.') ?></p>
      </article>
      <article>
        <h2><?= $t('Multilingual publishing', 'انتشار چندزبانه') ?></h2>
        <p><?= $t('Start with English, Persian, Arabic or Russian. Use right-to-left layouts for Persian and Arabic content.', 'با انگلیسی، فارسی، عربی یا روسی شروع کنید. محتوای فارسی و عربی با چیدمان راست‌به‌چپ نمایش داده می‌شود.') ?></p>
      </article>
      <article>
        <h2><?= $t('Independent installation', 'نصب مستقل') ?></h2>
        <p><?= $t('Install on compatible PHP hosting using SQLite and create your own local administrator account.', 'روی هاست سازگار با <bdi dir="ltr">PHP</bdi> نصب کنید، از <bdi dir="ltr">SQLite</bdi> استفاده کنید و حساب مدیر محلی بسازید.') ?></p>
      </article>
    </section>
    <section class="download" id="download" aria-labelledby="get-release">
      <h2 id="get-release"><?= $t('Install VazinCMS', 'نصب وزین سی‌ام‌اس') ?> <bdi dir="ltr"><?= $version ?></bdi></h2>
      <p><?= $t('For a new site, use PHP 8.2 or newer with PDO SQLite, mbstring, cURL, OpenSSL and SimpleXML. Browser setup needs HTTPS and a web root pointing to the package’s public directory.', 'برای سایت جدید به <bdi dir="ltr">PHP</bdi> نسخهٔ ۸.۲ به بالا و افزونه‌های <bdi dir="ltr">PDO SQLite</bdi>، <bdi dir="ltr">mbstring</bdi>، <bdi dir="ltr">cURL</bdi>، <bdi dir="ltr">OpenSSL</bdi> و <bdi dir="ltr">SimpleXML</bdi> نیاز دارید. نصب مرورگری به <bdi dir="ltr">HTTPS</bdi> نیاز دارد و ریشهٔ وب باید روی پوشهٔ <bdi dir="ltr">public</bdi> بسته تنظیم شود.') ?></p>
      <div class="actions">
        <a class="button primary" href="<?= $zip ?>"><?= $t('Download ZIP', '<span>دریافت فایل <bdi dir="ltr">ZIP</bdi></span>') ?></a>
        <a class="button" href="<?= $zip ?>.sha256"><?= $t('SHA-256 checksum', '<span>چک‌سام <bdi dir="ltr">SHA-256</bdi></span>') ?></a>
        <a href="<?= $tag ?>"><?= $t('Release notes', 'یادداشت انتشار') ?></a>
      </div>
      <p><?= $t('Moving from WordPress? The WXR importer supports pages and posts. Plan a separate check for media, URLs, themes and plugin data before switching your site.', 'از وردپرس مهاجرت می‌کنید؟ درون‌ریز <bdi dir="ltr">WXR</bdi> از برگه‌ها و نوشته‌ها پشتیبانی می‌کند. پیش از تغییر سایت، رسانه‌ها، نشانی‌ها، قالب و داده‌های افزونه‌ها را جداگانه بررسی کنید.') ?></p>
    </section>
  </main>
  <footer class="shell footer">
    <span>© 2026 <bdi dir="ltr">Vazin Online</bdi></span>
    <a href="<?= $repo ?>/blob/v<?= $version ?>/LICENSE" lang="en" dir="ltr">AGPL-3.0-or-later</a>
    <a href="<?= $repo ?>/blob/v<?= $version ?>/SUPPORT.md"><?= $t('Support', 'پشتیبانی') ?></a>
    <a href="<?= $repo ?>/blob/v<?= $version ?>/SECURITY.md"><?= $t('Security policy', 'سیاست امنیتی') ?></a>
  </footer>
</body>
</html>
