<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">ماژول اسلایدرساز فوق‌سبک (vazin-sliders)</span>
    <h1>اسلایدرها و کاروسل‌های بنر</h1>
    <p>اسلایدهای تعاملی را بسازید و با بلوک <code dir="ltr">vazin-sliders/carousel</code> یا شورت‌کد <code dir="ltr">[slider]</code> در هر صفحه نمایش دهید.</p>
  </div>
  <span class="metric"><b><?= count($slides) ?></b> اسلاید فعال</span>
</section>
<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section class="grid two cms-promotion-tools">
  <form class="card" method="post">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <h2>افزودن اسلاید جدید</h2>
    <div class="form-grid">
      <label>شناسه اسلایدر<input name="slider_key" dir="ltr" value="home-hero" required></label>
      <label>برچسب بالای تیتر<input name="badge" placeholder="پیشنهاد ویژه"></label>
      <label class="wide">عنوان اسلاید<input name="title" required placeholder="نسل جدید مدیریت محتوای سازمانی"></label>
      <label class="wide">توضیح کوتاه<textarea name="subtitle" rows="2"></textarea></label>
      <label>متن دکمه<input name="cta_label" value="مشاهده"></label>
      <label>پیوند دکمه<input name="cta_url" dir="ltr" value="/shop"></label>
    </div>
    <button type="submit" style="margin-top:.75rem">افزودن اسلاید</button>
  </form>

  <div class="card">
    <h2>اسلایدهای ثبت‌شده</h2>
    <?php foreach ($slides as $s): ?>
      <div style="padding:.6rem 0;border-bottom:1px solid var(--border,#dce3ee)">
        <code dir="ltr"><?= Security::e((string)$s['slider_key']) ?></code> — <strong><?= Security::e((string)$s['title']) ?></strong>
      </div>
    <?php endforeach; ?>
    <?php if (!$slides): ?><p class="muted">هنوز اسلایدی اضافه نشده است.</p><?php endif; ?>
  </div>
</section>
