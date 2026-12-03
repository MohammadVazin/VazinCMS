# نصب VazinCMS

## پیش‌نیازها

- PHP 8.2 یا بالاتر به همراه افزونه‌های `pdo_sqlite`، `mbstring`، `openssl`، `curl` و `simplexml`
- ترمینال هاست یا SSH و دسترسی نوشتن کاربر همان سایت به پوشهٔ نصب
- برای سایت عمومی، دامنه و HTTPS فعال

## مراحل نصب

1. ZIP با نام نسخه و فایل SHA-256 آن را از [انتشار رسمی گیت‌هاب](https://github.com/MohammadVazin/VazinCMS/releases/latest) بگیرید. مقدار SHA-256 را با `sha256sum -c VazinCMS-12.0.1.zip.sha256` بررسی کنید.
2. ZIP را در پوشه‌ای تازه باز کنید. دستور نصب مستقل را با کاربر همان سایت بزنید.
3. ریشهٔ وب را روی زیرپوشهٔ `public/` بگذارید. درخواست‌هایی که فایل ندارند باید به `public/index.php` برسند. PHP را با همان کاربر سایت اجرا کنید تا بتواند در SQLite و پوشهٔ آپلود بنویسد.
4. از مسیر `/login` با ایمیل و رمز مدیر وارد شوید و صفحهٔ عمومی را باز کنید.

```bash
cd VazinCMS-12.0.1
read -rs -p "New admin password: " CMS_SETUP_PASSWORD; printf '\n'
printf '%s\n' "$CMS_SETUP_PASSWORD" | bash deploy/install.sh --standalone \
  --url=https://example.com --email=owner@example.com --site-name="سایت من" --locale=fa --password-stdin
unset CMS_SETUP_PASSWORD
```

نصاب این مسیر، دیتابیس SQLite، کلید برنامه، حساب مالک و نخستین صفحه را می‌سازد. برای نصب روی رایانه با مرورگر، در دستور نصب از `--url=http://127.0.0.1:8080` استفاده کنید و بعد `php -S 127.0.0.1:8080 -t public` را اجرا کنید.

## ممنوع

فایل `.env`، کلیدها، tokenها، خروجی دیتابیس یا پوشهٔ uploads را در Git، تیکت عمومی یا کانال عمومی منتشر نکنید.

پشتیبانی رسمی: <https://cms.vazin.online>
