<?php
declare(strict_types=1);
use VazinCMS\{Security, SiteLocale};
$digital = !empty($product['is_digital']);
$inStock = $digital || (int)($product['stock'] ?? 0) > 0;
?>
<section class="public-main vz-shop">
  <nav class="vz-breadcrumb"><a href="/shop<?= Security::e($localeQuery) ?>"><?= Security::e($catalog['shop']) ?></a> / <bdi><?= Security::e((string)$product['title']) ?></bdi></nav>
  <?php if (!empty($orderReceipt)): ?>
    <section class="public-card vz-receipt" role="status">
      <h2><?= Security::e($catalog['placed']) ?></h2>
      <p><?= Security::e($catalog['reference']) ?> <strong dir="ltr"><?= Security::e((string)$orderReceipt['order_number']) ?></strong></p>
      <p><?= Security::e($catalog['total']) ?> <strong dir="ltr"><?= SiteLocale::amount((float)$orderReceipt['total']) ?> <?= Security::e((string)$orderReceipt['currency']) ?></strong></p>
      <?php if (!empty($orderReceipt['payment']['checkout_url'])): ?>
        <a class="button" href="<?= Security::e((string)$orderReceipt['payment']['checkout_url']) ?>"><?= Security::e($catalog['pay']) ?></a>
      <?php elseif (!empty($orderReceipt['payment']['instructions'])): ?>
        <p><?= Security::e((string)$orderReceipt['payment']['instructions']) ?></p>
      <?php endif; ?>
    </section>
  <?php endif; ?>
  <?php if (!empty($checkoutError)): ?>
    <p class="vz-error" role="alert"><?= Security::e((string)$checkoutError) ?></p>
  <?php endif; ?>
  <div class="vz-split">
    <article class="public-card">
      <?php if (!empty($product['image_url'])): ?>
        <img class="vz-product-image" src="<?= Security::e((string)$product['image_url']) ?>" alt="<?= Security::e((string)$product['title']) ?>">
      <?php endif; ?>
      <span class="vz-badge<?= $inStock ? '' : ' unavailable' ?>">
        <?= Security::e($catalog[$digital ? 'digital' : ($inStock ? 'inStock' : 'soldOut')]) ?>
        <?php if ($inStock && !$digital): ?><bdi><?= (int)$product['stock'] ?></bdi><?php endif; ?>
      </span>
      <h1><?= Security::e((string)$product['title']) ?></h1>
      <p><?= nl2br(Security::e((string)$product['summary'])) ?></p>
      <div class="vz-price">
        <bdi dir="ltr"><?= SiteLocale::amount((float)$product['price']) ?> <?= Security::e((string)$product['currency']) ?></bdi>
        <?php if ((float)($product['compare_price'] ?? 0) > (float)$product['price']): ?>
          <del dir="ltr"><?= SiteLocale::amount((float)$product['compare_price']) ?> <?= Security::e((string)$product['currency']) ?></del>
        <?php endif; ?>
      </div>
      <small dir="ltr" class="muted">SKU <?= Security::e((string)$product['sku']) ?></small>
    </article>
    <?php if ($inStock): ?>
    <form class="public-card" method="post">
      <h2><?= Security::e($catalog['order']) ?></h2>
      <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
      <label><?= Security::e($catalog['qty']) ?><input type="number" dir="ltr" name="qty" value="1" min="1" max="50" required></label>
      <label><?= Security::e($catalog['name']) ?><input name="name" autocomplete="name" dir="auto" required></label>
      <label><?= Security::e($catalog['email']) ?><input type="email" name="email" autocomplete="email" dir="ltr" required></label>
      <label><?= Security::e($catalog['phone']) ?><input type="tel" name="phone" autocomplete="tel" dir="ltr"></label>
      <?php if (empty($product['is_digital'])): ?>
        <label><?= Security::e($catalog['address']) ?><textarea name="address" dir="auto" autocomplete="street-address" rows="2"></textarea></label>
      <?php endif; ?>
      <label><?= Security::e($catalog['coupon']) ?><input name="coupon_code" dir="ltr"></label>
      <button type="submit"><?= Security::e($catalog['order']) ?></button>
    </form>
    <?php else: ?>
    <div class="public-card">
      <p><?= Security::e($catalog['soldOut']) ?></p>
      <a href="/shop<?= Security::e($localeQuery) ?>"><?= Security::e($catalog['products']) ?></a>
    </div>
    <?php endif; ?>
  </div>
  <?php if (!empty($reviewsHtml)): ?><section class="public-card vz-discussion"><?= $reviewsHtml ?></section><?php endif; ?>
</section>
