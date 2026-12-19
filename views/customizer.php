<?php
declare(strict_types=1);
use VazinCMS\{Security, UiLocale};
$t = static fn(string $fa, string $en): string => UiLocale::locale() === 'fa' ? $fa : $en;
?>
<section class="panel cms-owner-tool stack">
  <h1><?= $t('سفارشی‌سازی ظاهر', 'Customize appearance') ?></h1>
  <?php if ($saved): ?><p role="status"><?= $t('تغییرات ذخیره شد.', 'Changes saved.') ?></p><?php endif ?>
  <?php if ($error): ?>
    <p role="alert"><?= $error === 'conflict'
        ? $t('طرح قبلاً تغییر کرده است. صفحه را دوباره باز کنید.', 'The design has changed. Reload the page before saving.')
        : $t('ذخیره نشد. نام سایت، خوانایی رنگ روی سفید و سازگاری قالب را بررسی کنید.', 'Could not save. Check the site name, color contrast against white and theme compatibility.') ?></p>
  <?php endif ?>
  <div class="owner-columns">
    <section>
      <h2><?= $t('هویت سایت','Site identity') ?></h2>
      <?php if ($designState['enabled']): ?>
        <p><?= $t('رنگ طرح اختصاصی بر رنگ اصلی سایت اولویت دارد.', 'The custom design overrides the base color.') ?></p>
      <?php endif ?>
      <form method="post" id="site-customizer">
        <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
        <input type="hidden" name="action" value="save_design">
        <label><?= $t('نام سایت','Site name') ?>
          <input name="site_name" dir="auto" required maxlength="160" value="<?= Security::e((string)($settings['site_name'] ?? 'VazinCMS')) ?>">
        </label>
        <label><?= $t('شعار سایت','Tagline') ?>
          <input name="site_tagline" dir="auto" maxlength="240" value="<?= Security::e((string)($settings['site_tagline'] ?? '')) ?>">
        </label>
        <label><?= $t('رنگ اصلی','Base color') ?>
          <input type="color" dir="ltr" name="primary_color" value="<?= Security::e((string)($settings['primary_color'] ?? '#3156d3')) ?>">
        </label>
        <label><?= $t('متن پابرگ','Footer text') ?>
          <input name="footer_text" dir="auto" maxlength="500" value="<?= Security::e((string)($settings['footer_text'] ?? '')) ?>">
        </label>
        <button type="submit"><?= $t('ذخیره و نمایش تغییرات','Save and refresh preview') ?></button>
      </form>
      <nav class="actions">
        <a href="/admin/design"><?= $t('طراحی سایت','Site design') ?></a>
        <a href="/admin/template-builder"><?= $t('قالب‌ساز','Template builder') ?></a>
      </nav>
    </section>
    <section>
      <h2><?= $t('قالب‌های همراه سایت','Bundled themes') ?></h2>
      <?php foreach ($themes as $th): ?>
        <div class="owner-row">
          <div>
            <strong><bdi><?= Security::e((string)($th['name'] ?? $th['extension_key'])) ?></bdi></strong>
            <bdi dir="ltr"><?= Security::e((string)$th['version']) ?></bdi>
          </div>
          <?php if ($th['status'] === 'active'): ?>
            <strong><?= $t('قالب فعال','Active theme') ?></strong>
          <?php elseif ($th['status'] !== 'inactive' || $th['compatibility_errors']): ?>
            <span><?= $t('ناسازگار','Incompatible') ?></span>
          <?php elseif ($user['role'] === 'owner'): ?>
            <form method="post">
              <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
              <input type="hidden" name="action" value="activate_theme">
              <input type="hidden" name="theme_key" value="<?= Security::e((string)$th['extension_key']) ?>">
              <button type="submit"><?= $t('انتخاب قالب','Use theme') ?></button>
            </form>
          <?php endif ?>
        </div>
      <?php endforeach ?>
      <a href="/admin/marketplace"><?= $t('بازار افزونه‌ها','Extension marketplace') ?></a>
    </section>
  </div>
  <div class="owner-row">
    <h2><?= $t('پیش‌نمایش سایت ذخیره‌شده','Saved site preview') ?></h2>
    <div class="actions">
      <button type="button" data-preview-width="100%" aria-pressed="true"><?= $t('دسکتاپ','Desktop') ?></button>
      <button type="button" data-preview-width="768px" aria-pressed="false"><?= $t('تبلت','Tablet') ?></button>
      <button type="button" data-preview-width="390px" aria-pressed="false"><?= $t('موبایل','Mobile') ?></button>
    </div>
  </div>
  <iframe id="vz-live-frame" src="/?preview=1" title="<?= $t('پیش‌نمایش سایت','Site preview') ?>"
          style="width:100%;max-width:100%;height:640px;border:1px solid var(--cms-w-line);border-radius:var(--v-ui-radius-md,12px);margin-inline:auto"></iframe>
</section>
<script nonce="<?= Security::e(Security::cspNonce()) ?>">
const previewButtons = document.querySelectorAll('[data-preview-width]');
previewButtons.forEach(btn => {
  btn.addEventListener('click', () => {
    document.getElementById('vz-live-frame').style.width = btn.dataset.previewWidth;
    previewButtons.forEach(item => item.setAttribute('aria-pressed', String(item === btn)));
  });
});
</script>
