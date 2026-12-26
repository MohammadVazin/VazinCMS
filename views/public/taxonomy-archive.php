<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="public-main vz-results">
  <header class="public-card">
    <span class="vz-badge"><?= Security::e($publicLabels[$taxonomy === 'tag' ? 'tag' : 'category']) ?></span>
    <h1><?= Security::e((string)$term['name']) ?></h1>
    <?php if (!empty($term['description'])): ?><p><?= Security::e((string)$term['description']) ?></p><?php endif; ?>
    <small class="muted"><?= Security::e($publicLabels['archive']) ?> · <?= count($items) ?></small>
  </header>
  <?php if (!$items): ?>
    <p class="vz-empty"><?= Security::e($publicLabels['empty']) ?></p>
  <?php else: ?>
    <div class="feature-grid">
      <?php foreach ($items as $item): ?>
        <article class="public-card">
          <h2><a href="/<?= Security::e($locale) ?>/page/<?= Security::e((string)$item['slug']) ?>"><?= Security::e((string)$item['title']) ?></a></h2>
          <?php if (!empty($item['meta_description'])): ?>
            <p><?= Security::e((string)$item['meta_description']) ?></p>
          <?php endif; ?>
          <a class="vz-more" href="/<?= Security::e($locale) ?>/page/<?= Security::e((string)$item['slug']) ?>"><?= Security::e($publicLabels['read']) ?></a>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
