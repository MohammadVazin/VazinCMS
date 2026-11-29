<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="public-main" style="max-width:1100px;margin:2rem auto;padding:0 1rem">
  <div class="public-card" style="margin-bottom:1.5rem">
    <h1>جست‌وجوی سراسری در <?= Security::e($siteName) ?></h1>
    <form method="get" action="/<?= Security::e($locale) ?>/search" style="display:flex;gap:.5rem;margin-top:1rem">
      <input type="search" name="q" value="<?= Security::e((string)($query ?? '')) ?>" placeholder="عبارت مورد نظر در نوشته‌ها، محصولات یا دوره‌ها…" style="flex:1" required>
      <button type="submit">جست‌وجو</button>
    </form>
  </div>

  <?php if (($query ?? '') !== ''): ?>
    <p style="margin-bottom:1rem">نتایج یافت‌شده برای «<strong><?= Security::e((string)$query) ?></strong>»: <b><?= count($results ?? []) ?></b> مورد</p>
    <?php if (empty($results)): ?>
      <div class="public-card"><p>موردی مطابق عبارت جست‌وجوی شما یافت نشد. لطفاً کلیدواژه دیگری را امتحان کنید.</p></div>
    <?php else: ?>
      <div class="feature-grid">
        <?php foreach ($results as $res): ?>
          <article class="public-card">
            <span class="vz-badge"><?= Security::e((string)($res['kind_label'] ?? 'محتوا')) ?></span>
            <h2><a href="<?= Security::e((string)$res['url']) ?>"><?= Security::e((string)$res['title']) ?></a></h2>
            <?php if (!empty($res['excerpt'])): ?><p><?= Security::e((string)$res['excerpt']) ?></p><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>
