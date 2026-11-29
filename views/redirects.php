<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">سئوی فنی و حفظ اعتبار پیوندها</span>
    <h1>مدیریت تغییرمسیرها (Redirects 301 / 302)</h1>
    <p>انتقال امن نشانی‌های قدیمی به صفحات جدید بدون افت رتبه گوگل، همراه با شمارش دقیق تعداد کلیک‌ها.</p>
  </div>
  <span class="metric"><b><?= count($redirects) ?></b> قاعده فعال</span>
</section>

<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section class="grid two">
  <form class="card" method="post">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="save">
    <h2>ثبت تغییرمسیر جدید</h2>
    <label>مسیر مبدأ قدیمی
      <input name="source_path" dir="ltr" required placeholder="/old-blog-post">
    </label>
    <label>نشانی مقصد جدید (داخلی با <code>/</code> یا خارجی با <code>https://</code>)
      <input name="target_url" dir="ltr" required placeholder="/fa/page/new-post">
    </label>
    <label>کد وضعیت HTTP
      <select name="status_code">
        <option value="301">301 — انتقال دائمی (بهترین برای سئو)</option>
        <option value="302">302 — انتقال موقت</option>
        <option value="307">307 — تغییرمسیر موقت با حفظ متد</option>
        <option value="308">308 — تغییرمسیر دائمی با حفظ متد</option>
      </select>
    </label>
    <button type="submit" style="margin-top:.75rem">ذخیره تغییرمسیر</button>
  </form>

  <div class="card">
    <h2>تغییرمسیرهای ثبت‌شده</h2>
    <?php if (!$redirects): ?>
      <div class="empty-state">
        <b>هنوز تغییرمسیری ثبت نشده است</b>
        <p>پس از مهاجرت از وردپرس یا تغییر نامک صفحات، مسیرهای قدیمی را اینجا هدایت کنید.</p>
      </div>
    <?php else: ?>
      <div style="overflow-x:auto">
        <table class="table">
          <thead>
            <tr>
              <th>مبدأ</th>
              <th>مقصد</th>
              <th>کد</th>
              <th>تعداد ارجاع</th>
              <th>حذف</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($redirects as $r): ?>
              <tr>
                <td dir="ltr"><code><?= Security::e((string)$r['source_path']) ?></code></td>
                <td dir="ltr"><a href="<?= Security::e((string)$r['target_url']) ?>" target="_blank"><?= Security::e((string)$r['target_url']) ?></a></td>
                <td><span class="badge"><?= (int)$r['status_code'] ?></span></td>
                <td><?= (int)($r['hits'] ?? 0) ?></td>
                <td>
                  <form method="post" style="display:inline">
                    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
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
