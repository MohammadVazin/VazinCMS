<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">یکپارچه‌سازی و اتوماسیون رویدادمحور</span>
    <h1>وب‌هوک‌ها (Webhooks) و اتصال به سرویس‌های بیرونی</h1>
    <p>ارسال امن و امضاشده (HMAC-SHA256 + ضد SSRF) رویدادهای محتوا، سفارش‌ها، فرم‌ها و دوره‌ها به n8n، Zapier یا CRM سازمانی.</p>
  </div>
  <span class="metric"><b><?= count($endpoints) ?></b> مقصد فعال</span>
</section>

<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section class="grid two">
  <form class="card" method="post">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="create">
    <h2>ثبت مقصد وب‌هوک جدید</h2>
    <label>عنوان مقصد
      <input name="name" required maxlength="120" placeholder="مثلاً: اتوماسیون n8n فروش">
    </label>
    <label>نشانی HTTPS مقصد (شبکه خصوصی مسدود است)
      <input type="url" name="url" dir="ltr" required placeholder="https://hooks.example.com/vazin">
    </label>
    <fieldset style="margin-top:.75rem">
      <legend>رویدادهای ارسالی</legend>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:.35rem">
        <?php foreach ($availableEvents as $ev): ?>
          <label style="display:inline-flex;align-items:center;gap:.35rem;font-size:.88rem">
            <input type="checkbox" name="events[]" value="<?= Security::e($ev) ?>" <?= in_array($ev, ['content.saved','commerce.order_created','forms.submitted'], true) ? 'checked' : '' ?>>
            <code dir="ltr"><?= Security::e($ev) ?></code>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <button type="submit" style="margin-top:.85rem">ایجاد وب‌هوک امن</button>
  </form>

  <div class="card">
    <h2>مقصدهای ثبت‌شده</h2>
    <?php if (!$endpoints): ?>
      <div class="empty-state">
        <b>هنوز وب‌هوکی تعریف نشده است</b>
        <p>رویدادهای سایت را بلادرنگ به ابزارهای اتوماسیون متصل کنید.</p>
      </div>
    <?php else: ?>
      <table class="table">
        <thead>
          <tr><th>عنوان</th><th>نشانی</th><th>وضعیت</th><th>عملیات</th></tr>
        </thead>
        <tbody>
          <?php foreach ($endpoints as $ep): ?>
            <tr>
              <td><strong><?= Security::e((string)$ep['name']) ?></strong></td>
              <td dir="ltr"><code><?= Security::e((string)$ep['url']) ?></code></td>
              <td><?= !empty($ep['is_active']) ? 'فعال' : 'متوقف' ?></td>
              <td style="display:flex;gap:.35rem">
                <form method="post" style="display:inline">
                  <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= (int)$ep['id'] ?>">
                  <button type="submit" class="button secondary">تغییر وضعیت</button>
                </form>
                <form method="post" style="display:inline">
                  <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$ep['id'] ?>">
                  <button type="submit" class="button danger">حذف</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</section>
