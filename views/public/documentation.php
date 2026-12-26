<?php
declare(strict_types=1);
// This partial is shared by the static portal and the installed help pages.
$subtitles = [
    'docs' => $t('Set up a new site in your hosting panel, then publish your first page.', 'در کنترل‌پنل هاست یک سایت تازه راه‌اندازی کنید و اولین برگه را منتشر کنید.'),
    'download' => $t('This package matches the installed version. For a new installation, check the latest release.', 'این بسته مطابق نسخهٔ نصب‌شده است. برای نصب تازه، آخرین انتشار را هم بررسی کنید.'),
    'themes' => $t('Compare the three bundled layouts. Keep your site name, content and languages when you switch.', 'سه چیدمان همراه را مقایسه کنید. با تغییر قالب، نام سایت، محتوا و زبان‌ها حفظ می‌شوند.'),
    'extensions' => $t('Check which tools are available on your site before planning a new page.', 'پیش از ساخت صفحه ببینید کدام ابزارها روی سایت شما در دسترس‌اند.'),
    'developers' => $t('Find the API contract, read the release source and plan a reversible upgrade.', 'قرارداد رابط برنامه‌نویسی و کد همین نسخه را بررسی کنید و برای بازگشت از به‌روزرسانی آماده باشید.'),
    'changelog' => $t('Review the release notes and check the upgrade path before updating a live site.', 'پیش از به‌روزرسانی سایت، تغییرات و مسیر ارتقا را بررسی کنید.'),
];
$recovery = $source . '/docs/' . $t('UPGRADE-ROLLBACK.md', 'UPGRADE-ROLLBACK-FA.md');
?>
<div class="shell block guide">
  <header class="guide-head">
    <div class="eyebrow"><bdi dir="ltr">VazinCMS <?= $version ?></bdi></div>
    <h1><?= $titles[$section] ?></h1>
    <p><?= $subtitles[$section] ?></p>
  </header>
  <div class="guide-layout">
    <aside aria-label="<?= $t('Guide sections', 'بخش‌های راهنما') ?>">
      <?php foreach (array_slice($nav, 1, null, true) as $key => $label): ?>
        <a href="<?= $url($key) ?>"<?= $key === $section ? ' aria-current="page"' : '' ?>><?= $label ?><?= $icon('arrow') ?></a>
      <?php endforeach; ?>
    </aside>
    <article class="prose">
    <?php if ($section === 'docs' || $section === 'download'): ?>
      <h2><?= $t('Prepare your hosting', 'آماده‌سازی هاست') ?></h2>
      <p><?= $t('Enable HTTPS and PHP 8.2 or newer. Check these PHP extensions in the hosting panel.', 'گواهی <bdi dir="ltr">HTTPS</bdi> و <bdi dir="ltr">PHP 8.2</bdi> یا جدیدتر را فعال کنید. در پنل هاست این افزونه‌ها را بررسی کنید.') ?></p>
      <ul class="requirements">
        <?php foreach (['pdo_sqlite', 'mbstring', 'curl', 'openssl', 'simplexml'] as $module): ?>
          <li><code><?= $module ?></code></li>
        <?php endforeach; ?>
      </ul>
      <div class="actions">
        <a class="button primary" href="<?= $zip ?>"><?= $downloadText ?><?= $icon('down') ?></a>
        <a class="button secondary" href="<?= $zip ?>.sha256"><?= $t('Checksum', 'چک‌سام') ?> <bdi dir="ltr">SHA-256</bdi></a>
      </div>
      <h2><?= $t('Install in the browser', 'نصب در مرورگر') ?></h2>
      <ol>
        <li><?= $t('Compare the ZIP file’s SHA-256 with the published checksum. Extract the verified ZIP into an empty folder.', 'مقدار <bdi dir="ltr">SHA-256</bdi> فایل دریافتی را با چک‌سام مقایسه کنید و بستهٔ تأییدشده را در پوشه‌ای خالی باز کنید.') ?></li>
        <li><?= $t('Point the domain to the <code>public/</code> subfolder. Keep the database and settings outside this folder.', 'ریشهٔ وب دامنه را به زیرپوشهٔ <code>public/</code> متصل کنید. پایگاه داده و تنظیمات باید بیرون این پوشه باشند.') ?></li>
        <li><?= $t('Beside <code>VERSION</code>, copy <code>vazincms-setup.example.ini</code> to <code>vazincms-setup.ini</code>. Set <code>site_url</code> to your HTTPS origin and <code>setup_key</code> to a new random key of 32–128 characters.', 'کنار <code>VERSION</code> از <code>vazincms-setup.example.ini</code> یک کپی به نام <code>vazincms-setup.ini</code> بسازید. در <code>site_url</code> آدرس امن دامنه و در <code>setup_key</code> یک کلید تصادفی تازه با ۳۲ تا ۱۲۸ نویسه قرار دهید.') ?></li>
        <li><?= $t('Open <code>/install</code> on your domain. Use the key and a separate administrator password. Sign in at <code>/login</code> and remove the setup file if it remains.', 'روی دامنهٔ خود به <code>/install</code> بروید. کلید نصب و یک گذرواژهٔ جدا برای مدیر وارد کنید. از <code>/login</code> وارد شوید و اگر فایل تنظیمات نصب باقی مانده بود آن را حذف کنید.') ?></li>
      </ol>
      <a class="see" href="<?= $guide ?>"><?= $t('Full installation guide', 'راهنمای کامل نصب') ?><?= $icon('arrow') ?></a>
      <h2 id="languages"><?= $t('Publish in each language', 'انتشار به چند زبان') ?></h2>
      <p><?= $t('Choose the site’s languages in settings. Create a page in the first language, preview and publish it. Create a separate page for each translation and check both the navigation and writing direction.', 'در تنظیمات، زبان‌های سایت را انتخاب کنید. برگهٔ زبان اول را بسازید، پیش‌نمایش بگیرید و منتشر کنید. برای هر ترجمه برگه‌ای جدا بسازید و فهرست و جهت نوشتار آن را بررسی کنید.') ?></p>
    <?php elseif ($section === 'themes'): ?>
      <h2><?= $t('Bundled layouts', 'چیدمان‌های همراه') ?></h2>
      <div class="examples">
      <?php foreach ([
          ['default', $t('Default', 'پایه'), $t('Introduce a business with a headline, services and a call to action.', 'با یک تیتر، خدمات و دکمهٔ تماس، کسب‌وکار را معرفی کنید.')],
          ['editorial', $t('Editorial', 'تحریریه'), $t('Give articles room to breathe with a narrower reading column.', 'برای مقاله و خبر از ستون خواندن باریک‌تر استفاده کنید.')],
          ['storefront', $t('Storefront', 'فروشگاهی'), $t('Put products, courses and their actions first.', 'محصولات، دوره‌ها و دکمه‌های خرید را برجسته کنید.')],
      ] as [$key, $label, $detail]): ?>
        <section>
          <div class="example <?= $key ?>" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
          <h3><?= $label ?></h3>
          <p><?= $detail ?></p>
          <code>vazin-<?= $key ?></code>
        </section>
      <?php endforeach; ?>
      </div>
      <h2><?= $t('Change the active theme', 'تغییر قالب فعال') ?></h2>
      <ol>
        <li><?= $t('Sign in as the site owner and open the marketplace at <code>/admin/marketplace</code>.', 'با حساب مالک وارد شوید و بازارچه را در <code>/admin/marketplace</code> باز کنید.') ?></li>
        <li><?= $t('Select a bundled theme. Review the site colors and header in the design settings.', 'یکی از قالب‌های همراه را انتخاب کنید. رنگ‌ها و سربرگ سایت را در تنظیمات طراحی بررسی کنید.') ?></li>
        <li><?= $t('Preview your homepage and an article on a phone and a desktop. Check each published language separately.', 'صفحهٔ اصلی و یک نوشته را روی موبایل و دسکتاپ ببینید. هر زبان منتشرشده را جدا بررسی کنید.') ?></li>
      </ol>
      <a class="see" href="<?= $repo ?>/tree/v<?= $version ?>/extensions/themes"><?= $t('Browse theme files', 'مشاهدهٔ فایل‌های قالب‌ها') ?><?= $icon('arrow') ?></a>
    <?php elseif ($section === 'extensions'): ?>
      <h2><?= $t('Choose tools for your site', 'انتخاب ابزارهای سایت') ?></h2>
      <p><?= $t('Owners can check bundled modules in <code>/admin/marketplace</code>. Availability depends on your installation. Third-party ZIP activation is disabled on standalone sites.', 'مالک سایت می‌تواند ماژول‌های همراه را در <code>/admin/marketplace</code> بررسی کند. دسترسی به هر ماژول به نصب شما بستگی دارد. فعال‌سازی بستهٔ شخص ثالث در نصب مستقل غیرفعال است.') ?></p>
      <dl>
        <dt><?= $t('Publishing', 'انتشار محتوا') ?></dt>
        <dd><?= $t('Import WordPress drafts, collect comments and organize a knowledge base.', 'پیش‌نویس‌های وردپرس را وارد کنید، دیدگاه بگیرید و دانشنامه بسازید.') ?></dd>
        <dt><?= $t('Forms and bookings', 'فرم و رزرو') ?></dt>
        <dd><?= $t('Collect inquiries with forms or offer appointments through booking pages.', 'با فرم‌ها درخواست بگیرید یا زمان‌های رزرو را در اختیار مخاطب بگذارید.') ?></dd>
        <dt><?= $t('Store and courses', 'فروشگاه و دوره‌ها') ?></dt>
        <dd><?= $t('Organize a product catalog or publish lessons. Check your payment configuration separately.', 'فهرست محصول بسازید یا درس منتشر کنید. تنظیمات پرداخت را جداگانه بررسی کنید.') ?></dd>
      </dl>
      <a class="see" href="<?= $repo ?>/tree/v<?= $version ?>/extensions/modules"><?= $t('Browse module files', 'مشاهدهٔ فایل‌های افزونه‌ها') ?><?= $icon('arrow') ?></a>
    <?php elseif ($section === 'developers'): ?>
      <h2><?= $t('Developer API', 'رابط برنامه‌نویسی') ?> <bdi dir="ltr">v3</bdi></h2>
      <p><?= $t('The OpenAPI 3.1 file lists operations, parameters and authentication requirements. Use the specification for the site you are connecting to.', 'فایل <bdi dir="ltr">OpenAPI 3.1</bdi> عملیات، پارامترها و روش احراز هویت را مشخص می‌کند. مستندات همان سایتی را بخوانید که به آن متصل می‌شوید.') ?></p>
      <ul class="paths">
        <?php foreach (['content', 'forms', 'learn/courses', 'connectors'] as $endpoint): ?>
          <li><code>/api/v3/<?= $endpoint ?></code></li>
        <?php endforeach; ?>
      </ul>
      <div class="actions">
        <a class="button primary" href="/api/openapi.json" dir="ltr">OpenAPI 3.1 <?= $icon('down') ?></a>
        <a class="button secondary" href="<?= $source ?>/public/openapi-v3.json"><?= $t('Release specification', 'مشخصات این نسخه') ?></a>
      </div>
      <h2><?= $t('Build against a release', 'توسعه بر اساس نسخه') ?></h2>
      <p><?= $t('Use a clean test site and sample data. Check both RTL and LTR layouts, access by role and recovery from backup before changing a live site.', 'از سایت آزمایشی تمیز و دادهٔ نمونه استفاده کنید. پیش از تغییر سایت اصلی، چیدمان راست‌به‌چپ و چپ‌به‌راست، نقش‌ها و بازیابی پشتیبان را بررسی کنید.') ?></p>
      <a class="see" href="<?= $recovery ?>"><?= $t('Upgrade and recovery', 'ارتقا و بازیابی') ?><?= $icon('arrow') ?></a>
    <?php else: ?>
      <h2><?= $t('Release', 'انتشار') ?> <bdi dir="ltr"><?= $version ?></bdi></h2>
      <p><?= $t('Check the supported previous versions, requirements and release notes before installing this update.', 'پیش از نصب، نسخه‌های مبدأ پشتیبانی‌شده، پیش‌نیازها و تغییرات این انتشار را بررسی کنید.') ?></p>
      <div class="actions">
        <a class="button primary" href="<?= $tag ?>"><?= $t('Release notes', 'یادداشت انتشار') ?><?= $icon('arrow') ?></a>
        <a class="button secondary" href="<?= $source ?>/CHANGELOG.md"><?= $t('Full changelog', 'همهٔ تغییرات') ?></a>
      </div>
      <h2><?= $t('Update from the dashboard', 'ارتقا از پیشخوان') ?></h2>
      <ol>
        <li><?= $t('Save open edits and keep a full backup away from the server. A content export alone does not include media or accounts.', 'تغییرات را ذخیره کنید و یک پشتیبان کامل بیرون از سرور نگه دارید. خروجی محتوا شامل فایل‌های رسانه و حساب‌ها نیست.') ?></li>
        <li><?= $t('As the owner, open <code>/admin/updates</code> and check eligibility. Use the backup and update action only when a compatible version is offered.', 'به‌عنوان مالک، <code>/admin/updates</code> را باز کنید و سازگاری را بسنجید. اگر نسخهٔ سازگار پیشنهاد شد، گزینهٔ پشتیبان‌گیری و به‌روزرسانی را انتخاب کنید.') ?></li>
        <li><?= $t('After the page reloads, verify the version, sign-in and public pages. Keep the snapshot until your checks pass.', 'پس از بارگذاری دوباره، نسخه، ورود و صفحه‌های عمومی را بررسی کنید. تا پایان بررسی، پشتیبان را نگه دارید.') ?></li>
      </ol>
      <a class="see" href="<?= $recovery ?>"><?= $t('Offline upgrade and recovery', 'راهنمای ارتقای آفلاین و بازیابی') ?><?= $icon('arrow') ?></a>
    <?php endif; ?>
    <?php if ($installed && $document !== ''): ?>
      <details class="local-source">
        <summary><?= $t('Original document bundled with this installation', 'متن اصلی سند همراه این نصب') ?></summary>
        <div><div class="bundled-document" lang="<?= $documentFa ? 'fa' : 'en' ?>" dir="<?= $documentFa ? 'rtl' : 'ltr' ?>"><?=
          htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        ?></div></div>
      </details>
    <?php endif; ?>
    </article>
  </div>
</div>
