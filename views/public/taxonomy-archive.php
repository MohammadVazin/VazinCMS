<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="public-main" style="max-width:1100px;margin:2rem auto;padding:0 1rem">
  <header class="public-card" style="margin-bottom:1.5rem;border-top:4px solid <?= Security::e((string)($term['color'] ?? '#2457c5')) ?>">
    <span class="vz-badge"><?= $taxonomy === 'tag' ? 'برچسب' : 'دسته‌بندی' ?></span>
    <h1><?= Security::e((string)$term['name']) ?></h1>
    <?php if (!empty($term['description'])): ?>
      <p><?= Security::e((string)$term['description']) ?></p>
    <?php endif; ?>
    <small class="muted"><?= count($items) ?> مطلب منتشرشده</small>
  </header>

  <?php if (!$items): ?>
    <div class="public-card"><p>هنوز مطلبی در این بخش منتشر نشده است.</p></div>
  <?php else: ?>
    <div class="feature-grid">
      <?php foreach ($items as $item): ?>
        <article class="public-card">
          <h2><a href="/<?= Security::e($locale) ?>/page/<?= Security::e((string)$item['slug']) ?>"><?= Security::e((string)$item['title']) ?></a></h2>
          <?php if (!empty($item['meta_description'])): ?>
            <p><?= Security::e((string)$item['meta_description']) ?></p>
          <?php else: ?>
            <p><?= Security::e(mb_substr(trim(strip_tags((string)($item['body'] ?? ''))), 0, 160)) ?>…</p>
          <?php endif; ?>
          <a href="/<?= Security::e($locale) ?>/page/<?= Security::e((string)$item['slug']) ?>">مطالعه کامل ←</a>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
