<?php
declare(strict_types=1);
use VazinCMS\Security;

$filterMime = trim((string)($_GET['mime'] ?? ''));
$searchTerm = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$filteredMedia = array_values(array_filter($media, static function (array $m) use ($filterMime, $searchTerm): bool {
    if ($filterMime === 'image' && !str_starts_with((string)$m['mime_type'], 'image/')) return false;
    if ($filterMime === 'pdf' && (string)$m['mime_type'] !== 'application/pdf') return false;
    if ($searchTerm !== '' && !str_contains(mb_strtolower((string)$m['file_name'] . ' ' . (string)$m['alt_text']), $searchTerm)) return false;
    return true;
}));
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">مدیریت فایل و دارایی‌های دیجیتال</span>
    <h1>کتابخانه رسانه هوشمند</h1>
    <p>بارگذاری امن با تولید خودکار نسخه‌های بهینه، تشخیص فایل تکراری (SHA-256)، جست‌وجو و ویرایش متن جایگزین سئو.</p>
  </div>
  <span class="metric"><b><?= count($media) ?></b> کل فایل‌ها</span>
</section>

<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<form class="card" method="get" action="/admin/media" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:end;margin-bottom:1rem">
  <label style="flex:1;min-width:220px">جست‌وجو در نام فایل یا متن جایگزین
    <input type="search" name="q" value="<?= Security::e((string)($_GET['q'] ?? '')) ?>" placeholder="جست‌وجو…">
  </label>
  <label>نوع فایل
    <select name="mime">
      <option value="">همه فایل‌ها</option>
      <option value="image" <?= $filterMime === 'image' ? 'selected' : '' ?>>تصاویر (JPG, PNG, WebP, GIF)</option>
      <option value="pdf" <?= $filterMime === 'pdf' ? 'selected' : '' ?>>اسناد PDF</option>
    </select>
  </label>
  <button type="submit" class="button secondary">اعمال فیلتر</button>
</form>

<section class="media-layout">
  <form class="card upload-card" method="post" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <h2>بارگذاری فایل جدید</h2>
    <label>انتخاب فایل
      <input type="file" name="media" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" required>
    </label>
    <label>متن جایگزین (Alt Text برای سئو و دسترس‌پذیری)
      <input name="alt_text" maxlength="255" placeholder="توضیح دقیق محتوای تصویر">
    </label>
    <small>حداکثر ۱۰ مگابایت؛ بررسی MIME واقعی و تولید خودکار پیش‌نمایش انجام می‌شود.</small>
    <button type="submit">بارگذاری امن</button>
  </form>

  <div class="media-grid">
    <?php foreach ($filteredMedia as $item): ?>
      <article class="media-card">
        <?php if (str_starts_with((string)$item['mime_type'], 'image/')): ?>
          <img src="/uploads/<?= Security::e((string)$item['stored_name']) ?>" alt="<?= Security::e((string)$item['alt_text']) ?>" loading="lazy">
        <?php else: ?>
          <div class="file-icon">PDF</div>
        <?php endif; ?>
        <strong><?= Security::e((string)$item['file_name']) ?></strong>
        <small>
          <?= number_format(((int)$item['file_size']) / 1024, 1) ?> KB
          <?php if (!empty($item['width']) && !empty($item['height'])): ?>
            · <span dir="ltr"><?= (int)$item['width'] ?>×<?= (int)$item['height'] ?></span>
          <?php endif; ?>
        </small>
        <input readonly dir="ltr" value="/uploads/<?= Security::e((string)$item['stored_name']) ?>" data-copy title="نشانی عمومی فایل">
        <form method="post" style="margin-top:.35rem">
          <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
          <input type="hidden" name="action" value="update_alt">
          <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
          <div style="display:flex;gap:.3rem">
            <input name="alt_text" maxlength="255" value="<?= Security::e((string)$item['alt_text']) ?>" placeholder="متن جایگزین (Alt)">
            <button type="submit" class="button secondary">ثبت</button>
          </div>
        </form>
        <form method="post" data-confirm="این رسانه حذف شود؟" style="margin-top:.35rem">
          <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
          <button type="submit" class="danger">حذف</button>
        </form>
      </article>
    <?php endforeach; ?>
    <?php if (!$filteredMedia): ?>
      <div class="empty-state">
        <b>رسانه‌ای یافت نشد</b>
        <p>فایل جدیدی از کادر کناری بارگذاری کنید.</p>
      </div>
    <?php endif; ?>
  </div>
</section>
