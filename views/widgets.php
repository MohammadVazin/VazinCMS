<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">چیدمان پویا و ابزارک‌ها</span>
    <h1>ابزارک‌ها، سایدبارها و ستون‌های فوتر</h1>
    <p>بخش‌های کناری وبلاگ، فروشگاه، ستون‌های فوتر و نوار اعلان بالای سایت را با ابزارک‌های پویا مدیریت کنید.</p>
  </div>
  <span class="metric"><b><?= count($widgets) ?></b> ابزارک فعال</span>
</section>

<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section class="grid two">
  <form class="card" method="post">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="save">
    <h2>افزودن ابزارک جدید</h2>
    <div class="form-grid">
      <label>ناحیه نمایش
        <select name="area_key">
          <?php foreach ($areas as $k => $lbl): ?>
            <option value="<?= Security::e($k) ?>"><?= Security::e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>نوع ابزارک
        <select name="widget_type">
          <?php foreach ($types as $k => $lbl): ?>
            <option value="<?= Security::e($k) ?>"><?= Security::e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>عنوان ابزارک
        <input name="title" maxlength="180" placeholder="مثلاً: آخرین مطالب وبلاگ">
      </label>
      <label>زبان نمایش
        <select name="locale">
          <option value="all">همه زبان‌ها</option>
          <?php foreach (['fa'=>'فارسی','en'=>'English','ar'=>'العربية','ru'=>'Русский'] as $c => $n): ?>
            <option value="<?= $c ?>"><?= $n ?> (<?= $c ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>تعداد آیتم (برای فهرست‌ها)
        <input type="number" name="limit" value="5" min="1" max="20">
      </label>
      <label>ترتیب قرارگیری
        <input type="number" name="position" value="10" min="0" max="999">
      </label>
      <label class="wide">متن یا توضیح (ویژه ابزارک متنی / نوار اعلان)
        <textarea name="text" rows="3" placeholder="متن دلخواه یا توضیح کوتاه…"></textarea>
      </label>
      <label>برچسب دکمه (اختیاری)
        <input name="cta_label" maxlength="100" placeholder="مشاهده بیشتر">
      </label>
      <label>پیوند دکمه (اختیاری)
        <input name="cta_url" dir="ltr" maxlength="500" placeholder="/shop">
      </label>
    </div>
    <button type="submit" style="margin-top:.75rem">افزودن ابزارک</button>
  </form>

  <div class="card">
    <h2>ابزارک‌های چیده‌شده به تفکیک ناحیه</h2>
    <?php if (!$widgets): ?>
      <div class="empty-state">
        <b>هنوز ابزارکی اضافه نشده است</b>
        <p>جعبه جست‌وجو، آخرین نوشته‌ها، دسته‌بندی‌ها یا خبرنامه را به سایدبار و فوتر سایت اضافه کنید.</p>
      </div>
    <?php else: ?>
      <?php foreach ($areas as $areaKey => $areaLabel):
        $areaItems = array_values(array_filter($widgets, static fn(array $w): bool => ($w['area_key'] ?? '') === $areaKey));
        if (!$areaItems) continue;
      ?>
        <div style="margin-bottom:1.25rem;padding-bottom:.75rem;border-bottom:1px solid var(--border,#dce3ee)">
          <h3 style="margin:0 0 .5rem"><?= Security::e($areaLabel) ?></h3>
          <?php foreach ($areaItems as $w): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.5rem .75rem;background:var(--bg,#f5f7fb);border-radius:10px;margin-bottom:.4rem">
              <div>
                <strong><?= Security::e(($w['title'] ?: ($types[$w['widget_type']] ?? $w['widget_type']))) ?></strong>
                <small class="muted"> · <?= Security::e($types[$w['widget_type']] ?? $w['widget_type']) ?> · زبان: <?= Security::e((string)$w['locale']) ?> · ترتیب: <?= (int)$w['position'] ?></small>
              </div>
              <form method="post" style="display:inline">
                <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
                <button type="submit" class="button danger">حذف</button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>
