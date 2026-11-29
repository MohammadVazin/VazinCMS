<?php
declare(strict_types=1);
use VazinCMS\Security;
$languages = ['fa'=>'فارسی','ar'=>'العربية','en'=>'English','ru'=>'Русский','tr'=>'Türkçe','hy'=>'Հայերեն','kk'=>'Қазақша','tg'=>'Тоҷикӣ','zh'=>'中文'];
$currentMeta = $taxonomies[$activeTax] ?? ['label'=>'دسته‌بندی‌ها','hierarchical'=>true,'object_types'=>['post']];
$termNamesById = [];
foreach ($terms as $t) {
    $termNamesById[(int)$t['id']] = (string)$t['name'];
}
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">ساختار و سازمان‌دهی محتوا</span>
    <h1>دسته‌بندی‌ها، برچسب‌ها و طبقه‌بندی‌های سفارشی</h1>
    <p>محتوا، محصولات و دوره‌ها را مانند وردپرس و فراتر از آن به صورت سلسله‌مراتبی یا برچسبی دسته‌بندی کنید.</p>
  </div>
  <div class="title-actions">
    <span class="metric"><b><?= count($taxonomies) ?></b> نوع طبقه‌بندی</span>
    <span class="metric success"><b><?= count($terms) ?></b> مورد در این بخش</span>
  </div>
</section>

<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<nav class="card" style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem;padding:.75rem 1rem" aria-label="انتخاب نوع طبقه‌بندی">
  <?php foreach ($taxonomies as $tKey => $tMeta): ?>
    <a class="button <?= $tKey === $activeTax ? '' : 'secondary' ?>" href="/admin/taxonomies?taxonomy=<?= rawurlencode($tKey) ?>">
      <?= Security::e($tMeta['label']) ?> <small dir="ltr">(<?= Security::e($tKey) ?>)</small>
    </a>
  <?php endforeach; ?>
</nav>

