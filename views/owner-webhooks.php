<?php
use VazinCMS\{Security, UiLocale};
$language = ['en' => 0, 'fa' => 1, 'ar' => 2, 'ru' => 3][UiLocale::locale()] ?? 0;
$tr = static fn(string ...$labels): string => Security::e($labels[$language] ?? $labels[0]);
$csrf = Security::e(Security::csrf());
?>
<section class="panel cms-owner-tool stack">
  <h1><?= Security::e($title) ?></h1>
  <p><?= $tr('Save a destination for signed test messages. New destinations start disabled.',
      'مقصدی برای پیام آزمایشی امضاشده ثبت کنید. مقصد جدید ابتدا غیرفعال است.',
      'احفظ وجهة لرسائل اختبار موقّعة. تكون الوجهات الجديدة معطّلة.',
      'Сохраните адрес для подписанных тестовых сообщений. Новый адрес изначально отключён.') ?></p>
  <p><?= $enabled
      ? $tr('Delivery is enabled. A worker processes queued tests.', 'ارسال فعال است. پردازشگر صف، آزمون‌ها را ارسال می‌کند.', 'الإرسال مفعّل. يعالج العامل الاختبارات في قائمة الانتظار.', 'Отправка включена. Очередь тестов обрабатывает фоновый процесс.')
      : $tr('External delivery is off. You can save destinations without sending anything.', 'ارسال خارجی خاموش است. می‌توانید مقصد را بدون ارسال پیام ذخیره کنید.', 'الإرسال الخارجي معطّل. يمكنك حفظ الوجهات دون إرسال رسائل.', 'Внешняя отправка отключена. Адрес можно сохранить без отправки.') ?></p>
  <?php if ($error): ?>
    <p class="alert error" role="alert"><?= $error === 'invalid'
        ? $tr('Check the destination, signing key and confirmation.', 'مقصد، کلید امضا و تأیید عملیات را بررسی کنید.', 'تحقق من الوجهة ومفتاح التوقيع والتأكيد.', 'Проверьте адрес, ключ подписи и подтверждение.')
        : $tr('Check the delivery and encryption settings.', 'تنظیمات ارسال و رمزگذاری را بررسی کنید.', 'تحقق من إعدادات الإرسال والتشفير.', 'Проверьте настройки отправки и шифрования.') ?></p>
  <?php elseif ($saved): ?>
    <p class="alert success" role="status"><?= $saved === 'test'
        ? $tr('Test queued.', 'آزمون در صف قرار گرفت.', 'تمت إضافة الاختبار إلى قائمة الانتظار.', 'Тест поставлен в очередь.')
        : $tr('Changes saved.', 'تغییرات ذخیره شد.', 'تم حفظ التغييرات.', 'Изменения сохранены.') ?></p>
  <?php endif; ?>
  <form method="post" class="stack">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="create">
    <label for="webhook-name"><?= $tr('Destination name', 'نام مقصد', 'اسم الوجهة', 'Название') ?></label>
    <input id="webhook-name" name="name" dir="auto" minlength="3" maxlength="100" required>
    <label for="webhook-url"><?= $tr('Public HTTPS URL without query or fragment', 'نشانی عمومی امن بدون پارامتر یا بخش پایانی', 'عنوان HTTPS عام بلا استعلام أو جزء', 'Публичный HTTPS-адрес без параметров и фрагмента') ?></label>
    <input id="webhook-url" dir="ltr" type="url" name="url" placeholder="https://example.org/hook" maxlength="1024" required>
    <label for="webhook-secret"><?= $tr('Signing key shared with the receiver', 'کلید امضای مشترک با گیرنده', 'مفتاح التوقيع المشترك مع المستلم', 'Общий ключ подписи с получателем') ?></label>
    <input id="webhook-secret" dir="ltr" type="password" name="secret" autocomplete="new-password" minlength="32" maxlength="128" required aria-describedby="webhook-help">
    <small id="webhook-help"><?= $tr('Use 32–128 random letters or digits. Save the key now. It cannot be displayed again.', 'از ۳۲ تا ۱۲۸ حرف انگلیسی یا رقم تصادفی استفاده کنید. کلید را نگه دارید، چون دوباره نمایش داده نمی‌شود.', 'استخدم 32 إلى 128 حرفًا لاتينيًا أو رقمًا عشوائيًا. احفظ المفتاح الآن، فلن يظهر مجددًا.', 'Используйте 32–128 случайных латинских букв или цифр. Сохраните ключ. Он не появится снова.') ?></small>
    <button type="submit"><?= $tr('Save destination', 'ذخیره مقصد', 'حفظ الوجهة', 'Сохранить адрес') ?></button>
  </form>
</section>
<?php foreach ($endpoints as $endpoint): $active = (int) $endpoint['is_active'] === 1; ?>
<section class="panel cms-owner-tool stack">
  <h2><bdi><?= Security::e($endpoint['name']) ?></bdi></h2>
  <p><bdi dir="ltr"><?= Security::e((string) parse_url($endpoint['url'], PHP_URL_HOST)) ?></bdi> ·
     <?= $active ? $tr('Enabled', 'فعال', 'مفعّل', 'Включён') : $tr('Disabled', 'غیرفعال', 'معطّل', 'Отключён') ?></p>
  <?php if ($endpoint['last_status'] !== null): ?>
    <p><?= $tr('Latest test', 'آخرین آزمون', 'آخر اختبار', 'Последний тест') ?> · <bdi dir="ltr"><?= Security::e($endpoint['last_status']) ?></bdi></p>
  <?php endif; ?>
  <?php if ($active || $enabled): ?>
    <form method="post" class="stack">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>">
      <input type="hidden" name="id" value="<?= (int) $endpoint['id'] ?>">
      <button type="submit" class="secondary" name="action" value="<?= $active ? 'disable' : 'enable' ?>"><?= $active
          ? $tr('Disable and cancel pending tests', 'غیرفعال کردن و لغو آزمون‌های در صف', 'تعطيل وإلغاء الاختبارات المعلّقة', 'Отключить и отменить ожидающие тесты')
          : $tr('Enable', 'فعال کردن', 'تفعيل', 'Включить') ?></button>
    </form>
  <?php endif; ?>
  <?php if (!$active || $enabled): ?>
    <form method="post" class="stack">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>">
      <input type="hidden" name="id" value="<?= (int) $endpoint['id'] ?>">
      <label><input type="checkbox" name="<?= $active ? 'consent' : 'confirm' ?>" value="1" required>
        <?= $active
            ? $tr('Allow one external test message', 'اجازه ارسال یک پیام آزمایشی خارجی', 'السماح برسالة اختبار خارجية واحدة', 'Разрешить одно внешнее тестовое сообщение')
            : $tr('Remove this destination and its test history', 'حذف مقصد و تاریخچه آزمون‌های آن', 'حذف هذه الوجهة وسجل اختباراتها', 'Удалить адрес и историю тестов') ?></label>
      <button type="submit" name="action" value="<?= $active ? 'test' : 'delete' ?>"><?= $active
          ? $tr('Queue test', 'افزودن آزمون به صف', 'إضافة الاختبار إلى القائمة', 'Добавить тест в очередь')
          : $tr('Delete destination', 'حذف مقصد', 'حذف الوجهة', 'Удалить адрес') ?></button>
    </form>
  <?php endif; ?>
</section>
<?php endforeach; ?>
