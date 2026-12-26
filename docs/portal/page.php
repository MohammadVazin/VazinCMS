<?php
declare(strict_types=1);

// The product portal is rendered from reviewed files. No templates come from a downloaded ZIP.
$section = $section ?? 'home';
if (!preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $version)) {
    throw new RuntimeException('Invalid documentation version.');
}
$installed = $installed ?? false;
$assets = $installed ? '/assets/portal-v1' : '/project-assets';
$repo = 'https://github.com/MohammadVazin/VazinCMS';
$tag = $repo . '/releases/tag/v' . $version;
$source = $repo . '/blob/v' . $version;
$zip = !empty($mirror) ? '/download/VazinCMS.zip'
    : $repo . '/releases/download/v' . $version . '/VazinCMS-' . $version . '.zip';
$guide = $source . '/docs/' . ($fa ? 'INSTALL-FA.md' : 'INSTALL.md');
$origin = 'https://cms.vazin.online';
$t = static fn(string $english, string $farsi): string => $fa ? $farsi : $english;
$path = static function (string $key, bool $persian) use ($installed, $origin): string {
    $base = $persian ? '/about/fa/' : '/';
    if ($key === 'home') return ($installed ? $origin : '') . $base;
    if ($installed) return '/' . $key . ($persian ? '?lang=fa' : '');
    if ($key === 'download') return $base . '#download';
    return $base . $key;
};
$url = static fn(string $key): string => $path($key, $fa);
$canonical = $origin . ($fa && $section !== 'download' ? '/about/fa/' : '/') . ($section === 'home' ? '' : $section);
$nav = [
    'home' => $t('Home', 'خانه'),
    'docs' => $t('Guides', 'راهنما'),
    'themes' => $t('Themes', 'قالب‌ها'),
    'extensions' => $t('Extensions', 'افزونه‌ها'),
    'developers' => $t('Developers', 'توسعه‌دهندگان'),
    'changelog' => $t('Releases', 'نسخه‌ها'),
    'download' => $t('Download', 'دریافت'),
];
$description = $fa
    ? 'وزین سی‌ام‌اس، سیستم مدیریت محتوای آزاد برای ساخت و میزبانی مستقل سایت‌های چندزبانه است.'
    : 'VazinCMS is an open-source content management system for building and self-hosting multilingual websites.';
$titles = [
    'home' => $t('VazinCMS | Open-source CMS', 'وزین سی‌ام‌اس | سیستم مدیریت محتوای متن‌باز'),
    'docs' => $t('Install VazinCMS', 'راهنمای نصب وزین سی‌ام‌اس'),
    'themes' => $t('Choose a theme', 'انتخاب قالب'),
    'extensions' => $t('Built-in extensions', 'افزونه‌های همراه'),
    'developers' => $t('Developer guide', 'راهنمای توسعه‌دهندگان'),
    'changelog' => $t('Releases and updates', 'نسخه‌ها و به‌روزرسانی'),
    'download' => $t('Download VazinCMS', 'دریافت وزین سی‌ام‌اس'),
];
$icon = static function (string $name): string {
    $d = [
        'down' => 'M12 3v12m-5-5 5 5 5-5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4',
        'book' => 'M12 6C9 4 5 4 2 5v14c3-1 7-1 10 1 3-2 7-2 10-1V5c-3-1-7-1-10 1v14',
        'arrow' => 'M3 12h17m-7-7 7 7-7 7',
        'up' => 'M12 21V3m-7 7 7-7 7 7',
        'menu' => 'M3 6h18M3 12h18M3 18h18',
        'globe' => 'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M3 12h18M12 3c5 4 5 14 0 18-5-4-5-14 0-18',
    ][$name];
    return '<svg aria-hidden="true" class="icon ' . $name . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"/></svg>';
};
$brand = '<img src="' . $assets . '/vazin.svg" width="44" height="39" alt="">' .
    $t('<bdi dir="ltr">VazinCMS</bdi>', 'وزین سی‌ام‌اس');
$downloadText = $t('Download ZIP', 'دریافت <bdi dir="ltr">ZIP</bdi>');
?>
<!doctype html>
<?= $fa ? '<html lang="fa" dir="rtl">' : '<html lang="en" dir="ltr">' ?>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?= $description ?>">
  <title><?= $titles[$section] ?><?= $section !== 'home' ? ' · VazinCMS' : '' ?></title>
  <link rel="canonical" href="<?= $canonical ?>">
  <?php if ($section === 'home'): ?>
  <link rel="alternate" hreflang="en" href="<?= $origin ?>/">
  <link rel="alternate" hreflang="fa" href="<?= $origin ?>/about/fa/">
  <link rel="alternate" hreflang="x-default" href="<?= $origin ?>/">
  <?php endif; ?>
  <link rel="preload" href="/assets/Vazirmatn.woff2" as="font" type="font/woff2" crossorigin>
  <script src="<?= $assets ?>/navigation.js" defer></script>
  <link rel="icon" href="<?= $assets ?>/vazin.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= $assets ?>/vazin-ui.css">
  <link rel="stylesheet" href="<?= $assets ?>/portal.css">
