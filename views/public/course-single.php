<?php
declare(strict_types=1);
use VazinCMS\{Security, SiteLocale};
?>
<section class="public-main vz-shop">
  <nav class="vz-breadcrumb"><a href="/courses<?= Security::e($localeQuery) ?>"><?= Security::e($catalog['academy']) ?></a> / <bdi><?= Security::e((string)$course['title']) ?></bdi></nav>
  <?php if (!empty($enrollSuccess)): ?><p class="public-card vz-receipt" role="status"><?= Security::e((string)$enrollSuccess) ?></p><?php endif; ?>
  <?php if (!empty($enrollError)): ?><p class="vz-error" role="alert"><?= Security::e((string)$enrollError) ?></p><?php endif; ?>
  <div class="vz-split">
    <article class="public-card">
      <span class="vz-badge"><?= (int)$course['duration_hours'] ?> <?= Security::e($catalog['hours']) ?></span>
      <h1><?= Security::e((string)$course['title']) ?></h1>
      <p><?= Security::e($catalog['instructor']) ?> <bdi><?= Security::e((string)$course['instructor']) ?></bdi></p>
      <p><?= nl2br(Security::e((string)$course['summary'])) ?></p>
      <h2><?= Security::e($catalog['outline']) ?></h2>
      <?php if (!$lessons): ?>
        <p class="muted"><?= Security::e($catalog['noLessons']) ?></p>
      <?php else: ?>
        <?php foreach ($lessons as $idx => $lesson): ?>
          <details class="vz-lesson">
            <summary>
              <bdi><?= $idx + 1 ?>. <?= Security::e((string)$lesson['title']) ?></bdi>
              <small class="muted"><?= (int)$lesson['duration_minutes'] ?> <?= Security::e($catalog['minutes']) ?>
                <?php if (!empty($lesson['is_free_preview'])): ?> · <?= Security::e($catalog['preview']) ?><?php endif; ?>
              </small>
            </summary>
            <?php if (!empty($lesson['is_free_preview'])): ?>
              <p><?= nl2br(Security::e((string)$lesson['content'])) ?></p>
            <?php else: ?>
              <p class="muted"><?= Security::e($catalog['members']) ?></p>
            <?php endif; ?>
          </details>
        <?php endforeach; ?>
      <?php endif; ?>
    </article>
    <form class="public-card" method="post">
      <h2><?= Security::e($catalog['enroll']) ?></h2>
      <div class="vz-price">
        <?php if ((float)$course['price'] > 0): ?>
          <bdi dir="ltr"><?= SiteLocale::amount((float)$course['price']) ?> <?= Security::e((string)$course['currency']) ?></bdi>
        <?php else: ?><?= Security::e($catalog['free']) ?><?php endif; ?>
      </div>
      <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
      <label><?= Security::e($catalog['name']) ?><input name="student_name" dir="auto" autocomplete="name" required></label>
      <label><?= Security::e($catalog['email']) ?><input type="email" name="student_email" dir="ltr" autocomplete="email" required></label>
      <button type="submit"><?= Security::e($catalog['enroll']) ?></button>
    </form>
  </div>
  <?php if (!empty($reviewsHtml)): ?><section class="public-card vz-discussion"><?= $reviewsHtml ?></section><?php endif; ?>
</section>
