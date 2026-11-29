<?php
declare(strict_types=1);
use VazinCMS\Security;
$inStock = !empty($product['is_digital']) || (int)($product['stock'] ?? 0) > 0;
?>
<section class="public-main" style="max-width:1100px;margin:2rem auto;padding:0 1rem">
  <nav style="margin-bottom:1rem;font-size:.9rem"><a href="/shop">فروشگاه</a> / <strong><?= Security::e((string)$product['title']) ?></strong></nav>

  <?php if ($orderReceipt): ?>
    <div class="public-card" style="border-inline-start:4px solid #059669;margin-bottom:1.5rem">
      <h2>✅ سفارش شما با موفقیت ثبت شد</h2>
      <p>شماره پیگیری سفارش: <strong dir="ltr"><?= Security::e((string)($orderReceipt['order_number'] ?? '')) ?></strong> — مبلغ قابل پرداخت: <strong><?= number_format((float)($orderReceipt['total'] ?? 0)) ?> <?= Security::e((string)($orderReceipt['currency'] ?? 'IRR')) ?></strong></p>
    </div>
  <?php endif; ?>
  <?php if ($checkoutError): ?>
    <div class="public-card" style="border-inline-start:4px solid #dc2626;margin-bottom:1.5rem"><p><?= Security::e($checkoutError) ?></p></div>
  <?php endif; ?>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(310px,1fr));gap:1.5rem;align-items:start">
    <div class="public-card">
      <?php if (!empty($product['image_url'])): ?>
        <img src="<?= Security::e((string)$product['image_url']) ?>" alt="<?= Security::e((string)$product['title']) ?>" style="width:100%;border-radius:14px;margin-bottom:1rem" loading="lazy">
      <?php endif; ?>
      <span class="vz-badge"><?= !empty($product['is_digital']) ? 'دانلود آنی دیجیتال' : ($inStock ? 'موجود در انبار (' . (int)$product['stock'] . ')' : 'ناموجود') ?></span>
      <h1 style="margin:.5rem 0"><?= Security::e((string)$product['title']) ?></h1>
      <p style="line-height:1.9"><?= nl2br(Security::e((string)$product['summary'])) ?></p>
      <div style="font-size:1.6rem;font-weight:800;color:var(--vz-primary,#2457c5);margin-top:1rem">
        <?= number_format((float)$product['price']) ?> <?= Security::e((string)$product['currency']) ?>
        <?php if (!empty($product['compare_price']) && (float)$product['compare_price'] > (float)$product['price']): ?>
          <del style="font-size:1rem;color:#64748b;margin-inline-start:.5rem"><?= number_format((float)$product['compare_price']) ?></del>
        <?php endif; ?>
      </div>
      <small dir="ltr" class="muted">SKU: <?= Security::e((string)$product['sku']) ?></small>
    </div>

    <form class="public-card" method="post">
      <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
      <h2>سفارش و خرید مستقیم</h2>
      <label>تعداد<input type="number" name="qty" value="1" min="1" max="50"></label>
      <label>نام و نام خانوادگی خریدار<input name="name" required placeholder="نام کامل"></label>
      <label>ایمیل جهت دریافت فاکتور<input type="email" name="email" dir="ltr" required placeholder="you@example.com"></label>
      <label>شماره تماس<input name="phone" dir="ltr" placeholder="0912..."></label>
      <?php if (empty($product['is_digital'])): ?>
        <label>نشانی دقیق تحویل<textarea name="address" rows="2"></textarea></label>
      <?php endif; ?>
      <label>کد تخفیف (اختیاری)<input name="coupon_code" dir="ltr" placeholder="OFF20"></label>
      <button type="submit" style="width:100%;margin-top:1rem" <?= !$inStock ? 'disabled' : '' ?>><?= $inStock ? 'ثبت سفارش و پرداخت' : 'اتمام موجودی' ?></button>
    </form>
  </div>

  <?php if (!empty($reviewsHtml)): ?>
    <section class="public-card" style="margin-top:1.75rem"><?= $reviewsHtml ?></section>
  <?php endif; ?>
</section>
