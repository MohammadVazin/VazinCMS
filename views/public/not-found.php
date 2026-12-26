<?php use VazinCMS\Security; ?>
<section class="not-found">
  <bdi dir="ltr">404</bdi>
  <h1><?= Security::e($publicLabels['error']) ?></h1>
  <p><?= Security::e($publicLabels['missing']) ?></p>
  <div class="hero-actions">
    <a class="primary" href="/<?= Security::e($locale) ?>"><?= Security::e($publicLabels['home']) ?></a>
    <a class="secondary" href="/<?= Security::e($locale) ?>/search"><?= Security::e($publicLabels['search']) ?></a>
  </div>
</section>
