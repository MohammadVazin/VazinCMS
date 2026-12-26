<?php
declare(strict_types=1);
use VazinCMS\{Security, SiteLocale};
?>
<section class="public-main vz-shop">
  <header>
    <span class="vz-badge"><?= Security::e($catalog['academy']) ?></span>
    <h1><?= Security::e($catalog['courses']) ?></h1>
  </header>
  <?php if (!empty($enrollSuccess)): ?><p class="public-card vz-receipt" role="status"><?= Security::e((string)$enrollSuccess) ?></p><?php endif; ?>
  <?php if (!empty($enrollError)): ?><p class="vz-error" role="alert"><?= Security::e((string)$enrollError) ?></p><?php endif; ?>
  <?php if (empty($courses)): ?>
    <p class="vz-empty"><?= Security::e($catalog['noCourses']) ?></p>
  <?php else: ?>
    <div class="feature-grid vz-catalog">
      <?php foreach ($courses as $course):
          $url = '/courses/' . rawurlencode((string)$course['slug']) . $localeQuery;
      ?>
        <article class="public-card vz-course-card">
          <span class="vz-badge"><?= (int)$course['duration_hours'] ?> <?= Security::e($catalog['hours']) ?></span>
          <h2><a href="<?= Security::e($url) ?>"><?= Security::e((string)$course['title']) ?></a></h2>
          <p><?= Security::e((string)$course['summary']) ?></p>
          <p class="muted"><?= Security::e($catalog['instructor']) ?> <bdi><?= Security::e((string)$course['instructor']) ?></bdi> · <bdi><?= Security::e((string)$course['level']) ?></bdi></p>
          <div class="vz-price">
            <?php if ((float)$course['price'] > 0): ?>
              <bdi dir="ltr"><?= SiteLocale::amount((float)$course['price']) ?> <?= Security::e((string)$course['currency']) ?></bdi>
            <?php else: ?><?= Security::e($catalog['free']) ?><?php endif; ?>
          </div>
          <a class="vz-detail" href="<?= Security::e($url) ?>"><?= Security::e($catalog['outline']) ?></a>
          <details class="vz-quick">
            <summary><?= Security::e($catalog['enroll']) ?></summary>
            <form method="post" action="/courses<?= Security::e($localeQuery) ?>">
              <input type="hidden" name="course_id" value="<?= (int)$course['id'] ?>">
              <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
              <label><?= Security::e($catalog['name']) ?><input name="student_name" dir="auto" autocomplete="name" required></label>
              <label><?= Security::e($catalog['email']) ?><input type="email" name="student_email" dir="ltr" autocomplete="email" required></label>
              <button type="submit"><?= Security::e($catalog['enroll']) ?></button>
            </form>
          </details>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
