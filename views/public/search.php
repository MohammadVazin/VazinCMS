<?php
declare(strict_types=1);
use VazinCMS\Security;

$term = (string)($query ?? '');
?>
<section class="public-main vz-results" aria-labelledby="search-title">
  <header class="public-card">
    <h1 id="search-title"><?= Security::e($publicLabels['find']) ?></h1>
    <form method="get" action="/<?= Security::e($locale) ?>/search" role="search" class="vz-search-form">
      <input type="search" name="q" dir="auto" aria-label="<?= Security::e($publicLabels['keyword']) ?>"
             value="<?= Security::e($term) ?>" placeholder="<?= Security::e($publicLabels['keyword']) ?>" required>
      <button type="submit"><?= Security::e($publicLabels['search']) ?></button>
    </form>
  </header>
  <?php if ($term !== ''): ?>
    <p class="vz-result-count"><?= Security::e($publicLabels['results']) ?> «<bdi><?= Security::e($term) ?></bdi>» <strong><?= count($results ?? []) ?></strong></p>
    <?php if (empty($results)): ?>
      <p class="vz-empty"><?= Security::e($publicLabels['none']) ?></p>
    <?php else: ?>
      <div class="feature-grid">
        <?php foreach ($results as $res): ?>
          <article class="public-card">
            <span class="vz-badge"><?= Security::e((string)($res['kind_label'] ?? '')) ?></span>
            <h2><a href="<?= Security::e((string)$res['url']) ?>"><?= Security::e((string)$res['title']) ?></a></h2>
            <?php if (!empty($res['excerpt'])): ?><p><?= Security::e((string)$res['excerpt']) ?></p><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>
