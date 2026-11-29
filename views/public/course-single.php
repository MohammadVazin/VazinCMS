<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="public-main" style="max-width:1100px;margin:2rem auto;padding:0 1rem">
  <nav style="margin-bottom:1rem;font-size:.9rem"><a href="/courses">آموزشگاه</a> / <strong><?= Security::e((string)$course['title']) ?></strong></nav>
  <?php if ($enrollSuccess): ?><div class="public-card" style="border-inline-start:4px solid #059669;margin-bottom:1.5rem"><p>✅ <?= Security::e($enrollSuccess) ?></p></div><?php endif; ?>
  <?php if ($enrollError): ?><div class="public-card" style="border-inline-start:4px solid #dc2626;margin-bottom:1.5rem"><p><?= Security::e($enrollError) ?></p></div><?php endif; ?>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(310px,1fr));gap:1.5rem;align-items:start">
    <div class="public-card">
      <span class="vz-badge">مدرس: <?= Security::e((string)$course['instructor']) ?> · <?= (int)$course['duration_hours'] ?> ساعت</span>
      <h1 style="margin:.5rem 0"><?= Security::e((string)$course['title']) ?></h1>
      <p style="line-height:1.9"><?= nl2br(Security::e((string)$course['summary'])) ?></p>
      <h2 style="font-size:1.15rem;margin-top:1.5rem">سرفصل دروس (<?= count($lessons) ?> جلسه)</h2>
      <?php if (!$lessons): ?>
        <p class="muted">سرفصل‌های تفصیلی به‌زودی درج می‌شوند.</p>
      <?php else: ?>
        <?php foreach ($lessons as $idx => $ls): ?>
          <details class="cms-faq-item">
            <summary>جلسه <?= $idx + 1 ?>: <?= Security::e((string)$ls['title']) ?> <small class="muted">(<?= (int)$ls['duration_minutes'] ?> دقیقه<?= !empty($ls['is_free_preview']) ? ' · پیش‌نمایش رایگان' : '' ?>)</small></summary>
            <?php if (!empty($ls['is_free_preview'])): ?>
              <p><?= nl2br(Security::e((string)$ls['content'])) ?></p>
            <?php else: ?>
              <p class="muted">🔒 مشاهده محتوای کامل این جلسه ویژه دانشجویان ثبت‌نام‌شده است.</p>
            <?php endif; ?>
          </details>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <form class="public-card" method="post">
      <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
      <h2>ثبت‌نام در دوره</h2>
      <div style="font-size:1.5rem;font-weight:800;color:var(--vz-primary,#2457c5);margin-bottom:1rem">
        <?= (float)$course['price'] > 0 ? number_format((float)$course['price']) . ' ' . Security::e((string)$course['currency']) : 'رایگان' ?>
      </div>
      <label>نام و نام خانوادگی دانشجو<input name="student_name" required></label>
      <label>نشانی ایمیل<input type="email" name="student_email" dir="ltr" required></label>
      <button type="submit" style="width:100%;margin-top:1rem">ثبت‌نام قطعی در دوره</button>
    </form>
  </div>

  <?php if (!empty($reviewsHtml)): ?>
    <section class="public-card" style="margin-top:1.75rem"><?= $reviewsHtml ?></section>
  <?php endif; ?>
</section>
