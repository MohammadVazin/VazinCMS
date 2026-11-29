<?php
declare(strict_types=1);
use VazinCMS\Security;
$vals = $designState['values'] ?? [];
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">طراحی زنده بدون کدنویسی</span>
    <h1>سفارشی‌ساز زنده ظاهر (Live Customizer)</h1>
    <p>رنگ برند، هویت بصری، قالب فعال و متغیرهای طراحی را تغییر دهید و هم‌زمان پیش‌نمایش زنده سایت را در دسکتاپ، تبلت و موبایل ببینید.</p>
  </div>
  <div class="title-actions">
    <button type="button" class="button secondary" data-preview-width="100%">دسکتاپ</button>
    <button type="button" class="button secondary" data-preview-width="768px">تبلت</button>
    <button type="button" class="button secondary" data-preview-width="390px">موبایل</button>
  </div>
</section>

<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section style="display:grid;grid-template-columns:minmax(310px,380px) minmax(0,1fr);gap:1.25rem;align-items:start">
  <div style="display:grid;gap:1rem">
    <form class="card" method="post">
      <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
      <input type="hidden" name="action" value="save_design">
      <h2>هویت و رنگ‌بندی زنده</h2>
      <label>نام برند / سایت
        <input name="site_name" value="<?= Security::e((string)($settings['site_name'] ?? 'VazinCMS')) ?>">
      </label>
      <label>شعار سایت
        <input name="site_tagline" value="<?= Security::e((string)($settings['site_tagline'] ?? '')) ?>">
      </label>
      <label>رنگ اصلی برند
        <input type="color" name="primary_color" value="<?= Security::e((string)($settings['primary_color'] ?? '#2457c5')) ?>">
      </label>
      <label>متن فوتر
        <input name="footer_text" value="<?= Security::e((string)($settings['footer_text'] ?? '')) ?>">
      </label>
      <button type="submit" style="margin-top:.75rem;width:100%">ذخیره و به‌روزرسانی پیش‌نمایش</button>
    </form>

    <div class="card">
      <h2>قالب‌های رسمی نصب‌شده</h2>
      <?php foreach ($themes as $th): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:.5rem 0;border-bottom:1px solid var(--border,#dce3ee)">
          <div>
            <strong><?= Security::e((string)($th['name'] ?? $th['extension_key'])) ?></strong><br>
            <small class="muted">نسخه <?= Security::e((string)($th['version'] ?? '1.0.0')) ?></small>
          </div>
          <?php if (!empty($th['is_active'])): ?>
            <span class="badge success">قالب فعال</span>
          <?php else: ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
              <input type="hidden" name="action" value="activate_theme">
              <input type="hidden" name="theme_key" value="<?= Security::e((string)$th['extension_key']) ?>">
              <button type="submit" class="button secondary">فعال‌سازی</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <div style="margin-top:.75rem;display:flex;gap:.5rem;flex-wrap:wrap">
        <a class="button ghost" href="/admin/design">توکن‌های پیشرفته طراحی</a>
        <a class="button ghost" href="/admin/template-builder">قالب‌ساز هدر و فوتر</a>
      </div>
    </div>
  </div>

  <div class="card" style="padding:.75rem;text-align:center;overflow-x:auto">
    <iframe id="vz-live-frame" src="/?preview=1" title="پیش‌نمایش زنده سایت" style="width:100%;height:720px;border:1px solid var(--border,#dce3ee);border-radius:14px;background:#fff;transition:width .25s ease"></iframe>
  </div>
</section>
<script nonce="<?= Security::e(Security::cspNonce()) ?>">
document.querySelectorAll('[data-preview-width]').forEach(btn => {
  btn.addEventListener('click', () => {
    const f = document.getElementById('vz-live-frame');
    if (f) f.style.width = btn.dataset.previewWidth || '100%';
  });
});
</script>