</head>
<body id="top">
<a class="skip-link" href="#main"><?= $t('Skip to content', 'رفتن به محتوای اصلی') ?></a>
<header class="masthead">
  <div class="shell bar">
    <a class="brand" href="<?= $url('home') ?>"><?= $brand ?></a>
    <nav id="nav" aria-label="<?= $t('Main navigation', 'پیمایش اصلی') ?>">
      <?php foreach ($nav as $key => $label): ?>
      <a href="<?= $key === 'download' && $section === 'home' ? '#download' : $url($key) ?>"<?= $key === $section ? ' aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach; ?>
    </nav>
    <a class="lang" href="<?= $path($section, !$fa) ?>" lang="<?= $fa ? 'en' : 'fa' ?>" dir="<?= $fa ? 'ltr' : 'rtl' ?>">
      <?= $icon('globe') ?><?= $fa ? 'English' : 'فارسی' ?>
    </a>
    <details class="mobile">
      <summary aria-label="<?= $t('Menu', 'فهرست') ?>"><?= $icon('menu') ?></summary>
      <nav aria-label="<?= $t('Main navigation', 'پیمایش اصلی') ?>">
        <?php foreach ($nav as $key => $label): ?>
        <a href="<?= $url($key) ?>"<?= $key === $section ? ' aria-current="page"' : '' ?>><?= $label ?></a>
        <?php endforeach; ?>
      </nav>
    </details>
  </div>
