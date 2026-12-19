<?php
declare(strict_types=1);
use VazinCMS\{Security, UiLocale};
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">عیب‌یابی، کارایی و امنیت هسته</span>
    <h1>سلامت سایت، مدیریت کش و زمان‌بند خودکار</h1>
    <p>بررسی زنده وضعیت امنیتی، پایگاه‌داده، کش تمام‌صفحه و اجرای زمان‌بند انتشار نوشته‌ها.</p>
  </div>
  <span class="metric success">امتیاز سلامت: <b><?= (int)$score ?>%</b></span>
</section>

<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section class="cms-health-stats">
  <article class="card"><strong><?= (int)$counts['pages'] ?></strong><div class="muted">صفحه‌ها و نوشته‌ها</div></article>
  <article class="card"><strong><?= (int)$counts['media'] ?></strong><div class="muted">رسانه‌های کتابخانه</div></article>
  <article class="card"><strong><?= (int)$counts['modules'] ?></strong><div class="muted">ماژول‌های فعال</div></article>
  <article class="card"><strong><?= (int)$counts['users'] ?></strong><div class="muted">کاربران ثبت‌شده</div></article>
</section>

<div class="card cms-health-panel" style="display:flex;gap:.75rem;flex-wrap:wrap;margin-bottom:1.25rem">
  <form method="post">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="flush_cache">
    <button type="submit">⚡ پاک‌سازی کامل کش صفحات و داده‌ها</button>
  </form>
  <form method="post">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="run_cron">
    <button type="submit" class="button secondary">⏱ اجرای فوری زمان‌بند انتشار (Cron)</button>
  </form>
  <a class="button ghost" href="/sitemap.xml" target="_blank">مشاهده Sitemap.xml ↗</a>
  <a class="button ghost" href="/feed" target="_blank">مشاهده فید RSS 2.0 ↗</a>
  <a class="button ghost" href="/feed.json" target="_blank">مشاهده JSON Feed ↗</a>
</div>

<div class="card cms-health-panel">
  <h2>گزارش ممیزی سلامت و امنیت سامانه</h2>
  <table class="table cms-health-table">
    <thead>
      <tr>
        <th>شاخص بررسی</th>
        <th>وضعیت</th>
        <th>جزئیات فنی</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($checks as $c): ?>
        <tr>
          <td><strong><?= Security::e(UiLocale::t($c['label'])) ?></strong></td>
          <td><span class="status <?= $c['status'] === 'good' ? 'published' : 'draft' ?>"><?= $c['status'] === 'good' ? 'تاییدشده' : ($c['status'] === 'critical' ? 'مشکل جدی' : 'هشدار') ?></span></td>
          <td><bdi dir="<?= preg_match('/[A-Za-z0-9]/', $c['detail']) ? 'ltr' : 'auto' ?>"><?= Security::e(UiLocale::t($c['detail'])) ?></bdi></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
