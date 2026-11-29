<?php
declare(strict_types=1);
use VazinCMS\Security;
?>
<section class="admin-title">
  <div>
    <span class="eyebrow">مدیریت تیم تحریریه و اعضا</span>
    <h1>کاربران، نویسندگان و نقش‌های دسترسی (RBAC)</h1>
    <p>تعریف مدیر، سردبیر، نویسنده، مشارکت‌کننده، پشتیبان و مشترکین سایت با تفکیک دقیق مجوزها و ابطال آنی نشست در صورت تغییر نقش.</p>
  </div>
  <span class="metric"><b><?= count($users) ?></b> کاربر</span>
</section>

<?php if (!empty($message)): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<form class="card" method="get" action="/admin/users" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:end;margin-bottom:1rem">
  <label style="flex:1;min-width:220px">جست‌وجوی نام یا ایمیل
    <input type="search" name="q" value="<?= Security::e((string)($q ?? '')) ?>" placeholder="جست‌وجو…">
  </label>
  <label>فیلتر نقش
    <select name="role">
      <option value="">همه نقش‌ها</option>
      <?php foreach ($roles as $rKey => $rMeta): ?>
        <option value="<?= Security::e($rKey) ?>" <?= ($roleFilter ?? '') === $rKey ? 'selected' : '' ?>><?= Security::e($rMeta['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button type="submit" class="button secondary">فیلتر</button>
</form>

<section class="grid two">
  <form class="card" method="post" action="/admin/users">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="create">
    <h2>افزودن کاربر یا نویسنده جدید</h2>
    <div class="form-grid">
      <label>نام و نام خانوادگی
        <input name="name" required maxlength="120" placeholder="مثلاً: سارا محمدی">
      </label>
      <label>نشانی ایمیل
        <input type="email" name="email" dir="ltr" required placeholder="editor@example.com">
      </label>
      <label>رمز عبور اولیه (حداقل ۱۲ کاراکتر)
        <input type="password" name="password" dir="ltr" minlength="12" required>
      </label>
      <label>نقش کاربر در سایت
        <select name="editorial_role">
          <?php foreach ($roles as $rKey => $rMeta): if ($rKey === 'owner') continue; ?>
            <option value="<?= Security::e($rKey) ?>" <?= $rKey === 'author' ? 'selected' : '' ?>><?= Security::e($rMeta['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="wide">بیوگرافی کوتاه نویسنده (نمایش در جعبه نویسنده پایانی مقالات)
        <textarea name="bio" rows="3" maxlength="1000" placeholder="معرفی کوتاه تخصص و سوابق نویسنده…"></textarea>
      </label>
    </div>
    <button type="submit" style="margin-top:.75rem">ایجاد حساب کاربری</button>

    <hr>
    <h3>راهنمای نقش‌های استاندارد VazinCMS</h3>
    <ul style="padding-inline-start:1.2rem;line-height:1.85;font-size:.9rem">
      <?php foreach ($roles as $rMeta): ?>
        <li><strong><?= Security::e($rMeta['label']) ?>:</strong> <?= Security::e($rMeta['description']) ?></li>
      <?php endforeach; ?>
    </ul>
  </form>

  <div class="card">
    <h2>فهرست کاربران سایت</h2>
    <div style="overflow-x:auto">
      <table class="table">
        <thead>
          <tr>
            <th>کاربر</th>
            <th>نقش فعلی</th>
            <th>وضعیت</th>
            <th>تغییر سریع نقش / وضعیت</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td>
                <strong><?= Security::e((string)$u['name']) ?></strong><br>
                <small dir="ltr"><?= Security::e((string)$u['email']) ?></small>
              </td>
              <td><span class="badge"><?= Security::e((string)$u['role_label']) ?></span></td>
              <td><span class="status <?= Security::e((string)$u['status']) ?>"><?= $u['status'] === 'active' ? 'فعال' : 'تعلیق' ?></span></td>
              <td>
                <?php if (($u['role'] ?? '') === 'owner'): ?>
                  <small class="muted">مالک اصلی سامانه</small>
                <?php else: ?>
                  <form method="post" style="display:flex;gap:.35rem;flex-wrap:wrap;align-items:center">
                    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
                    <input type="hidden" name="action" value="update_role">
                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                    <select name="editorial_role" aria-label="نقش جدید">
                      <?php foreach ($roles as $rKey => $rMeta): if ($rKey === 'owner') continue; ?>
                        <option value="<?= Security::e($rKey) ?>" <?= ($u['effective_role'] ?? '') === $rKey ? 'selected' : '' ?>><?= Security::e($rMeta['label']) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <select name="status" aria-label="وضعیت حساب">
                      <option value="active" <?= ($u['status'] ?? '') === 'active' ? 'selected' : '' ?>>فعال</option>
                      <option value="suspended" <?= ($u['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>تعلیق</option>
                    </select>
                    <button type="submit" class="button secondary">ذخیره</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
