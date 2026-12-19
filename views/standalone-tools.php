<?php
declare(strict_types=1);
use VazinCMS\{Security, UiLocale, Version};
$t = static fn(string $en, string $fa): string => Security::e(UiLocale::locale() === 'fa' ? $fa : $en);
$csrf = '<input type="hidden" name="_csrf" value="' . Security::e(Security::csrf()) . '">';
$headings = [
    '/admin/backup' => $t('Backup, restore and upgrade', 'پشتیبان‌گیری، بازیابی و ارتقا'),
    '/admin/redirects' => $t('Redirects', 'تغییرمسیرها'),
    '/admin/site-health' => $t('Site health and cache', 'سلامت سایت و کش'),
    '/admin/marketplace' => $t('Themes and modules', 'قالب‌ها و افزونه‌ها'),
];
?>
<section class="panel cms-owner-tool">
  <h1><?= $headings[$toolPath] ?></h1>
  <?php if ($error): ?>
    <p role="alert"><?= $toolPath === '/admin/backup'
        ? $t('Restore failed. Check the original JSON file, checksums, file size and confirmation.', 'بازیابی انجام نشد. فایل اصلی، صحت محتوا، حجم و تأیید بازیابی را بررسی کنید.')
        : $t('Could not apply this change. Check the submitted values.', 'تغییر اعمال نشد. مقادیر واردشده را بررسی کنید.') ?></p>
  <?php elseif (is_array($stats)): ?>
    <p role="status"><?php if ($toolPath === '/admin/backup'): ?>
      <?= $t('Pages added','صفحه‌های افزوده‌شده') ?> <bdi><?= (int)$stats['pages'] ?></bdi> ·
      <?= $t('Existing pages skipped','صفحه‌های تکراری ردشده') ?> <bdi><?= (int)$stats['pages_skipped'] ?></bdi> ·
      <?= $t('Drafts added','پیش‌نویس‌های افزوده‌شده') ?> <bdi><?= (int)$stats['pages_drafted'] ?></bdi>
    <?php elseif ($toolPath === '/admin/site-health'): ?>
      <?= $t('Page cache cleared.', 'کش صفحه‌ها پاک شد.') ?>
    <?php else: ?><?= $t('Changes saved.', 'تغییرات ذخیره شد.') ?><?php endif; ?></p>
  <?php endif; ?>
  <?php if ($toolPath === '/admin/backup'): ?>
    <p><a href="/admin/updates"><?= $t('Check for core updates', 'بررسی به‌روزرسانی هسته') ?></a></p>
    <div class="owner-columns">
      <section>
        <h2><?= $t('Download content', 'دریافت پشتیبان محتوا') ?></h2>
        <p><?= $t('Includes pages, drafts, categories, tags, menus, widgets, redirects and selected settings. Store the file privately. Accounts, uploaded files and module data require a full snapshot.', 'صفحه‌ها، پیش‌نویس‌ها، دسته‌ها، برچسب‌ها، منوها، ابزارک‌ها، تغییرمسیرها و برخی تنظیمات را در جای امن نگه دارید. برای حساب‌ها، فایل‌های بارگذاری‌شده و داده‌های افزونه‌ها پشتیبان کامل بگیرید.') ?></p>
        <form method="post"><?= $csrf ?>
          <button type="submit" name="action" value="export_json"><?= $t('Download JSON', 'دریافت فایل پشتیبان') ?></button>
        </form>
      </section>
      <section>
        <h2><?= $t('Restore content', 'بازیابی محتوا') ?></h2>
        <p><?= $t('Existing pages are skipped. Published content may go live immediately. Settings and redirects can change. Only use a trusted backup.', 'صفحه‌های تکراری رد می‌شوند. مطالب منتشرشده ممکن است بلافاصله نمایش داده شوند و تنظیمات و تغییرمسیرها تغییر کنند. فقط از فایل مطمئن استفاده کنید.') ?></p>
        <form method="post" enctype="multipart/form-data" id="restore-content"><?= $csrf ?>
          <label><?= $t('JSON up to 10 MiB or your hosting limit', 'فایل تا ۱۰ مگابایت یا سقف پایین‌تر هاست') ?>
            <input type="file" name="backup" accept=".json,application/json" required></label>
          <label><input type="checkbox" name="confirm" required value="1"> <?= $t('I have a current backup and approve the restore.', 'پشتیبان فعلی را دارم و بازیابی را تأیید می‌کنم.') ?></label>
          <button type="submit" name="action" value="import_json"><?= $t('Verify and restore', 'بررسی و بازیابی') ?></button>
        </form>
      </section>
    </div>
    <h2><?= $t('Full backup and offline upgrade', 'پشتیبان کامل و ارتقای آفلاین') ?></h2>
    <p><?= $t('Installed version', 'نسخهٔ نصب‌شده') ?> <bdi dir="ltr"><?= Security::e(Version::current()) ?></bdi> ·
      <a href="/admin/site-health"><?= $t('Check hosting', 'بررسی هاست') ?></a></p>
    <p><?= $t('Extract a clean release separately. Run these commands from that folder on the server. Replace the site path and snapshot ID. Stop all site traffic and jobs before any offline action.', 'نسخهٔ سالم را در پوشه‌ای جدا باز کنید. فرمان‌ها را از همان پوشه روی سرور با مسیر واقعی سایت و شناسهٔ پشتیبان اجرا کنید. قبل از هر عملیات آفلاین، دسترسی به سایت و کارهای زمان‌بندی‌شده را متوقف کنید.') ?></p>
    <?php foreach ([
        'check' => $t('Check the installation', 'بررسی نصب'),
        'backup --offline' => $t('Save the entire site', 'ذخیرهٔ کل سایت'),
        'upgrade --offline' => $t('Upgrade 12.0.4, 12.0.5 or 12.0.6 to 12.0.7', 'ارتقای ۱۲٫۰٫۴، ۱۲٫۰٫۵ یا ۱۲٫۰٫۶ به ۱۲٫۰٫۷'),
        'rollback --snapshot=ID --offline' => $t('Roll back code and keep new data', 'بازگشت نسخه با حفظ داده‌های جدید'),
        'restore --snapshot=ID --offline' => $t('Replace the site with a full snapshot', 'جایگزینی کامل سایت از پشتیبان'),
    ] as $cmd => $label): ?>
      <details><summary><?= $label ?></summary><code dir="ltr">php scripts/standalone-upgrade.php --site=/srv/site --action=<?= Security::e($cmd) ?></code></details>
    <?php endforeach; ?>
  <?php elseif ($toolPath === '/admin/redirects'): ?>
    <p><?= $t('Use local paths. Existing pages take precedence. Reusing a source updates its destination.', 'از مسیرهای داخلی استفاده کنید. صفحه‌های موجود اولویت دارند. ثبت مجدد یک مبدأ، مقصد آن را به‌روزرسانی می‌کند.') ?></p>
    <form method="post"><?= $csrf ?>
      <label><?= $t('Old path','مسیر قبلی') ?><input name="source" required dir="ltr" placeholder="/old-page" maxlength="499"></label>
      <label><?= $t('Destination','مقصد') ?><input name="target" required dir="ltr" placeholder="/fa" maxlength="2048"></label>
      <label><?= $t('Status','وضعیت') ?><select name="code" dir="ltr"><option>301</option><option>302</option><option>307</option><option>308</option></select></label>
      <button type="submit" name="action" value="save"><?= $t('Save redirect','ذخیرهٔ تغییرمسیر') ?></button>
    </form>
    <?php foreach ($rows as $item): ?>
      <form method="post" class="owner-row"><?= $csrf ?>
        <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
        <bdi dir="ltr"><?= Security::e($item['source_path'].' → '.$item['target_url'].' ('.$item['status_code'].')') ?></bdi>
        <span><?= $t('Hits','بازدید') ?> <bdi><?= (int)$item['hits'] ?></bdi></span>
        <button type="submit" name="action" value="delete"><?= $t('Delete','حذف') ?></button>
      </form>
    <?php endforeach; ?>
  <?php elseif ($toolPath === '/admin/marketplace'): ?>
    <p><?= $t('Choose a bundled theme for this site. Only compatible packages shipped with the release are available.', 'یک قالب همراه نسخه را برای همین سایت انتخاب کنید. تنها بسته‌های سازگار همراه نسخه در دسترس هستند.') ?></p>
    <div class="owner-columns">
      <?php foreach ($rows as $item): if ($item['extension_type'] !== 'theme') continue; ?>
        <section>
          <h2><bdi><?= Security::e($item['name']) ?></bdi></h2>
          <bdi dir="ltr"><?= Security::e($item['extension_key'].' · '.$item['version']) ?></bdi>
          <?php if ($active === $item['extension_key']): ?>
            <p><strong><?= $t('Active','فعال') ?></strong> · <a href="/admin/customizer"><?= $t('Customize','شخصی‌سازی') ?></a></p>
          <?php else: ?>
            <form method="post"><?= $csrf ?><input type="hidden" name="action" value="select_theme">
              <button type="submit" name="theme" value="<?= Security::e($item['extension_key']) ?>"><?= $t('Use this theme','انتخاب قالب') ?></button>
            </form>
          <?php endif; ?>
        </section>
      <?php endforeach; ?>
    </div>
    <h2><?= $t('Bundled modules available here','افزونه‌های همراه در دسترس') ?></h2>
    <ul><?php foreach ($rows as $item): if ($item['extension_type'] !== 'module') continue; ?>
      <li><bdi><?= Security::e($item['name']) ?></bdi> · <bdi dir="ltr"><?= Security::e($item['version']) ?></bdi></li>
    <?php endforeach; ?></ul>
    <a href="/admin/extensions"><?= $t('Module requests','درخواست‌های افزونه') ?></a>
  <?php else: ?>
    <dl><?php foreach ($rows as $name => $value): ?>
      <div><dt><bdi dir="ltr"><?= Security::e($name) ?></bdi></dt><dd><?= is_bool($value) ? ($value ? $t('OK','سالم') : $t('Check','نیازمند بررسی')) : '<bdi dir="ltr">'.Security::e($value).'</bdi>' ?></dd></div>
    <?php endforeach; ?></dl>
    <p><?= $active ? $t('Page cache is on.','کش صفحه‌ها فعال است.') : $t('Page cache is off.','کش صفحه‌ها غیرفعال است.') ?></p>
    <form method="post"><?= $csrf ?><button type="submit" name="action" value="flush"><?= $t('Clear page cache','پاک‌کردن کش صفحه‌ها') ?></button></form>
    <a href="/admin/backup"><?= $headings['/admin/backup'] ?></a>
  <?php endif; ?>
</section>
