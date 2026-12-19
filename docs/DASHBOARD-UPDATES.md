# Dashboard updates

Sign in as the site owner and open **Dashboard → Core updates** at `/admin/updates`. The page shows the installed version and the most recent stable VazinCMS release. It checks GitHub when opened and keeps a result for five minutes in the current session. **Check again** refreshes it.

When a newer compatible patch is offered, save open edits and select **Back up and update** once. Leave the page open. Check the installed version after it refreshes. The site may pause briefly during the switch. No scheduled upgrade is performed.

## Eligibility

- Use the official 12.0.6 or later release. Owners on 12.0.4 or 12.0.5 first need the [offline upgrade](UPGRADE-ROLLBACK.md).
- Direct installation requires Linux, PHP cURL, ZIP, PDO SQLite, an unmodified single-site layout with the default storage paths and a private writable parent directory. Serve only the site's public directory. Never make a shared web root world-writable.
- Keep a separate backup off the server. Allow space for the archive, extracted files and a complete private site copy. Pause independent writers, CLI jobs and scheduled tasks. A busy site can refuse the switch. Try again during a quieter period.
- A host using an external runtime needs a separately provisioned local release service. The official project host uses this mode. This ZIP does not grant system access or run arbitrary host commands.
- The direct updater accepts later 12.0.x releases that explicitly support the installed version and pin the SHA-256 of its official MANIFEST.sha256. Database migrations and the bundled extension tree must be unchanged. Other changes need a separate migration.

## Recovery

The direct updater saves the old directory in a private sibling snapshot store. Record the backup ID shown after success. Follow the [restore instructions](UPGRADE-ROLLBACK.md) for offline recovery. On managed hosts the operator retains the backup. If verification fails, check the installed version before retrying. Do not remove a pending switch journal or overwrite the live directory with files from the archive.

GitHub release metadata, the checksum file and the ZIP are retrieved over verified HTTPS. These checks detect inconsistent or damaged downloads. They rely on the official GitHub release account. A manually uploaded ZIP or a URL supplied by the browser is never used.

## راهنمای فارسی

با حساب مالک، بخش «به‌روزرسانی هسته» را از پیشخوان باز کنید. اگر نسخهٔ سازگار تازه‌ای موجود باشد، پس از ذخیرهٔ ویرایش‌ها فقط یک بار روی «پشتیبان‌گیری و به‌روزرسانی» بزنید. نتیجه را با شمارهٔ نسخهٔ فعال بررسی کنید. اگر آخرین نسخه نصب است، تنها دکمهٔ «بررسی دوباره» دیده می‌شود.

این امکان از نسخهٔ ۱۲٫۰٫۶ برای به‌روزرسانی‌های سازگار بعدی فعال است. نصب مستقل استاندارد لینوکس به دسترسی نوشتن در پوشهٔ خصوصی بالادست و افزونه‌های زیپ و کرل نیاز دارد. فضای کافی برای نسخهٔ کامل سایت در نظر بگیرید. اگر سایت مشغول است، در ساعت خلوت دوباره تلاش کنید. یک نسخهٔ پشتیبان نیز خارج از سرور نگه دارید. برای نسخه‌های قدیمی‌تر یا بازیابی اضطراری [راهنمای فارسی](UPGRADE-ROLLBACK-FA.md) را بخوانید.
