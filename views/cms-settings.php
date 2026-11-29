<?php
declare(strict_types=1);
use VazinCMS\Security;
$all = ['fa'=>'فارسی','ar'=>'العربية','en'=>'English','ru'=>'Русский','tr'=>'Türkçe','hy'=>'Հայերեն','kk'=>'Қазақша','tg'=>'Тоҷикӣ','zh'=>'中文'];
$profiles = [
    'corporate' => 'شرکتی، سازمانی و خدماتی',
    'ecommerce' => 'فروشگاه اینترنتی و دیجیتال',
    'magazine'  => 'خبری، مجله‌ای و رسانه',
    'academy'   => 'آموزشگاه آنلاین و آکادمی (LMS)',
    'booking'   => 'نوبت‌دهی، کلینیک و مشاوره',
    'portfolio' => 'نمونه‌کار، آژانس خلاقیت و شخصی',
    'blog'      => 'وبلاگ تخصصی و تولید محتوا',
];
?>
<section class="page-head">
  <h1>تنظیمات عمومی، خواندن، گفت‌وگو و سئوی فنی</h1>
  <p>هویت برند، زبان‌ها، قواعد نمایش محتوا، فیدها و فایل <code>robots.txt</code> سایت را یکجا مدیریت کنید.</p>
</section>
<?php if ($message): ?><div class="alert success"><?= Security::e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= Security::e($error) ?></div><?php endif; ?>

