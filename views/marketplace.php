<?php
declare(strict_types=1);
use VazinCMS\Security;
$q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$kindFilter = trim((string)($_GET['kind'] ?? 'all'));
$filtered = array_values(array_filter($extensions, static function (array $ext) use ($q, $kindFilter): bool {
    if ($kindFilter === 'module' && ($ext['extension_type'] ?? '') !== 'module') return false;
    if ($kindFilter === 'theme' && ($ext['extension_type'] ?? '') !== 'theme') return false;
    if ($q !== '' && !str_contains(mb_strtolower(($ext['name'] ?? '') . ' ' . ($ext['extension_key'] ?? '') . ' ' . ($ext['description'] ?? '')), $q)) return false;
    return true;
}));
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">اکوسیستم رسمی ماژول‌محور</span>
    <h1>مارکت‌پلیس افزونه‌ها، قالب‌ها و کیت‌های آماده</h1>
    <p>تمام افزونه‌ها بر پایه استاندارد امنیتی Schema v2 با جداسازی دیتابیس و بدون تداخل اجرا می‌شوند.</p>
  </div>
  <div class="title-actions">
    <span class="metric"><b><?= count($extensions) ?></b> بسته نصب‌شده</span>
    <a class="button secondary" href="/admin/blueprints">نصب یک‌کلیکی کیت‌های سایت (<?= count($blueprints) ?>)</a>
  </div>
</section>

<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<div class="card" style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:end;margin-bottom:1.25rem">
  <form method="get" action="/admin/marketplace" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:end;flex:1">
    <label style="flex:1;min-width:220px">جست‌وجوی فوری ماژول یا قالب
      <input type="search" name="q" value="<?= Security::e((string)($_GET['q'] ?? '')) ?>" placeholder="فروشگاه، آموزشگاه، سئو، فرم‌ساز، اسلایدر…">
    </label>
    <label>نوع بسته
      <select name="kind">
        <option value="all" <?= $kindFilter === 'all' ? 'selected' : '' ?>>همه (ماژول‌ها و قالب‌ها)</option>
        <option value="module" <?= $kindFilter === 'module' ? 'selected' : '' ?>>فقط ماژول‌ها</option>
        <option value="theme" <?= $kindFilter === 'theme' ? 'selected' : '' ?>>فقط قالب‌ها</option>
      </select>
    </label>
    <button type="submit" class="button secondary">جست‌وجو</button>
  </form>

  <form method="post" enctype="multipart/form-data" style="display:flex;gap:.5rem;align-items:center">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="install_zip">
    <input type="file" name="package" accept=".zip" required aria-label="بسته ZIP امضاشده">
    <button type="submit">نصب بسته ZIP</button>
  </form>
</div>

<div class="grid three" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:1rem">
  <?php foreach ($filtered as $ext):
    $manifest = json_decode((string)($ext['manifest_json'] ?? '{}'), true) ?: [];
    $perms = is_array($manifest['permissions'] ?? null) ? $manifest['permissions'] : [];
    $active = !empty($ext['is_active']);
  ?>
    <article class="card" style="display:flex;flex-direction:column;justify-content:space-between">
      <div>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
          <span class="badge"><?= ($ext['extension_type'] ?? '') === 'theme' ? '🎨 قالب' : '🧩 ماژول' ?></span>
          <small dir="ltr">v<?= Security::e((string)($ext['version'] ?? '1.0.0')) ?></small>
        </div>
        <h2 style="font-size:1.1rem;margin:0 0 .35rem"><?= Security::e((string)($ext['name'] ?? $ext['extension_key'])) ?></h2>
        <p class="muted" style="font-size:.9rem"><?= Security::e((string)($ext['description'] ?? $manifest['description'] ?? '')) ?></p>
        <?php if ($perms): ?>
          <div style="display:flex;flex-wrap:wrap;gap:4px;margin:.6rem 0">
            <?php foreach (array_slice($perms, 0, 5) as $p): ?>
              <code style="font-size:.75rem;padding:2px 6px;background:var(--bg,#f5f7fb);border-radius:6px"><?= Security::e((string)$p) ?></code>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;margin-top:1rem;padding-top:.75rem;border-top:1px solid var(--border,#dce3ee)">
        <span class="status <?= $active ? 'published' : 'draft' ?>"><?= $active ? 'فعال' : 'غیرفعال' ?></span>
        <form method="post">
          <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
          <input type="hidden" name="extension_key" value="<?= Security::e((string)$ext['extension_key']) ?>">
          <input type="hidden" name="action" value="<?= $active ? 'deactivate' : 'activate' ?>">
          <button type="submit" class="button <?= $active ? 'secondary' : '' ?>"><?= $active ? 'غیرفعال‌سازی' : 'فعال‌سازی یک‌کلیکی' ?></button>
        </form>
      </div>
    </article>
  <?php endforeach; ?>
</div>