</header>
<main id="main" tabindex="-1">
<?php if ($section === 'home'): ?>
  <section class="hero" aria-labelledby="intro">
    <div class="art"><img src="<?= $assets ?>/hero.webp" alt="" fetchpriority="high"></div>
    <div class="shell">
      <div class="copy">
        <div class="eyebrow"><?= $t('Open-source CMS', 'سیستم مدیریت محتوای متن‌باز') ?></div>
        <h1 id="intro"><?= $t('One website.', 'سایت خود را بسازید') ?><br><em><?= $t('Four languages.', 'به چند زبان بنویسید') ?></em></h1>
        <p><?= $t('Install the free CMS on your own hosting. Build pages with blocks and publish in English, Persian, Arabic or Russian.', 'وزین سی‌ام‌اس را رایگان روی هاست خود نصب کنید. با ویرایشگر بلوکی صفحه بسازید و به فارسی، انگلیسی، عربی یا روسی منتشر کنید.') ?></p>
        <div class="actions">
          <a class="button primary" href="<?= $zip ?>"><?= $downloadText ?><?= $icon('down') ?></a>
          <a class="button secondary" href="<?= $url('docs') ?>"><?= $icon('book') ?><?= $t('Installation guide', 'راهنمای نصب') ?></a>
        </div>
      </div>
    </div>
  </section>
  <section class="shell block featured" aria-labelledby="discover">
    <div class="section-title">
      <h2 id="discover"><?= $t('Explore VazinCMS', 'امکانات وزین سی‌ام‌اس') ?></h2>
      <a class="see" href="<?= $url('docs') ?>"><?= $t('Get started', 'شروع کار') ?><?= $icon('arrow') ?></a>
    </div>
    <div class="tiles">
    <?php foreach ([
        ['server', 'docs', $t('Self-hosting', 'میزبانی مستقل'), $t('Run your site on PHP and SQLite.', 'سایت و داده‌ها روی هاست خودتان می‌ماند.'), $t('Check requirements', 'نیازمندی‌های نصب')],
        ['globe', 'docs#languages', $t('Four languages', 'انتشار چندزبانه'), $t('Publish in both directions.', 'چیدمان مناسب هر زبان را ببینید.'), $t('Set up languages', 'تنظیم زبان‌ها')],
        ['chip', 'extensions', $t('Extensions', 'افزونه‌ها'), $t('Add forms, courses and more.', 'فرم، دوره و امکانات دیگر اضافه کنید.'), $t('See extensions', 'دیدن افزونه‌ها')],
        ['design', 'themes', $t('Visual editing', 'طراحی دیداری'), $t('Start with a theme and edit in blocks.', 'قالب انتخاب کنید و با بلوک‌ها صفحه بچینید.'), $t('Compare themes', 'مقایسهٔ قالب‌ها')],
    ] as [$picture, $target, $name, $desc, $action]): ?>
      <a class="tile <?= $picture ?>" href="<?= $url($target) ?>">
        <span class="pic" aria-hidden="true"></span>
        <div class="tile-text"><h3><?= $name ?></h3><p><?= $desc ?></p><span class="see"><?= $action ?><?= $icon('arrow') ?></span></div>
      </a>
    <?php endforeach; ?>
    </div>
  </section>
  <section class="shell block download" id="download" aria-labelledby="get-release">
    <div>
      <h2 id="get-release"><?= $t('Install VazinCMS', 'نصب وزین سی‌ام‌اس') ?> <bdi dir="ltr"><?= $version ?></bdi></h2>
      <p><?= $t('Use PHP 8.2 or newer with PDO SQLite, mbstring, cURL, OpenSSL and SimpleXML. Enable HTTPS and point your web root to <code>public/</code>.', 'به <bdi dir="ltr">PHP 8.2</bdi> یا جدیدتر و افزونه‌های <bdi dir="ltr">PDO SQLite, mbstring, cURL, OpenSSL, SimpleXML</bdi> نیاز دارید. <bdi dir="ltr">HTTPS</bdi> را فعال کنید و ریشهٔ وب را روی <code>public/</code> بگذارید.') ?></p>
    </div>
    <div class="actions">
      <a class="button primary" href="<?= $zip ?>"><?= $downloadText ?><?= $icon('down') ?></a>
      <a class="button secondary" href="<?= $zip ?>.sha256"><?= $t('Checksum', 'چک‌سام') ?> <bdi dir="ltr">SHA-256</bdi></a>
      <a class="see" href="<?= $tag ?>"><?= $t('Release notes', 'یادداشت انتشار') ?><?= $icon('arrow') ?></a>
    </div>
  </section>
  <section class="shell block faq" aria-labelledby="faq-title">
    <h2 id="faq-title"><?= $t('Before you install', 'پیش از نصب') ?></h2>
    <div>
      <details>
        <summary><?= $t('Can I move a WordPress site?', 'چطور از وردپرس مهاجرت کنم؟') ?></summary>
        <p><?= $t('Export a WXR file in WordPress and import it as drafts in VazinCMS. Review pages, posts and formatting. Move media, menus, URLs, themes and plugin data separately.', 'از بخش برون‌بری وردپرس فایل <bdi dir="ltr">WXR</bdi> بگیرید. در بخش مهاجرت محتوا آن را وارد کنید و پیش‌نویس برگه‌ها و نوشته‌ها را بازبینی کنید. رسانه‌ها، فهرست‌ها، نشانی‌ها، قالب و داده‌های افزونه‌ها را جداگانه منتقل کنید.') ?></p>
      </details>
      <details>
        <summary><?= $t('Do I need a terminal?', 'برای نصب به ترمینال نیاز دارم؟') ?></summary>
        <p><?= $t('On compatible hosting, use the file manager and open <code>/install</code> in a browser.', 'روی هاست سازگار، تنظیمات را در مدیر فایل انجام دهید و مسیر <code>/install</code> را در مرورگر باز کنید.') ?> <a href="<?= $guide ?>"><?= $t('Full installation guide', 'راهنمای کامل نصب') ?></a></p>
      </details>
      <details>
        <summary><?= $t('How do I update an existing site?', 'چطور سایت فعلی را به‌روز کنم؟') ?></summary>
        <p><?= $t('Keep an independent backup. On eligible Linux installations the owner can back up and update from the dashboard.', 'یک پشتیبان مستقل نگه دارید. در نصب‌های سازگار لینوکس، مالک سایت می‌تواند از پیشخوان پشتیبان بگیرد و به‌روزرسانی کند.') ?> <a href="<?= $url('changelog') ?>"><?= $t('Check compatibility', 'بررسی سازگاری') ?></a></p>
      </details>
    </div>
  </section>
<?php else: ?>
  <?php require dirname(__DIR__, 2) . '/views/public/documentation.php'; ?>
<?php endif; ?>
</main>
<footer class="footer">
  <div class="shell">
    <div class="footer-row">
      <a class="brand" href="<?= $url('home') ?>"><?= $brand ?></a>
      <div class="links">
        <a href="<?= $repo ?>" lang="en" dir="ltr">GitHub</a>
        <a href="<?= $source ?>/SUPPORT.md"><?= $t('Support', 'پشتیبانی') ?></a>
        <a href="<?= $source ?>/SECURITY.md"><?= $t('Security policy', 'سیاست امنیتی') ?></a>
        <a href="<?= $source ?>/LICENSE" lang="en" dir="ltr">AGPL-3.0-or-later</a>
      </div>
      <a class="top" href="#top" aria-label="<?= $t('Back to top', 'بازگشت به بالا') ?>"><?= $icon('up') ?></a>
    </div>
    <small>© <?= date('Y') ?> <bdi dir="ltr">Vazin Online</bdi></small>
  </div>
</footer>
</body>
</html>
