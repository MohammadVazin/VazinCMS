<?php
use VazinCMS\{Security, UiLocale};

$language = ['en' => 0, 'fa' => 1, 'ar' => 2, 'ru' => 3][UiLocale::locale()] ?? 0;
$tr = static fn(string ...$labels): string => Security::e($labels[$language] ?? $labels[0]);
$labels = [
    'users' => $tr('Site users', 'کاربران سایت', 'مستخدمو الموقع', 'Пользователи'),
    'roles' => $tr('Roles and access', 'نقش‌ها و دسترسی', 'الأدوار والوصول', 'Роли и доступ'),
    'profile' => $tr('My profile', 'نمایه من', 'ملفي الشخصي', 'Мой профиль'),
    'owner' => $tr('Owner', 'مالک', 'المالك', 'Владелец'),
    'admin' => $tr('Administrator', 'مدیر سایت', 'مسؤول الموقع', 'Администратор'),
    'support' => $tr('Support', 'پشتیبانی', 'الدعم', 'Поддержка'),
    'active' => $tr('Active', 'فعال', 'نشط', 'Активен'),
    'suspended' => $tr('Suspended', 'تعلیق‌شده', 'موقوف', 'Приостановлен'),
    'name' => $tr('Display name', 'نام نمایشی', 'اسم العرض', 'Отображаемое имя'),
    'role' => $tr('Role', 'نقش', 'الدور', 'Роль'),
];
$csrf = Security::e(Security::csrf());
?>
<section class="panel cms-owner-tool stack">
  <h1><?= $labels[$section] ?></h1>
  <nav aria-label="<?= $tr('Account tools', 'مدیریت حساب', 'إدارة الحساب', 'Управление аккаунтом') ?>">
    <?php foreach (['users', 'roles', 'profile'] as $tab): ?>
      <a class="button secondary" href="/admin/<?= $tab ?>"<?= $tab === $section ? ' aria-current="page"' : '' ?>><?= $labels[$tab] ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($error): ?>
    <p role="alert" class="alert error"><?= match ($error) {
        'duplicate' => $tr('This email is already in use.', 'این ایمیل قبلاً ثبت شده است.', 'هذا البريد مستخدم بالفعل.', 'Этот адрес уже используется.'),
        'invalid' => $tr('Check your entries and refresh before retrying.', 'اطلاعات را بررسی و صفحه را تازه‌سازی کنید.', 'تحقق من البيانات وحدّث الصفحة.', 'Проверьте данные и обновите страницу.'),
        default => $tr('Could not save your changes.', 'تغییرات ذخیره نشد.', 'تعذر حفظ التغييرات.', 'Не удалось сохранить изменения.'),
    } ?></p>
  <?php elseif ($saved): ?>
    <p role="status" class="alert success"><?= $tr('Changes saved.', 'تغییرات ذخیره شد.', 'تم حفظ التغييرات.', 'Изменения сохранены.') ?></p>
  <?php endif; ?>

  <?php if ($section === 'profile'): ?>
    <p><bdi dir="ltr"><?= Security::e($actor['email']) ?></bdi> · <?= $labels['owner'] ?></p>
    <form method="post" class="stack">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="profile">
      <label for="profile-name"><?= $labels['name'] ?></label>
      <input id="profile-name" name="name" autocomplete="name" dir="auto" minlength="2" maxlength="120" required value="<?= Security::e($actor['name']) ?>">
      <label for="profile-bio"><?= $tr('Short bio', 'درباره من', 'نبذة عني', 'О себе') ?></label>
      <textarea id="profile-bio" name="bio" rows="4" dir="auto" maxlength="1000"><?= Security::e($profile['bio']) ?></textarea>
      <button type="submit"><?= $tr('Save profile', 'ذخیره نمایه', 'حفظ الملف', 'Сохранить профиль') ?></button>
    </form>
  <?php elseif ($section === 'users' && $local): ?>
    <h2><?= $tr('Add a staff account', 'افزودن همکار', 'إضافة موظف', 'Добавить сотрудника') ?></h2>
    <form method="post" class="stack">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="create">
      <label for="staff-name"><?= $labels['name'] ?></label>
      <input id="staff-name" name="name" dir="auto" autocomplete="off" minlength="2" maxlength="120" required>
      <label for="staff-email"><?= $tr('Email', 'ایمیل', 'البريد الإلكتروني', 'Электронная почта') ?></label>
      <input id="staff-email" type="email" name="email" dir="ltr" autocomplete="off" maxlength="254" required>
      <label for="staff-password"><?= $tr('Password (12–72 bytes)', 'رمز عبور (۱۲ تا ۷۲ بایت)', 'كلمة المرور (12–72 بايت)', 'Пароль (12–72 байта)') ?></label>
      <input id="staff-password" type="password" dir="ltr" name="password" autocomplete="new-password" minlength="12" maxlength="72" required>
      <label for="staff-role"><?= $labels['role'] ?></label>
      <select id="staff-role" name="role">
        <option value="support"><?= $labels['support'] ?></option>
        <option value="admin"><?= $labels['admin'] ?></option>
      </select>
      <button type="submit"><?= $tr('Create account', 'ایجاد حساب', 'إنشاء حساب', 'Создать аккаунт') ?></button>
    </form>
  <?php elseif ($section === 'roles'): ?>
    <p><?= $tr('Administrators manage site content and settings. Support has a limited dashboard.',
        'مدیر سایت به محتوا و تنظیمات دسترسی دارد. پیشخوان پشتیبانی محدود است.',
        'يدير المسؤول المحتوى والإعدادات. للدعم لوحة محدودة.',
        'Администратор управляет материалами и настройками. У поддержки ограниченная панель.') ?></p>
    <p><?= $tr('Changing access signs the affected user out on every device.',
        'تغییر دسترسی، کاربر را در همه دستگاه‌ها از حساب خارج می‌کند.',
        'يؤدي تغيير صلاحيات المستخدم إلى تسجيل خروجه من كل الأجهزة.',
        'При смене прав пользователь выйдет из аккаунта на всех устройствах.') ?></p>
  <?php endif; ?>
