<?php
declare(strict_types=1);
use VazinCMS\{Security, SiteLocale};
?>
<section class="public-main vz-shop">
  <header>
    <span class="vz-badge"><?= Security::e($catalog['shop']) ?></span>
    <h1><?= Security::e($catalog['products']) ?></h1>
  </header>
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
  <?php if (empty($products)): ?>
    <p class="vz-empty"><?= Security::e($catalog['noProducts']) ?></p>
  <?php else: ?>
    <div class="feature-grid vz-catalog">
      <?php foreach ($products as $p):
          $available = !empty($p['is_digital']) || (int)$p['stock'] > 0;
          $url = '/shop/' . rawurlencode((string)$p['slug']) . $localeQuery;
      ?>
        <article class="public-card vz-product-card">
          <?php if (!empty($p['image_url'])): ?>
            <img class="vz-product-image" src="<?= Security::e((string)$p['image_url']) ?>" alt="" loading="lazy">
          <?php endif; ?>
          <span class="vz-badge<?= $available ? '' : ' unavailable' ?>"><?= Security::e($catalog[!$available ? 'soldOut' : (!empty($p['is_digital']) ? 'digital' : 'inStock')]) ?></span>
          <h2><a href="<?= Security::e($url) ?>"><?= Security::e((string)$p['title']) ?></a></h2>
          <p><?= Security::e((string)$p['summary']) ?></p>
          <div class="vz-price"><bdi dir="ltr"><?= SiteLocale::amount((float)$p['price']) ?> <?= Security::e((string)$p['currency']) ?></bdi></div>
          <a class="vz-detail" href="<?= Security::e($url) ?>"><?= Security::e($catalog['details']) ?></a>
          <?php if ($available): ?>
            <details class="vz-quick">
              <summary><?= Security::e($catalog['order']) ?></summary>
              <form method="post" action="/shop<?= Security::e($localeQuery) ?>">
                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
                <label><?= Security::e($catalog['qty']) ?><input type="number" dir="ltr" name="qty" value="1" min="1" max="20" required></label>
                <label><?= Security::e($catalog['name']) ?><input name="name" autocomplete="name" dir="auto" required></label>
                <label><?= Security::e($catalog['email']) ?><input type="email" name="email" autocomplete="email" dir="ltr" required></label>
                <label><?= Security::e($catalog['coupon']) ?><input name="coupon_code" dir="ltr"></label>
                <button type="submit"><?= Security::e($catalog['order']) ?></button>
              </form>
            </details>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
