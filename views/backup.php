<?php
declare(strict_types=1);
use VazinCMS\{CoreUpdateBridge, Security, UiLocale};

$t = static fn(string $en, string $fa): string => Security::e(UiLocale::locale() === 'fa' ? $fa : $en);
$csrf = Security::e(Security::csrf());
?>
<section class="panel cms-owner-tool">
  <h1><?= $t('Backup and restore', 'پشتیبان‌گیری و بازیابی محتوا') ?></h1>
  <div class="owner-row">
    <?php if (($user['role'] ?? '') === 'owner' && CoreUpdateBridge::configured()): ?>
      <a href="/admin/updates"><?= $t('Check for core updates', 'بررسی به‌روزرسانی هسته') ?></a>
    <?php endif; ?>
    <a href="/admin/content-migration"><?= $t('Import from WordPress', 'درون‌ریزی از وردپرس') ?></a>
  </div>
  <?php if ($error): ?>
    <p role="alert"><?= match ($error) {
        'expired' => $t('Your session expired. Reload the page and try again.', 'درخواست منقضی شده است. صفحه را دوباره باز کنید.'),
        'export' => $t('Could not create the backup. Check site health.', 'تهیهٔ پشتیبان ممکن نشد. سلامت سایت را بررسی کنید.'),
        default => $t('Restore could not be confirmed. Check the original file, its size and the confirmation below.', 'بازیابی تأیید نشد. فایل اصلی، حجم آن و تأیید بازیابی را بررسی کنید.'),
    } ?></p>
  <?php elseif (is_array($stats)): ?>
    <p role="status">
      <?= $t('Content restored.', 'محتوا بازیابی شد.') ?>
      <?= $t('Pages added', 'صفحه‌های افزوده‌شده') ?> <bdi dir="ltr"><?= (int)$stats['pages'] ?></bdi> ·
      <?= $t('Existing pages skipped', 'صفحه‌های تکراری ردشده') ?> <bdi dir="ltr"><?= (int)$stats['pages_skipped'] ?></bdi> ·
      <?= $t('Drafts added', 'پیش‌نویس‌های افزوده‌شده') ?> <bdi dir="ltr"><?= (int)$stats['pages_drafted'] ?></bdi>
    </p>
  <?php endif; ?>
  <div class="owner-columns">
    <section>
      <h2><?= $t('Download content', 'دریافت پشتیبان محتوا') ?></h2>
      <p><?= $t('Includes pages, drafts, categories, tags, menus, widgets, redirects and selected settings. Store the file privately.', 'این فایل شامل صفحه‌ها، پیش‌نویس‌ها، دسته‌ها، برچسب‌ها، منوها، ابزارک‌ها، تغییرمسیرها و برخی تنظیمات است. آن را در جای امن نگه دارید.') ?></p>
      <p><?= $t('Accounts, uploaded files and module data require a full backup.', 'برای حساب‌ها، فایل‌های بارگذاری‌شده و داده‌های افزونه‌ها پشتیبان کامل بگیرید.') ?></p>
      <form method="post">
        <input type="hidden" name="_csrf" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="export_json">
        <button type="submit"><?= $t('Download JSON', 'دریافت فایل پشتیبان') ?></button>
      </form>
    </section>
    <section>
      <h2><?= $t('Restore content', 'بازیابی محتوا') ?></h2>
      <p><?= $t('Only use a trusted backup. Existing pages are skipped. Published content may go live immediately. Settings and redirects can change.', 'فقط از فایل مطمئن استفاده کنید. صفحه‌های تکراری رد می‌شوند. مطالب منتشرشده ممکن است بلافاصله نمایش داده شوند و تنظیمات و تغییرمسیرها تغییر کنند.') ?></p>
      <form method="post" enctype="multipart/form-data" id="restore-content">
        <input type="hidden" name="_csrf" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="import_json">
        <label><bdi dir="ltr">JSON</bdi> <?= $t('up to 10 MiB or your hosting limit', 'تا ۱۰ مگابایت یا سقف پایین‌تر هاست') ?>
          <input type="file" name="backup_file" accept=".json,application/json" required>
        </label>
        <label><input type="checkbox" name="confirm" required value="1"> <?= $t('I have a current backup and approve the restore.', 'پشتیبان فعلی را دارم و بازیابی را تأیید می‌کنم.') ?></label>
        <button type="submit"><?= $t('Verify and restore', 'بررسی و بازیابی') ?></button>
      </form>
    </section>
  </div>
</section>
