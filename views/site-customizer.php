<?php
declare(strict_types=1);
use VazinCMS\{Security, UiLocale};
$label = static fn(string $fa, string $en): string => UiLocale::locale() === 'fa' ? $fa : $en;
?>
<section class="panel cms-owner-tool stack">
  <h1><?= $label('هویت سایت', 'Site identity') ?></h1>
  <p><?= $label('نام و رنگ اصلی سایت را تنظیم کنید. اگر در طراحی سایت رنگ اختصاصی ذخیره کرده باشید، آن رنگ اولویت دارد.', 'Set the site name and base color. A custom site design can override the base color.') ?></p>
  <?php if ($saved): ?><p role="status" class="alert success"><?= $label('هویت سایت ذخیره شد.', 'Site identity saved.') ?></p><?php endif ?>
  <?php if ($error): ?><p role="alert" class="alert error"><?= $label('ذخیره نشد. نام سایت را وارد کنید و رنگی با کنتراست کافی روی سفید برگزینید.', 'Could not save. Enter a site name and use a color with enough contrast against white.') ?></p><?php endif ?>
  <form method="post" class="stack" id="site-customizer">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <label><?= $label('نام سایت', 'Site name') ?><input name="site_name" required maxlength="160" value="<?= Security::e($values['site_name']) ?>"></label>
    <label><?= $label('شعار سایت', 'Tagline') ?><input name="site_tagline" maxlength="240" value="<?= Security::e($values['site_tagline']) ?>"></label>
    <label><?= $label('رنگ اصلی', 'Base color') ?><input type="color" dir="ltr" name="primary_color" value="<?= Security::e($values['primary_color']) ?>"></label>
    <label><?= $label('متن پابرگ', 'Footer text') ?><input name="footer_text" maxlength="500" value="<?= Security::e($values['footer_text']) ?>"></label>
    <button type="submit"><?= $label('ذخیرهٔ هویت سایت', 'Save identity') ?></button>
  </form>
  <nav class="actions">
    <a href="/" target="_blank" rel="noopener"><?= $label('مشاهدهٔ سایت', 'View site') ?></a>
    <a href="/admin/design"><?= $label('طراحی و پیش‌نمایش', 'Design and preview') ?></a>
    <a href="/admin/template-builder"><?= $label('سربرگ و پابرگ', 'Header and footer') ?></a>
    <a href="/admin/marketplace"><?= $label('انتخاب قالب', 'Select theme') ?></a>
  </nav>
</section>
