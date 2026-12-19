<?php
declare(strict_types=1);
use VazinCMS\{Security, UiLocale};
$t = static fn(string $fa, string $en): string => UiLocale::locale() === 'fa' ? $fa : $en;
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$q = mb_strtolower($query);
$kindFilter = in_array($_GET['kind'] ?? '', ['module','theme'], true) ? $_GET['kind'] : 'all';
$filtered = array_filter($extensions, static function (array $ext) use ($q, $kindFilter): bool {
    if ($kindFilter !== 'all' && $ext['extension_type'] !== $kindFilter) return false;
    return $q === '' || str_contains(mb_strtolower($ext['name'].' '.$ext['extension_key'].' '.($ext['description'] ?? '')), $q);
});
?>
<section class="panel cms-owner-tool stack">
  <h1><?= $t('بازار افزونه‌ها','Extension marketplace') ?></h1>
  <div class="owner-row">
    <strong><?= $t('بسته‌های نصب‌شده','Installed packages') ?> (<?= count($extensions) ?>)</strong>
    <a href="/admin/blueprints"><?= $t('کیت‌های آمادهٔ سایت','Starter kits') ?> (<?= count($blueprints) ?>)</a>
  </div>
  <?php if ($saved): ?><p role="status"><?= $t('تغییرات ذخیره شد.', 'Changes saved.') ?></p><?php endif ?>
  <?php if ($error): ?><p role="alert"><?= $t('عملیات انجام نشد. سازگاری و وضعیت بسته را بررسی کنید.', 'Could not complete the action. Check the package status and compatibility.') ?></p><?php endif ?>
  <form method="get" action="/admin/marketplace" class="owner-row">
    <label><?= $t('جست‌وجوی ماژول یا قالب','Find a module or theme') ?>
      <input type="search" dir="auto" name="q" value="<?= Security::e($query) ?>">
    </label>
    <label><?= $t('نوع بسته','Package type') ?>
      <select name="kind">
        <option value="all" <?= $kindFilter === 'all' ? 'selected' : '' ?>><?= $t('همه','All') ?></option>
        <option value="module" <?= $kindFilter === 'module' ? 'selected' : '' ?>><?= $t('ماژول‌ها','Modules') ?></option>
        <option value="theme" <?= $kindFilter === 'theme' ? 'selected' : '' ?>><?= $t('قالب‌ها','Themes') ?></option>
      </select>
    </label>
    <button type="submit"><?= $t('جست‌وجو','Search') ?></button>
  </form>
  <?php if ($canManage): ?>
    <details>
      <summary><?= $t('نصب بستهٔ امضاشده','Install a signed package') ?></summary>
      <p><?= $t('فعال‌سازی فقط برای بسته‌های همراه این نسخه امکان‌پذیر است.', 'Only packages bundled with this release can be activated.') ?></p>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
        <input type="hidden" name="action" value="install_zip">
        <label><?= $t('فایل فشرده','ZIP archive') ?><input type="file" name="package" accept=".zip" required></label>
        <button type="submit"><?= $t('نصب بسته','Install package') ?></button>
      </form>
    </details>
  <?php endif ?>
  <?php if (!$filtered): ?>
    <p role="status"><?= $t('بسته‌ای پیدا نشد.', 'No matching packages.') ?> <a href="/admin/marketplace"><?= $t('نمایش همه','Show all') ?></a></p>
  <?php endif ?>
  <div class="owner-columns">
    <?php foreach ($filtered as $ext):
        $active = $ext['status'] === 'active';
        $theme = $ext['extension_type'] === 'theme';
        $available = $ext['source'] === 'bundled' && $ext['status'] === 'inactive' && !$ext['compatibility_errors'];
        $permissions = $ext['manifest']['permissions'] ?? [];
    ?>
      <section>
        <div class="owner-row">
          <span><?= $theme ? $t('قالب','Theme') : $t('ماژول','Module') ?></span>
          <bdi dir="ltr">v<?= Security::e((string)$ext['version']) ?></bdi>
        </div>
        <h2><bdi><?= Security::e((string)$ext['name']) ?></bdi></h2>
        <p dir="auto"><?= Security::e((string)($ext['description'] ?? '')) ?></p>
        <?php if (is_array($permissions) && $permissions): ?>
          <details>
            <summary><?= $t('دسترسی‌ها','Permissions') ?></summary>
            <?php foreach ($permissions as $permission): ?>
              <code dir="ltr"><?= Security::e((string)$permission) ?></code>
            <?php endforeach ?>
          </details>
        <?php endif ?>
        <div class="owner-row">
          <strong><?= $active ? $t('فعال','Active') : ($available ? $t('غیرفعال','Inactive') : $t('فعال‌سازی در دسترس نیست','Activation unavailable')) ?></strong>
          <?php if ($canManage && ($available || ($active && !$theme))): ?>
            <form method="post">
              <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
              <input type="hidden" name="extension_key" value="<?= Security::e((string)$ext['extension_key']) ?>">
              <input type="hidden" name="action" value="<?= $active ? 'deactivate' : 'activate' ?>">
              <button type="submit"><?= $active ? $t('غیرفعال‌سازی','Deactivate') : $t('فعال‌سازی','Activate') ?></button>
            </form>
          <?php endif ?>
        </div>
      </section>
    <?php endforeach ?>
  </div>
</section>
