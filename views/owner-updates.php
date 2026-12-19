<?php
declare(strict_types=1);
use VazinCMS\{Security, UiLocale};
$t = static fn(string $en, string $fa): string => Security::e(UiLocale::locale() === 'fa' ? $fa : $en);
$csrf = Security::e(Security::csrf());
$messages = [
    'pending' => $t('The server is preparing the backup and update. This page will refresh automatically.', 'سرور در حال تهیهٔ پشتیبان و اجرای به‌روزرسانی است. این صفحه خودکار تازه می‌شود.'),
    'applied' => $t('The new version is running. Your backup has been retained.', 'نسخهٔ جدید فعال شد. پشتیبان پیش از به‌روزرسانی نگهداری شده است.'),
    'expired' => $t('This offer expired or the version changed. Check again before installing.', 'فرصت نصب پایان یافته یا نسخه تغییر کرده است. دوباره نسخه را بررسی کنید.'),
    'failed' => $t('The update could not be confirmed. Verify the running version, available space, package integrity and site activity before retrying.', 'به‌روزرسانی تأیید نشد. پیش از تلاش دوباره، نسخهٔ فعال، فضای آزاد، سلامت بسته و درخواست‌های هم‌زمان را بررسی کنید.'),
];
?>
<section class="panel cms-owner-tool cms-core-update">
  <h1><?= $t('Core updates','به‌روزرسانی هسته') ?></h1>
  <p><?= $t('Updates are downloaded only from the official VazinCMS release on GitHub.', 'به‌روزرسانی فقط از انتشار رسمی وزین سی‌ام‌اس در گیت‌هاب دریافت می‌شود.') ?></p>
  <?php if (isset($messages[$notice])): ?>
    <p role="<?= in_array($notice,['expired','failed'],true) ? 'alert' : 'status' ?>"><?= $messages[$notice] ?></p>
  <?php endif; ?>
  <?php if (!$managed && isset($_SESSION['core_snapshot'])): ?>
    <p><?= $t('Last backup ID','شناسهٔ آخرین پشتیبان') ?> <bdi dir="ltr"><?= Security::e((string)$_SESSION['core_snapshot']) ?></bdi></p>
  <?php endif; ?>
  <dl>
    <div><dt><?= $t('Installed version', 'نسخهٔ فعال') ?></dt><dd><bdi dir="ltr"><?= Security::e($current) ?></bdi></dd></div>
    <?php if ($notice !== 'pending'): ?>
      <div><dt><?= $t('Latest stable release','آخرین نسخهٔ پایدار') ?></dt>
        <dd><?php if ($release): ?><bdi dir="ltr"><?= Security::e($release['version']) ?></bdi>
        <?php else: ?><?= $t('Unavailable','نامشخص') ?><?php endif; ?></dd>
      </div>
    <?php endif; ?>
  </dl>
  <?php if ($notice === 'pending'): ?>
    <script nonce="<?= Security::e(Security::cspNonce()) ?>">
      // Wait out a short worker restart without navigating to a gateway error.
      let attempts = 0;
      async function refreshUpdate() {
        try {
          const response = await fetch('/health', {cache:'no-store'});
          if (response.ok && (await response.json()).ok) {
            location.replace('/admin/updates');
            return;
          }
        } catch {}
        if (++attempts < 30) setTimeout(refreshUpdate, 3000);
      }
      setTimeout(refreshUpdate, 5000);
    </script>
  <?php else: ?>
    <?php if (!$release): ?>
      <p role="alert"><?= $t('Could not verify the official release. Check the connection and try again.', 'بررسی نسخهٔ رسمی ممکن نشد. اتصال را بررسی کنید و دوباره تلاش کنید.') ?></p>
    <?php elseif (version_compare($current, $release['version'], '>=')): ?>
      <p role="status"><?= $t('No newer stable version is available.', 'نسخهٔ پایدار جدیدتری در دسترس نیست.') ?></p>
    <?php elseif ($offerToken !== null): ?>
      <h2><?= $t('Ready to update', 'آمادهٔ به‌روزرسانی') ?></h2>
      <p><?= $t('Save open edits first. The site may pause briefly while files are switched.', 'ابتدا ویرایش‌های باز را ذخیره کنید. هنگام تعویض فایل‌ها ممکن است سایت برای چند لحظه در دسترس نباشد.') ?></p>
      <form method="post" action="/admin/updates" id="install-core-update">
        <input type="hidden" name="_csrf" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="install">
        <input type="hidden" name="offer" value="<?= Security::e($offerToken) ?>">
        <button type="submit"><?= $t('Back up and update to', 'پشتیبان‌گیری و به‌روزرسانی به') ?> <bdi dir="ltr"><?= Security::e($release['version']) ?></bdi></button>
      </form>
    <?php elseif ($ready): ?>
      <p><?= $t('This release requires a separate migration. Automatic installation is unavailable.', 'این نسخه به انتقال جداگانهٔ داده نیاز دارد. نصب خودکار در دسترس نیست.') ?></p>
    <?php endif; ?>
    <?php if (!$ready): ?>
      <p><?= $managed
        ? $t('The update service is unavailable. Check site health.', 'سرویس به‌روزرسانی در دسترس نیست. سلامت سایت را بررسی کنید.')
        : $t('One-click updates require Linux, a standard SQLite install, PHP cURL and ZIP, and a writable private parent directory.', 'به‌روزرسانی یک‌کلیکی به لینوکس، نصب استاندارد با پایگاه دادهٔ محلی و امکان نوشتن در پوشهٔ خصوصی بالادست نیاز دارد. افزونه‌های زیپ و کرل پی‌اچ‌پی هم باید فعال باشند.') ?></p>
    <?php endif; ?>
    <form method="post" action="/admin/updates" id="refresh-core-update">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="check">
      <button type="submit" class="<?= $offerToken !== null ? 'secondary' : 'primary' ?>"><?= $t('Check again','بررسی دوباره') ?></button>
    </form>
  <?php endif; ?>
  <h2><?= $t('What happens during installation?', 'هنگام نصب چه اتفاقی می‌افتد؟') ?></h2>
  <ol>
    <li><?= $t('The official ZIP, its checksum and the files inside are verified.', 'اصالت مسیر دریافت، صحت فایل زیپ و فایل‌های داخل آن بررسی می‌شود.') ?></li>
    <li><?= $t('A private snapshot saves the current site, database and uploads before switching versions.', 'قبل از تعویض نسخه، یک پشتیبان خصوصی شامل هسته، پایگاه داده و فایل‌های بارگذاری‌شده ذخیره می‌شود.') ?></li>
    <li><?= $t('Only compatible updates are installed. Keep an independent backup off this server.', 'فقط نسخهٔ سازگار نصب می‌شود. یک پشتیبان مستقل هم خارج از سرور نگه دارید.') ?></li>
  </ol>
  <p><a href="/admin/backup"><?= $t('Backups','پشتیبان‌گیری') ?></a> ·
    <a href="/admin/site-health"><?= $t('Site health','سلامت سایت') ?></a> ·
    <a href="https://github.com/MohammadVazin/VazinCMS/releases/latest" rel="noreferrer"><?= $t('Release notes','تغییرات نسخه') ?></a></p>
</section>