<section class="grid two">
  <form class="card" method="post" action="/admin/taxonomies?taxonomy=<?= rawurlencode($activeTax) ?>">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="save_term">
    <input type="hidden" name="taxonomy_key" value="<?= Security::e($activeTax) ?>">
    <input type="hidden" name="id" value="<?= (int)($editTerm['id'] ?? 0) ?>">
    <h2><?= $editTerm ? 'ویرایش «' . Security::e((string)$editTerm['name']) . '»' : 'افزودن به «' . Security::e($currentMeta['label']) . '»' ?></h2>
    <div class="form-grid">
      <label>عنوان
        <input name="name" required maxlength="180" value="<?= Security::e((string)($editTerm['name'] ?? '')) ?>" placeholder="مثلاً: آموزش برنامه‌نویسی">
      </label>
      <label>نامک (Slug انگلیسی — اختیاری)
        <input name="slug" dir="ltr" maxlength="150" value="<?= Security::e((string)($editTerm['slug'] ?? '')) ?>" placeholder="web-development">
      </label>
      <label>زبان
        <select name="locale">
          <?php foreach ($languages as $code => $lbl): ?>
            <option value="<?= $code ?>" <?= ($editTerm['locale'] ?? 'fa') === $code ? 'selected' : '' ?>><?= Security::e($lbl) ?> (<?= $code ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>رنگ نشانگر
        <input type="color" name="color" value="<?= Security::e((string)($editTerm['color'] ?? '#2457c5')) ?>">
      </label>
      <?php if (!empty($currentMeta['hierarchical'])): ?>
      <label class="wide">دسته مادر (برای ساختار درختی)
        <select name="parent_id">
          <option value="0">— بدون مادر (سطح اول) —</option>
          <?php foreach ($terms as $candidate): if ((int)$candidate['id'] === (int)($editTerm['id'] ?? 0)) continue; ?>
            <option value="<?= (int)$candidate['id'] ?>" <?= (int)($editTerm['parent_id'] ?? 0) === (int)$candidate['id'] ? 'selected' : '' ?>>
              <?= Security::e((string)$candidate['name']) ?> (<?= Security::e((string)$candidate['locale']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>
      <label class="wide">توضیحات سئو و معرفی آرشیو
        <textarea name="description" rows="3" maxlength="1000" placeholder="توضیح کوتاه برای نمایش در بالای صفحه آرشیو و متای سئو…"><?= Security::e((string)($editTerm['description'] ?? '')) ?></textarea>
      </label>
    </div>
    <div style="display:flex;gap:.5rem;margin-top:1rem">
      <button type="submit"><?= $editTerm ? 'به‌روزرسانی' : 'افزودن مورد جدید' ?></button>
      <?php if ($editTerm): ?>
        <a class="button secondary" href="/admin/taxonomies?taxonomy=<?= rawurlencode($activeTax) ?>">انصراف</a>
      <?php endif; ?>
    </div>
  </form>

  <div class="card">
    <h2>فهرست «<?= Security::e($currentMeta['label']) ?>»</h2>
    <?php if (!$terms): ?>
      <div class="empty-state">
        <b>هنوز موردی در این طبقه‌بندی ثبت نشده است</b>
        <p>از فرم سمت راست اولین دسته یا برچسب خود را ایجاد کنید.</p>
      </div>
    <?php else: ?>
      <div style="overflow-x:auto">
        <table class="table">
          <thead>
            <tr>
              <th>نام</th>
              <th>زبان</th>
              <th>نامک / پیوند آرشیو</th>
              <th>تعداد محتوا</th>
              <th>عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($terms as $t):
              $archivePath = $activeTax === 'category'
                ? '/' . $t['locale'] . '/category/' . $t['slug']
                : ($activeTax === 'tag'
                    ? '/' . $t['locale'] . '/tag/' . $t['slug']
                    : '/' . $t['locale'] . '/taxonomy/' . $activeTax . '/' . $t['slug']);
            ?>
              <tr>
                <td>
                  <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?= Security::e((string)$t['color']) ?>;margin-inline-end:6px"></span>
                  <?php if ((int)$t['parent_id'] > 0 && isset($termNamesById[(int)$t['parent_id']])): ?>
                    <small class="muted"><?= Security::e($termNamesById[(int)$t['parent_id']]) ?> ← </small>
                  <?php endif; ?>
                  <strong><?= Security::e((string)$t['name']) ?></strong>
                </td>
                <td><code><?= Security::e((string)$t['locale']) ?></code></td>
                <td dir="ltr"><a href="<?= Security::e($archivePath) ?>" target="_blank"><code><?= Security::e($archivePath) ?></code></a></td>
                <td><?= (int)($t['item_count'] ?? 0) ?></td>
                <td style="display:flex;gap:.35rem">
                  <a class="button secondary" href="/admin/taxonomies?taxonomy=<?= rawurlencode($activeTax) ?>&amp;edit=<?= (int)$t['id'] ?>">ویرایش</a>
                  <form method="post" style="display:inline" data-confirm="این مورد حذف شود؟">
                    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
                    <input type="hidden" name="action" value="delete_term">
                    <input type="hidden" name="taxonomy_key" value="<?= Security::e($activeTax) ?>">
                    <input type="hidden" name="term_id" value="<?= (int)$t['id'] ?>">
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

<details class="card" style="margin-top:1.25rem">
  <summary style="cursor:pointer;font-weight:700">تعریف نوع طبقه‌بندی سفارشی جدید (Custom Taxonomy — بدون کدنویسی)</summary>
  <form method="post" style="margin-top:1rem">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="save_taxonomy">
    <div class="form-grid">
      <label>کلید انگلیسی (مثلاً <code>brand</code> یا <code>department</code>)
        <input name="new_taxonomy_key" dir="ltr" required pattern="[a-z0-9][a-z0-9_-]{1,48}" placeholder="brand">
      </label>
      <label>عنوان نمایشی فارسی
        <input name="new_taxonomy_label" required maxlength="120" placeholder="برندها">
      </label>
      <label>انواع محتوای متصل (جداشده با ویرگول)
        <input name="object_types" dir="ltr" value="post,page" placeholder="post,product">
      </label>
      <label class="switch-row">
        <input type="checkbox" name="is_hierarchical" value="1" checked>
        <span class="switch"></span>
        <span><b>سلسله‌مراتبی (دارای دسته مادر/فرزند مانند دسته‌بندی‌ها)</b></span>
      </label>
    </div>
    <button type="submit" style="margin-top:.75rem">ثبت طبقه‌بندی سفارشی</button>
  </form>
</details>
