<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="public-main" style="max-width:1100px;margin:2rem auto;padding:0 1rem">
  <div class="public-card" style="margin-bottom:1.5rem;text-align:center">
    <span class="vz-badge">مرکز راهنما و پشتیبانی</span>
    <h1>چطور می‌توانیم به شما کمک کنیم؟</h1>
    <form method="get" action="/kb" style="display:flex;gap:.5rem;max-width:560px;margin:1rem auto 0">
      <input type="search" name="q" value="<?= Security::e((string)($query ?? '')) ?>" placeholder="جست‌وجوی سریع در مستندات و راهنماها…" style="flex:1">
      <button type="submit">جست‌وجو</button>
    </form>
  </div>

  <?php if (!empty($activeArticle)): ?>
    <article class="public-card" style="margin-bottom:1.5rem">
      <a href="/kb">← بازگشت به همه مقالات</a>
      <h2 style="margin:.75rem 0"><?= Security::e((string)$activeArticle['title']) ?></h2>
      <div style="line-height:1.95"><?= nl2br(Security::e((string)$activeArticle['body'])) ?></div>
      <hr class="cms-divider">
      <form method="post" action="/kb?slug=<?= rawurlencode((string)$activeArticle['slug']) ?>" style="display:flex;gap:.5rem;align-items:center">
        <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
        <input type="hidden" name="article_id" value="<?= (int)$activeArticle['id'] ?>">
        <span>آیا این راهنما برای شما مفید بود؟</span>
        <button type="submit" name="helpful" value="yes" class="button secondary">👍 بله (<?= (int)$activeArticle['helpful_yes'] ?>)</button>
        <button type="submit" name="helpful" value="no" class="button ghost">👎 خیر (<?= (int)$activeArticle['helpful_no'] ?>)</button>
      </form>
    </article>
  <?php endif; ?>

  <div class="feature-grid">
    <?php foreach ($articles as $art): ?>
      <article class="public-card">
        <span class="vz-badge"><?= Security::e((string)$art['category_name']) ?></span>
        <h3><a href="/kb?slug=<?= rawurlencode((string)$art['slug']) ?>"><?= Security::e((string)$art['title']) ?></a></h3>
        <p><?= Security::e(mb_substr((string)$art['body'], 0, 140)) ?>…</p>
      </article>
    <?php endforeach; ?>
    <?php if (!$articles): ?><div class="public-card"><p>هنوز مقاله‌ای در پایگاه دانش ثبت نشده است.</p></div><?php endif; ?>
  </div>
</section>