<form class="card" method="post">
  <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
  <h2>۱. هویت برند و پروفایل سایت</h2>
  <div class="grid two">
    <label>پروفایل سایت
      <select name="site_profile">
        <?php foreach ($profiles as $pKey => $pLabel): ?>
          <option value="<?= $pKey ?>" <?= ($settings['site_profile'] ?? 'corporate') === $pKey ? 'selected' : '' ?>><?= Security::e($pLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>رنگ اصلی برند
      <input type="color" name="primary_color" value="<?= Security::e($settings['primary_color'] ?? '#2457c5') ?>">
    </label>
    <label>نام سایت
      <input name="site_name" required value="<?= Security::e($settings['site_name'] ?? '') ?>">
    </label>
    <label>شعار کوتاه (Tagline)
      <input name="site_tagline" value="<?= Security::e($settings['site_tagline'] ?? '') ?>">
    </label>
    <label>نشانی لوگو
      <input name="logo_url" dir="ltr" placeholder="/uploads/..." value="<?= Security::e($settings['logo_url'] ?? '') ?>">
    </label>
    <label>ایمیل مدیریت و تماس
      <input type="email" dir="ltr" name="contact_email" value="<?= Security::e($settings['contact_email'] ?? '') ?>">
    </label>
    <label>تلفن تماس
      <input dir="ltr" name="contact_phone" value="<?= Security::e($settings['contact_phone'] ?? '') ?>">
    </label>
    <label>نشانی پستی
      <input name="contact_address" value="<?= Security::e($settings['contact_address'] ?? '') ?>">
    </label>
  </div>
  <label>معرفی کلی سایت (Meta Description پیش‌فرض)
    <textarea name="site_description" rows="3"><?= Security::e($settings['site_description'] ?? '') ?></textarea>
  </label>

  <hr>
  <h2>۲. تنظیمات خواندن، دیدگاه‌ها و robots.txt</h2>
  <div class="grid two">
    <label>تعداد نوشته در هر صفحه آرشیو و فید
      <input type="number" name="posts_per_page" min="1" max="50" value="<?= (int)($settings['posts_per_page'] ?? 12) ?>">
    </label>
    <label>سیاست پیش‌فرض دیدگاه‌ها در نوشته‌ها
      <select name="comments_policy">
        <option value="moderated" <?= ($settings['comments_policy'] ?? 'moderated') === 'moderated' ? 'selected' : '' ?>>نیازمند تأیید مدیر (پیشنهادی)</option>
        <option value="open" <?= ($settings['comments_policy'] ?? '') === 'open' ? 'selected' : '' ?>>انتشار خودکار کاربران</option>
        <option value="closed" <?= ($settings['comments_policy'] ?? '') === 'closed' ? 'selected' : '' ?>>غیرفعال در کل سایت</option>
      </select>
    </label>
    <label class="wide">قواعد سفارشی <code>robots.txt</code> (نقشه سایت <code>/sitemap.xml</code> خودکار افزوده می‌شود)
      <textarea dir="ltr" name="robots_txt_custom" rows="3" placeholder="User-agent: *&#10;Allow: /"><?= Security::e($settings['robots_txt_custom'] ?? '') ?></textarea>
    </label>
  </div>

  <hr>
  <h2>۳. بخش قهرمان (Hero) صفحه اصلی</h2>
  <div class="grid two">
    <label>برچسب بالای عنوان<input name="hero_badge" value="<?= Security::e($settings['hero_badge'] ?? '') ?>"></label>
    <label>عنوان اصلی<input name="hero_title" value="<?= Security::e($settings['hero_title'] ?? '') ?>"></label>
    <label class="wide">توضیح کوتاه<textarea name="hero_text" rows="3"><?= Security::e($settings['hero_text'] ?? '') ?></textarea></label>
    <label>متن دکمه اصلی<input name="primary_cta_label" value="<?= Security::e($settings['primary_cta_label'] ?? '') ?>"></label>
    <label>پیوند دکمه اصلی<input dir="ltr" name="primary_cta_url" value="<?= Security::e($settings['primary_cta_url'] ?? '') ?>"></label>
    <label>متن دکمه دوم<input name="secondary_cta_label" value="<?= Security::e($settings['secondary_cta_label'] ?? '') ?>"></label>
    <label>پیوند دکمه دوم<input dir="ltr" name="secondary_cta_url" value="<?= Security::e($settings['secondary_cta_url'] ?? '') ?>"></label>
  </div>

  <details class="seo-box">
    <summary>داده‌های ساختاریافته صفحه اصلی (آمار، امکانات، مراحل و پرسش‌ها)</summary>
    <p>هر مورد به‌شکل <code>[["عنوان","توضیح"], ...]</code> وارد شود.</p>
    <label>آمار<textarea dir="ltr" name="stats_json" rows="3"><?= Security::e($settings['stats_json'] ?? '') ?></textarea></label>
    <label>امکانات<textarea dir="ltr" name="features_json" rows="4"><?= Security::e($settings['features_json'] ?? '') ?></textarea></label>
    <label>مراحل کار<textarea dir="ltr" name="steps_json" rows="4"><?= Security::e($settings['steps_json'] ?? '') ?></textarea></label>
    <label>پرسش‌های متداول<textarea dir="ltr" name="faq_json" rows="4"><?= Security::e($settings['faq_json'] ?? '') ?></textarea></label>
  </details>

  <hr>
  <h2>۴. شبکه‌های اجتماعی، فوتر و چندزبانگی</h2>
  <div class="grid two">
    <label>تلگرام<input dir="ltr" name="social_telegram" value="<?= Security::e($settings['social_telegram'] ?? '') ?>"></label>
    <label>اینستاگرام<input dir="ltr" name="social_instagram" value="<?= Security::e($settings['social_instagram'] ?? '') ?>"></label>
    <label>یوتیوب<input dir="ltr" name="social_youtube" value="<?= Security::e($settings['social_youtube'] ?? '') ?>"></label>
    <label>متن فوتر<input name="footer_text" value="<?= Security::e($settings['footer_text'] ?? '') ?>"></label>
  </div>

  <fieldset style="margin-top:1rem">
    <legend>زبان‌های فعال سایت</legend>
    <?php foreach ($all as $code => $label): ?>
      <label style="display:inline-block;margin:.5rem">
        <input type="checkbox" name="enabled_locales[]" value="<?= $code ?>" <?= in_array($code, $enabledLocales, true) ? 'checked' : '' ?>> <?= Security::e($label) ?>
      </label>
    <?php endforeach; ?>
  </fieldset>
  <label style="margin-top:.75rem">زبان پیش‌فرض
    <select name="default_locale">
      <?php foreach ($all as $code => $label): ?>
        <option value="<?= $code ?>" <?= $code === ($settings['default_locale'] ?? 'fa') ? 'selected' : '' ?>><?= Security::e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button type="submit" style="margin-top:1rem">ذخیره تنظیمات سایت</button>
</form>