</section>
<?php if ($section !== 'profile'): ?>
<section class="panel cms-owner-tool stack">
  <h2><?= $tr('Site members', 'اعضای سایت', 'أعضاء الموقع', 'Участники сайта') ?></h2>
  <?php foreach ($members as $member): $id = (int) $member['id']; ?>
    <article class="stack">
      <h3><bdi><?= Security::e($member['name']) ?></bdi></h3>
      <p><bdi dir="ltr"><?= Security::e($member['email']) ?></bdi></p>
      <?php if ($section === 'roles' && (int) $member['editable'] === 1): ?>
        <form method="post" class="stack">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>">
          <input type="hidden" name="action" value="access">
          <input type="hidden" name="user_id" value="<?= $id ?>">
          <input type="hidden" name="version" value="<?= (int) $member['session_version'] ?>">
          <label for="role-<?= $id ?>"><?= $labels['role'] ?></label>
          <select id="role-<?= $id ?>" name="role">
            <?php foreach (['support', 'admin'] as $role): ?>
              <option value="<?= $role ?>"<?= $member['site_role'] === $role ? ' selected' : '' ?>><?= $labels[$role] ?></option>
            <?php endforeach; ?>
          </select>
          <label for="status-<?= $id ?>"><?= $tr('Status', 'وضعیت', 'الحالة', 'Статус') ?></label>
          <select id="status-<?= $id ?>" name="status">
            <?php foreach (['active', 'suspended'] as $status): ?>
              <option value="<?= $status ?>"<?= $member['status'] === $status ? ' selected' : '' ?>><?= $labels[$status] ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit"><?= $tr('Save access', 'ذخیره دسترسی', 'حفظ الصلاحيات', 'Сохранить права') ?></button>
        </form>
      <?php else: ?>
        <p><?= $labels[$member['site_role']] ?? Security::e($member['site_role']) ?> · <?= $labels[$member['status']] ?? Security::e($member['status']) ?></p>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
  <?php if ($page > 1): ?><a href="?p=<?= $page - 1 ?>"><?= $tr('Previous', 'قبلی', 'السابق', 'Назад') ?></a><?php endif; ?>
  <?php if ($more): ?><a href="?p=<?= $page + 1 ?>"><?= $tr('Next', 'بعدی', 'التالي', 'Далее') ?></a><?php endif; ?>
</section>
<?php endif; ?>
