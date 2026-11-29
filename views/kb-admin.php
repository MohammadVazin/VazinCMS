<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">ماژول پایگاه دانش (vazin-kb)</span>
    <h1>مدیریت پایگاه دانش و مرکز راهنما</h1>
    <p>مقالات آموزشی، راهنمای گام‌به‌گام مشتریان و سوالات پرتکرار را با رای‌گیری رضایت کاربران منتشر کنید.</p>
  </div>
  <a class="button secondary" href="/kb" target="_blank">مشاهده مرکز راهنما (/kb) ↗</a>
</section>
<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section class="grid two">
  <form class="card" method="post">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <h2>افزودن مقاله راهنما</h2>
    <label>عنوان مقاله<input name="title" required placeholder="نحوه پیگیری سفارش و دریافت فاکتور"></label>
    <div class="form-grid">
      <label>دسته راهنما<input name="category_name" value="شروع کار"></label>
      <label>نامک انگلیسی (Slug)<input name="slug" dir="ltr" placeholder="track-order"></label>
    </div>
    <label>متن کامل راهنما<textarea name="body" rows="6" required></textarea></label>
    <button type="submit" style="margin-top:.75rem">انتشار در پایگاه دانش</button>
  </form>

  <div class="card">
    <h2>مقالات پایگاه دانش (<?= count($articles) ?>)</h2>
    <?php foreach ($articles as $a): ?>
      <div style="padding:.6rem 0;border-bottom:1px solid var(--border,#dce3ee);display:flex;justify-content:space-between;align-items:center">
        <div>
          <span class="badge"><?= Security::e((string)$a['category_name']) ?></span>
          <strong><?= Security::e((string)$a['title']) ?></strong>
        </div>
        <small>👍 <?= (int)$a['helpful_yes'] ?> · 👎 <?= (int)$a['helpful_no'] ?></small>
      </div>
    <?php endforeach; ?>
    <?php if (!$articles): ?><p class="muted">هنوز مقاله‌ای ثبت نشده است.</p><?php endif; ?>
  </div>
</section>
