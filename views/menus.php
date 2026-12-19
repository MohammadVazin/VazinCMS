<?php
declare(strict_types=1);
use VazinCMS\{MenuService, Security};

$locations = MenuService::locations();
$languages = ['fa'=>'فارسی','ar'=>'العربية','en'=>'English','ru'=>'Русский','tr'=>'Türkçe','hy'=>'Հայերեն','kk'=>'Қазақша','tg'=>'Тоҷикӣ','zh'=>'中文'];
$editId = (int)($_GET['edit'] ?? 0);
$editItem = null;
$byId = [];
foreach ($items as $it) {
    $byId[(int)$it['id']] = $it;
    if ((int)$it['id'] === $editId) {
        $editItem = $it;
    }
}
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">ناوبری چندسطحی و چندجایگاهی</span>
    <h1>مدیریت فهرست‌ها و منوهای سایت</h1>
    <p>منوهای آبشاری (چندسطحی) برای هدر، فوتر، موبایل و نوار بالا بسازید یا با یک کلیک از صفحه‌ها و دسته‌بندی‌ها اضافه کنید.</p>
  </div>
  <span class="metric"><b><?= count($items) ?></b> آیتم منو</span>
</section>

<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section class="grid two cms-owner-menus">
  <div>
    <form class="card" method="post" action="/admin/menus">
      <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)($editItem['id'] ?? 0) ?>">
      <h2><?= $editItem ? 'ویرایش آیتم منو' : 'افزودن پیوند به منو' ?></h2>
      <div class="form-grid">
        <label>عنوان نمایشی
          <input name="label" required maxlength="120" value="<?= Security::e((string)($editItem['label'] ?? '')) ?>" placeholder="درباره ما">
        </label>
        <label>نشانی (URL)
          <input name="url" dir="ltr" required value="<?= Security::e((string)($editItem['url'] ?? '')) ?>" placeholder="/fa/page/about">
        </label>
        <label>جایگاه نمایش
          <select name="location">
            <?php foreach ($locations as $locKey => $locLabel): ?>
              <option value="<?= Security::e($locKey) ?>" <?= ($editItem['location'] ?? 'header') === $locKey ? 'selected' : '' ?>><?= Security::e($locLabel) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>زبان
          <select name="locale">
            <?php foreach ($languages as $code => $lbl): ?>
              <option value="<?= $code ?>" <?= ($editItem['locale'] ?? 'fa') === $code ? 'selected' : '' ?>><?= Security::e($lbl) ?> (<?= $code ?>)</option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>آیتم مادر (زیرمنوی آبشاری)
          <select name="parent_id">
            <option value="0">— آیتم اصلی (سطح اول) —</option>
            <?php foreach ($items as $parentCandidate):
              if ((int)$parentCandidate['id'] === (int)($editItem['id'] ?? 0)) continue;
            ?>
              <option value="<?= (int)$parentCandidate['id'] ?>" <?= (int)($editItem['parent_id'] ?? 0) === (int)$parentCandidate['id'] ? 'selected' : '' ?>>
                [<?= Security::e((string)($parentCandidate['locale'] ?? 'fa')) ?>] <?= Security::e((string)$parentCandidate['label']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>ترتیب نمایش
          <input type="number" name="position" value="<?= (int)($editItem['position'] ?? 10) ?>" min="0" max="9999">
        </label>
      </div>
      <label class="switch-row" style="margin-top:.65rem">
        <input type="checkbox" name="target_blank" value="1" <?= !empty($editItem['target_blank']) ? 'checked' : '' ?>>
        <span class="switch"></span>
        <span><b>باز شدن در تب جدید مرورگر (<code>target="_blank"</code>)</b></span>
      </label>
      <label class="switch-row" style="margin-top:.4rem">
        <input type="checkbox" name="is_enabled" value="1" <?= !$editItem || !empty($editItem['is_enabled']) ? 'checked' : '' ?>>
        <span class="switch"></span>
        <span><b>فعال و قابل مشاهده در سایت</b></span>
      </label>
      <div style="display:flex;gap:.5rem;margin-top:.85rem">
        <button type="submit"><?= $editItem ? 'ذخیره تغییرات' : 'افزودن به منو' ?></button>
        <?php if ($editItem): ?><a class="button secondary" href="/admin/menus">انصراف</a><?php endif; ?>
      </div>
    </form>

    <?php if (!empty($quickPages) || !empty($quickCategories)): ?>
    <div class="card" style="margin-top:1rem">
      <h3>افزودن سریع با یک کلیک (مانند وردپرس)</h3>
      <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.5rem">
        <?php foreach (($quickPages ?? []) as $qp): ?>
          <form method="post" style="display:inline">
            <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
            <input type="hidden" name="label" value="<?= Security::e((string)$qp['title']) ?>">
            <input type="hidden" name="locale" value="<?= Security::e((string)$qp['locale']) ?>">
            <input type="hidden" name="location" value="header">
            <input type="hidden" name="url" value="<?= !empty($qp['is_home']) ? '/' . Security::e((string)$qp['locale']) : '/' . Security::e((string)$qp['locale']) . '/page/' . Security::e((string)$qp['slug']) ?>">
            <input type="hidden" name="is_enabled" value="1">
            <button type="submit" class="button secondary">+ <?= Security::e((string)$qp['title']) ?> (<?= Security::e((string)$qp['locale']) ?>)</button>
          </form>
        <?php endforeach; ?>
        <?php foreach (($quickCategories ?? []) as $qc): ?>
          <form method="post" style="display:inline">
            <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
            <input type="hidden" name="label" value="<?= Security::e((string)$qc['name']) ?>">
            <input type="hidden" name="locale" value="<?= Security::e((string)$qc['locale']) ?>">
            <input type="hidden" name="location" value="header">
            <input type="hidden" name="url" value="/<?= Security::e((string)$qc['locale']) ?>/category/<?= Security::e((string)$qc['slug']) ?>">
            <input type="hidden" name="is_enabled" value="1">
            <button type="submit" class="button ghost">+ دسته: <?= Security::e((string)$qc['name']) ?></button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>ساختار فعلی منوها</h2>
    <?php if (!$items): ?>
      <div class="empty-state">
        <b>هنوز پیوندی در منوها ثبت نشده است</b>
        <p>از فرم کناری یا دکمه‌های افزودن سریع استفاده کنید.</p>
      </div>
    <?php else: ?>
      <div style="overflow-x:auto">
        <table class="table">
          <thead>
            <tr>
              <th>عنوان</th>
              <th>جایگاه / زبان</th>
              <th>نشانی</th>
              <th>ترتیب</th>
              <th>عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item):
              $pid = (int)($item['parent_id'] ?? 0);
              $locKey = (string)($item['location'] ?? 'header') ?: 'header';
            ?>
              <tr>
                <td>
                  <?php if ($pid > 0 && isset($byId[$pid])): ?>
                    <small class="muted"><?= Security::e((string)$byId[$pid]['label']) ?> ↳ </small>
                  <?php endif; ?>
                  <strong><?= Security::e((string)$item['label']) ?></strong>
                  <?php if (empty($item['is_enabled'])): ?><span class="badge">غیرفعال</span><?php endif; ?>
                </td>
                <td><small><?= Security::e($locations[$locKey] ?? $locKey) ?></small> · <code><?= Security::e((string)$item['locale']) ?></code></td>
                <td dir="ltr"><code><?= Security::e((string)$item['url']) ?></code></td>
                <td><?= (int)($item['position'] ?? 0) ?></td>
                <td style="display:flex;gap:.35rem">
                  <a class="button secondary" href="/admin/menus?edit=<?= (int)$item['id'] ?>">ویرایش</a>
                  <form method="post" style="display:inline" data-confirm="این آیتم منو حذف شود؟">
                    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                    <button type="submit" class="button danger">حذف</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>
