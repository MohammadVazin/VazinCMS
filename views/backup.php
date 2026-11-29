<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">مالکیت کامل داده و مهاجرت آسان</span>
    <h1>پشتیبان‌گیری پرتابل، برون‌ریزی و درون‌ریزی سایت</h1>
    <p>کل ساختار سایت (صفحه‌ها، نوشته‌ها، بلوک‌ها، منوها، دسته‌بندی‌ها، ابزارک‌ها و تغییرمسیرها) را با یک کلیک خروجی بگیرید یا منتقل کنید.</p>
  </div>
  <a class="button secondary" href="/admin/content-migration">درون‌ریز وردپرس (WXR XML)</a>
</section>

<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<section class="grid two">
  <form class="card" method="post">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="export_json">
    <h2>۱. دریافت خروجی پرتابل سایت (JSON Bundle)</h2>
    <p>بسته خروجی شامل تمام صفحه‌ها، نوشته‌ها، سندهای بلوک، دسته‌بندی‌ها، منوها، ابزارک‌ها، تغییرمسیرها و تنظیمات عمومی است و هیچ کلید خصوصی یا رمز عبوری را افشا نمی‌کند.</p>
    <button type="submit">⬇ دانلود فایل پشتیبان پرتابل</button>
  </form>

  <form class="card" method="post" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="import_json">
    <h2>۲. بازیابی / درون‌ریزی بسته پشتیبان</h2>
    <p>فایل JSON خروجی گرفته‌شده از VazinCMS را انتخاب کنید. صفحات تکراری بازنویسی نمی‌شوند و سلامت ساختار بلوک‌ها پیش از ثبت بررسی می‌گردد.</p>
    <label>انتخاب فایل JSON پشتیبان
      <input type="file" name="backup_file" accept=".json,application/json" required>
    </label>
    <button type="submit" style="margin-top:.75rem">⬆ شروع درون‌ریزی امن</button>
  </form>
</section>
