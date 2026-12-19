<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">ماژول بازاریابی و افزایش نرخ تبدیل (vazin-campaigns)</span>
    <h1>کمپین‌های فروش، جشنواره‌ها و شمارش معکوس</h1>
    <p>کمپین فروش زمان‌دار با کد تخفیف بسازید و با بلوک <code dir="ltr">vazin-campaigns/countdown</code> یا شورت‌کد <code dir="ltr">[countdown]</code> نمایش دهید.</p>
  </div>
  <span class="metric"><b><?= count($campaigns) ?></b> کمپین فعال</span>
</section>
<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section class="grid two cms-promotion-tools">
  <form class="card" method="post">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <h2>ایجاد کمپین جشنواره جدید</h2>
    <div class="form-grid">
      <label>عنوان جشنواره<input name="title" required placeholder="جشنواره فروش پایان فصل"></label>
      <label>کد تخفیف (اختیاری)<input name="coupon_code" dir="ltr" placeholder="VAZIN30"></label>
      <label class="wide">پیام ترغیب‌کننده<textarea name="message" rows="2" placeholder="تا ۳۰٪ تخفیف ویژه روی تمام محصولات دیجیتال"></textarea></label>
      <label>زمان پایان جشنواره<input type="datetime-local" name="ends_at"></label>
      <label>پیوند مقصد<input name="cta_url" dir="ltr" value="/shop"></label>
    </div>
    <button type="submit" style="margin-top:.75rem">فعال‌سازی کمپین</button>
  </form>

  <div class="card">
    <h2>کمپین‌های فعال</h2>
    <?php foreach ($campaigns as $c): ?>
      <div style="padding:.6rem 0;border-bottom:1px solid var(--border,#dce3ee)">
        <strong><?= Security::e((string)$c['title']) ?></strong>
        <?php if (!empty($c['coupon_code'])): ?> · <code dir="ltr"><?= Security::e((string)$c['coupon_code']) ?></code><?php endif; ?>
        <br><small class="muted">پایان: <span dir="ltr"><?= Security::e((string)$c['ends_at']) ?></span></small>
      </div>
    <?php endforeach; ?>
    <?php if (!$campaigns): ?><p class="muted">هنوز کمپینی ثبت نشده است.</p><?php endif; ?>
  </div>
</section>
