<?php
declare(strict_types=1);

use VazinCMS\Security;

$fa = $setupUiLocale === 'fa';
$errors = $fa ? [
    'session' => 'نشست فرم منقضی شد. صفحه را دوباره باز کنید.',
    'key' => 'کلید نصب معتبر نیست.',
    'fields' => 'نام سایت، ایمیل، نام مدیر و رمز عبور را بررسی کنید.',
    'install' => 'نصب انجام نشد. تازه‌بودن پوشهٔ نصب، افزونه‌های PHP و دسترسی نوشتن را بررسی کنید.',
] : [
    'session' => 'This form expired. Reload the page and try again.',
    'key' => 'The setup key is invalid.',
    'fields' => 'Check the site name, email, owner name and password.',
    'install' => 'Installation could not finish. Check that the folder is fresh, the PHP extensions are enabled and PHP can write to the site folder.',
];
?>
<section class="auth">
  <h1><?= Security::e($title) ?></h1>
  <p><a href="/install?ui_lang=<?= $fa ? 'en' : 'fa' ?>" lang="<?= $fa ? 'en' : 'fa' ?>" dir="<?= $fa ? 'ltr' : 'rtl' ?>"><?= $fa ? 'English' : 'فارسی' ?></a></p>
  <?php if (!$available): ?>
    <p><?= $fa ? 'برای باز کردن فرم نصب، فایل تنظیمات خصوصی نصب را در فایل‌منیجر هاست آماده کنید.' : 'Prepare the private setup file in your hosting file manager to open this form.' ?></p>
    <p><a href="https://github.com/MohammadVazin/VazinCMS/blob/main/docs/<?= $fa ? 'INSTALL-FA.md' : 'INSTALL.md' ?>"><?= $fa ? 'راهنمای نصب' : 'Installation guide' ?></a></p>
  <?php else: ?>
    <?php if (isset($errors[$error])): ?>
      <div class="alert error" role="alert"><?= Security::e($errors[$error]) ?></div>
    <?php endif; ?>
    <form method="post" action="/install?ui_lang=<?= $fa ? 'fa' : 'en' ?>">
      <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
      <label><?= $fa ? 'کلید یک‌بارمصرف نصب' : 'One-time setup key' ?>
        <input type="password" name="setup_key" dir="ltr" autocomplete="off" spellcheck="false" maxlength="128" required>
      </label>
      <label><?= $fa ? 'نام سایت' : 'Site name' ?>
        <input name="site_name" maxlength="160" required value="<?= Security::e($old['site_name'] ?? '') ?>">
      </label>
      <label><?= $fa ? 'زبان سایت' : 'Site language' ?>
        <select name="default_locale">
          <?php foreach (['en' => 'English', 'fa' => 'فارسی', 'ar' => 'العربية', 'ru' => 'Русский'] as $code => $language): ?>
            <option lang="<?= $code ?>" value="<?= $code ?>" <?= $code === ($old['default_locale'] ?? 'en') ? 'selected' : '' ?>><?= $language ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><?= $fa ? 'نام مدیر' : 'Administrator name' ?>
        <input name="name" autocomplete="name" maxlength="160" required value="<?= Security::e($old['name'] ?? '') ?>">
      </label>
      <label><?= $fa ? 'ایمیل مدیر' : 'Administrator email' ?>
        <input name="email" type="email" dir="ltr" autocomplete="username" maxlength="254" required value="<?= Security::e($old['email'] ?? '') ?>">
      </label>
      <label><?= $fa ? 'رمز مدیر (حداقل ۱۲ نویسه)' : 'Administrator password (at least 12 characters)' ?>
        <input name="password" type="password" dir="ltr" autocomplete="new-password" minlength="12" maxlength="72" required>
      </label>
      <button type="submit"><?= $fa ? 'نصب و ساخت سایت' : 'Install and create site' ?></button>
    </form>
  <?php endif; ?>
</section>
