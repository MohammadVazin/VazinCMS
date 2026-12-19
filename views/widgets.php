<?php
declare(strict_types=1);
use VazinCMS\{Security, UiLocale};
$fa = UiLocale::locale() === 'fa';
$label = static fn(string $faText, string $enText): string => $fa ? $faText : $enText;
$areaNames = [
    'announcement_bar' => 'Announcement bar', 'page_sidebar' => 'After page content',
    'blog_sidebar' => 'After blog content', 'shop_sidebar' => 'After store content',
    'footer_col_1' => 'Footer 1', 'footer_col_2' => 'Footer 2', 'footer_col_3' => 'Footer 3',
];
$typeNames = [
    'text_box' => 'Text and link', 'search' => 'Search', 'recent_posts' => 'Recent posts',
    'categories' => 'Categories', 'tag_cloud' => 'Tag cloud',
];
if ($fa) {
    $areaNames = array_replace($areaNames, $areas, [
        'page_sidebar' => 'پس از محتوای صفحه', 'blog_sidebar' => 'پس از نوشته‌های وبلاگ', 'shop_sidebar' => 'پس از محتوای فروشگاه',
    ]);
    $typeNames = array_replace($typeNames, $types);
}
?>
<section class="panel cms-owner-tool stack">
  <h1><?= $label('ابزارک‌ها', 'Widgets') ?></h1>
  <p><?= $label('اعلان، جست‌وجو و فهرست‌ها را به سایت اضافه کنید. تغییرات بلافاصله نمایش داده می‌شوند.', 'Add announcements, search and lists to the site. Changes appear immediately.') ?></p>
  <?php if ($saved): ?><p role="status" class="alert success"><?= $label('تغییرات ذخیره شد.', 'Changes saved.') ?></p><?php endif ?>
  <?php if ($error): ?><p role="alert" class="alert error"><?= $label('تغییر ذخیره نشد. محتوا و نشانی پیوند را بررسی کنید.', 'Could not save. Check the content and link.') ?></p><?php endif ?>
  <form method="post" class="stack" id="widget-form">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="save">
    <div class="form-grid">
      <label><?= $label('محل نمایش', 'Placement') ?><select name="area_key">
        <?php foreach ($areaNames as $widgetKey => $text): ?>
          <option value="<?= Security::e($widgetKey) ?>"><?= Security::e($text) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= $label('نوع ابزارک', 'Type') ?><select name="widget_type">
        <?php foreach ($typeNames as $widgetKey => $text): ?>
          <option value="<?= Security::e($widgetKey) ?>"><?= Security::e($text) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label><?= $label('عنوان', 'Title') ?><input name="title" maxlength="180"></label>
      <label><?= $label('زبان نمایش', 'Language') ?><select name="locale">
        <option value="all"><?= $label('همهٔ زبان‌ها', 'All languages') ?></option>
        <option value="fa">فارسی</option><option value="en" dir="ltr">English</option>
        <option value="ar">العربية</option><option value="ru" dir="ltr">Русский</option>
      </select></label>
      <label><?= $label('تعداد نوشته‌ها', 'Number of posts') ?><input type="number" dir="ltr" name="limit" value="5" min="1" max="20"></label>
      <label><?= $label('ترتیب نمایش', 'Display order') ?><input type="number" dir="ltr" name="position" value="10" min="0" max="999"></label>
      <label class="wide"><?= $label('متن ابزارک متنی', 'Text widget content') ?><textarea name="text" rows="3" maxlength="2000"></textarea></label>
      <label><?= $label('عنوان دکمهٔ متن', 'Text widget button label') ?><input name="cta_label" maxlength="100"></label>
      <label><?= $label('پیوند دکمه', 'Button link') ?><input name="cta_url" dir="ltr" maxlength="500" placeholder="/shop"></label>
    </div>
    <button type="submit"><?= $label('افزودن ابزارک', 'Add widget') ?></button>
  </form>
  <h2><?= $label('ابزارک‌های سایت', 'Site widgets') ?></h2>
  <?php if (!$widgets): ?><p><?= $label('هنوز ابزارکی ندارید.', 'No widgets yet.') ?></p><?php endif; ?>
  <?php foreach ($widgets as $widget): ?>
    <article class="card">
      <strong><?= Security::e($widget['title'] ?: ($typeNames[$widget['widget_type']] ?? $widget['widget_type'])) ?></strong>
      <p><?= Security::e($areaNames[$widget['area_key']] ?? $widget['area_key']) ?> · <bdi dir="ltr"><?= Security::e($widget['locale']) ?></bdi> · <?= (int) $widget['position'] ?></p>
      <form method="post">
        <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= (int) $widget['id'] ?>">
        <button type="submit" class="button danger"><?= $label('حذف ابزارک', 'Remove widget') ?></button>
      </form>
    </article>
  <?php endforeach; ?>
</section>
