# نصب VazinCMS

## نصب از مرورگر با فایل‌منیجر هاست

1. بستهٔ ZIP را از [گیت‌هاب](https://github.com/MohammadVazin/VazinCMS/releases/latest) بگیرید و در پوشه‌ای تازه باز کنید. هاست باید PHP 8.2 یا بالاتر و افزونه‌های `pdo_sqlite`، `mbstring`، `openssl`، `curl` و `simplexml` داشته باشد.
2. ریشهٔ دامنه را روی زیرپوشهٔ `public/` تنظیم کنید و HTTPS را فعال کنید. در Apache فایل `.htaccess` بسته مسیرها را تنظیم می‌کند، اگر بازنویسی مسیر فعال باشد. در Nginx درخواست‌هایی را که فایل ندارند به `public/index.php` بفرستید.
3. کنار فایل `VERSION` و بیرون `public/`، از `vazincms-setup.example.ini` یک کپی به نام `vazincms-setup.ini` بسازید. در آن، نشانی HTTPS دامنه را در `site_url` و یک کلید تازه و تصادفی ۳۲ تا ۱۲۸ نویسه‌ای را در `setup_key` وارد کنید. برای ساخت کلید از مدیر رمز استفاده کنید.
4. روی دامنهٔ خودتان مسیر `/install` را باز کنید. کلید نصب، مشخصات سایت و رمز جداگانهٔ حساب مدیر را وارد کنید. پس از ساخت سایت، با همان حساب از `/login` وارد شوید.

بعد از موفقیت، فرم نصب بسته می‌شود. اگر فایل خصوصی `vazincms-setup.ini` همچنان در فایل‌منیجر بود، آن را بردارید. فایل `.env` و پوشهٔ `storage/` باید بیرون از ریشهٔ وب باشند.

## نصب از ترمینال

## پیش‌نیازها

- PHP 8.2 یا بالاتر به همراه افزونه‌های `pdo_sqlite`، `mbstring`، `openssl`، `curl` و `simplexml`
- ترمینال هاست یا SSH و دسترسی نوشتن کاربر همان سایت به پوشهٔ نصب
- برای سایت عمومی، دامنه و HTTPS فعال

## مراحل نصب

1. ZIP با نام نسخه و فایل SHA-256 آن را از [انتشار رسمی گیت‌هاب](https://github.com/MohammadVazin/VazinCMS/releases/latest) بگیرید. مقدار SHA-256 را با `sha256sum -c VazinCMS-12.0.2.zip.sha256` بررسی کنید.
2. ZIP را در پوشه‌ای تازه باز کنید. دستور نصب مستقل را با کاربر همان سایت بزنید.
3. ریشهٔ وب را روی زیرپوشهٔ `public/` بگذارید. درخواست‌هایی که فایل ندارند باید به `public/index.php` برسند. PHP را با همان کاربر سایت اجرا کنید تا بتواند در SQLite و پوشهٔ آپلود بنویسد.
4. از مسیر `/login` با ایمیل و رمز مدیر وارد شوید و صفحهٔ عمومی را باز کنید.

```bash
cd VazinCMS-12.0.2
read -rs -p "New admin password: " CMS_SETUP_PASSWORD; printf '\n'
printf '%s\n' "$CMS_SETUP_PASSWORD" | bash deploy/install.sh --standalone \
  --url=https://example.com --email=owner@example.com --site-name="سایت من" --locale=fa --password-stdin
unset CMS_SETUP_PASSWORD
```

نصاب این مسیر، دیتابیس SQLite، کلید برنامه، حساب مالک و نخستین صفحه را می‌سازد. برای نصب روی رایانه با مرورگر، در دستور نصب از `--url=http://127.0.0.1:8080` استفاده کنید و بعد `php -S 127.0.0.1:8080 -t public` را اجرا کنید.

## ممنوع

فایل `.env`، کلیدها، tokenها، خروجی دیتابیس یا پوشهٔ uploads را در Git، تیکت عمومی یا کانال عمومی منتشر نکنید.

پشتیبانی رسمی: <https://cms.vazin.online>
