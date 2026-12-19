<?php
declare(strict_types=1);
use VazinCMS\Security;

$workspacePath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/admin'), PHP_URL_PATH) ?: '/admin');
$workspaceType = in_array((string)($_GET['type']??'all'),['page','post'],true)?(string)$_GET['type']:'all';
$workspaceAdmin = in_array((string)($currentUser['role'] ?? ''), ['owner','admin'], true);
$scopedMenu = \VazinCMS\SiteScopedRuntimePolicy::scopedMode(\VazinCMS\Database::connection());
if (!$scopedMenu && ($currentUser['role'] ?? '') === 'owner') {
    $registeredPaths = array_column($moduleNavigation, 'path');
    foreach (['/admin/content-migration'=>'انتقال محتوا', '/admin/seo'=>'سئو و اخطارها'] as $path=>$label) {
        if (!in_array($path, $registeredPaths, true)) $moduleNavigation[] = compact('path','label');
    }
}
$editorialRole = '';
if (is_array($currentUser) && class_exists(\VazinCMS\RoleManager::class)) {
    try { $editorialRole = \VazinCMS\RoleManager::effectiveRole(\VazinCMS\Database::connection(), $currentUser); } catch (\Throwable) {}
}
// Only carry harmless editor context between language choices. Never replay a form action.
$languagePath = preg_match('#^/admin(?:/[a-z0-9_-]+)*$#D', $workspacePath) ? $workspacePath : '/admin';
$languageQuery = [];
foreach (['type','edit','locale','page','page_id','template','tab','status','filter'] as $key) {
    if (isset($_GET[$key]) && is_string($_GET[$key]) && preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $_GET[$key])) {
        $languageQuery[$key] = $_GET[$key];
    }
}
$searchAliases = [
    '/admin/backup' => 'بکاپ بک آپ پشتیبان بازگردانی بازیابی backup restore',
    '/admin/updates' => 'آپدیت بروزرسانی به‌روزرسانی ارتقا نسخه update upgrade',
    '/admin/site-health' => 'سلامت کش cache health',
    '/admin/marketplace' => 'بازار قالب افزونه theme plugin marketplace',
    '/admin/content-migration' => 'وردپرس انتقال مهاجرت درون‌ریزی import wordpress wxr',
    '/admin/seo' => 'سئو انتشار seo',
];
$workspaceMenu = $workspaceAdmin ? [
    'فضای کار' => [
        ['/admin', 'پیشخوان', '◫'],
        ...(($currentUser['role'] ?? '') === 'owner' && ($scopedMenu || \VazinCMS\CoreUpdateBridge::configured())
            ? [['/admin/updates', 'به‌روزرسانی هسته', '↻']] : []),
        ['/admin/site-health', 'سلامت سایت و کش', '⚡'],
    ],
    'محتوا و رسانه' => [
        ['/admin/pages?type=all', 'همه محتوا', '☰'],
        ['/admin/pages?type=page', 'صفحه‌ها', '▤'],
        ['/admin/pages?type=post', 'نوشته‌ها', '▤'],
        ['/admin/taxonomies', 'دسته‌بندی‌ها و برچسب‌ها', '🏷'],
        ['/admin/content-types', 'انواع محتوا و فیلدها', '⊞'],
        ['/admin/media', 'کتابخانه رسانه', '▧'],
        ['/admin/revisions', 'تاریخچه و نسخه‌ها', '◷'],
    ],
    'ظاهر و صفحه‌ساز' => [
        ['/admin/customizer', 'سفارشی‌ساز زنده ظاهر', '🎨'],
        ['/admin/menus', 'فهرست‌ها و منوها', '☷'],
        ['/admin/widgets', 'ابزارک‌ها و سایدبارها', '◫'],
        ['/admin/design', 'طراحی سایت', '◧'],
        ['/admin/template-builder', 'قالب‌ساز', '▦'],
        ['/admin/layouts', 'طراحی صفحه و آرشیو', '▤'],
    ],
    'افزونه‌ها، سئو و ابزارها' => [
        ['/admin/marketplace', 'مارکت‌پلیس افزونه‌ها', '✦'],
        ['/admin/extensions', 'قالب‌ها و ماژول‌ها', '◇'],
        ['/admin/blueprints', 'کیت‌های آماده سایت', '★'],
        ['/admin/redirects', 'تغییرمسیرها (301/302)', '↪'],
        ['/admin/users', 'کاربران و نقش‌ها', '👤'],
        ...($scopedMenu ? [['/admin/roles', 'نقش‌ها و دسترسی', '◈'], ['/admin/profile', 'نمایه من', '◎']] : []),
        ['/admin/webhooks', 'وب‌هوک‌ها و اتوماسیون', '⇄'],
        ['/admin/backup', 'پشتیبان‌گیری، بازیابی و ارتقا', '⬇'],
        ['/admin/settings', 'تنظیمات', '⚙'],
    ],
] : (in_array($editorialRole, ['editor','author','contributor'], true) ? [
    'تحریریه و محتوا' => [
        ['/admin', 'پیشخوان', '◫'],
        ['/admin/pages?type=post', 'نوشته‌ها', '▤'],
        ['/admin/taxonomies', 'دسته‌بندی‌ها و برچسب‌ها', '🏷'],
        ['/admin/media', 'کتابخانه رسانه', '▧'],
    ],
] : ((string)($currentUser['role'] ?? '') === 'support' ? [
    'فضای کار' => [['/admin', 'پیشخوان پشتیبانی', '◫']],
] : []));
?>
<aside class="cms-sidebar" id="admin-navigation" aria-label="ناوبری مدیریت">
  <div class="cms-sidebar-top">
    <a href="/admin" class="cms-sidebar-brand" aria-label="پیشخوان VazinCMS">
      <span class="cms-brand-mark" aria-hidden="true">V</span>
      <span class="cms-brand-wordmark"><strong>Vazin<span>CMS</span></strong><small>CONTENT MANAGEMENT</small></span>
    </a>
    <button type="button" class="cms-sidebar-close" data-cms-nav-close aria-label="بستن منوی مدیریت">×</button>
  </div>
  <div class="cms-site-selector" role="group" aria-label="سایت جاری">
    <span class="cms-site-avatar" aria-hidden="true"><?= Security::e(mb_substr((string)$customerBrand,0,1)) ?></span>
    <span class="cms-site-selector-name"><small>سایت جاری</small><strong><?= \VazinCMS\UiLocale::protect(Security::e((string)$customerBrand)) ?></strong></span>
    <span class="cms-site-current-label" aria-label="مدیریت چندسایتی در انتظار تأیید">فعال</span>
  </div>
  <div class="cms-sidebar-scroll">
    <label class="cms-menu-search">
      <span class="cms-menu-search-icon" aria-hidden="true">⌕</span>
      <span class="sr-only">جست‌وجو در منوهای مدیریت</span>
      <input type="search" placeholder="جست‌وجو در منوها…" data-cms-menu-search autocomplete="off">
      <kbd>/</kbd>
    </label>
    <nav class="cms-sidebar-nav" aria-label="بخش‌های مدیریت">
      <?php foreach ($workspaceMenu as $groupTitle => $items): ?>
      <section class="cms-nav-group" aria-label="<?= Security::e($groupTitle) ?>">
        <h2><?= Security::e($groupTitle) ?></h2>
        <?php foreach ($items as [$url, $label, $glyph]):
          $target = (string)parse_url($url, PHP_URL_PATH);
          if ($scopedMenu && \VazinCMS\SiteScopedAdminSurfaceGate::ownerTool($target)
              && ($currentUser['role'] ?? '') !== 'owner') continue;
          $isActive = $workspacePath === $target
            && ($target !== '/admin/pages' || (str_contains($url,'type='.$workspaceType)));
        ?>
          <a class="cms-nav-link <?= $isActive ? 'is-current' : '' ?>" href="<?= Security::e($url) ?>" data-search-terms="<?= \VazinCMS\UiLocale::protect(Security::e($searchAliases[$target] ?? '')) ?>" <?= $isActive ? 'aria-current="page"' : '' ?>>
            <span class="cms-nav-glyph" aria-hidden="true"><?= Security::e($glyph) ?></span><span><?= Security::e($label) ?></span>
            <?php if ($isActive): ?><span class="cms-current-marker" aria-hidden="true"></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </section>
      <?php endforeach; ?>
      <?php if ($workspaceAdmin && is_array($moduleNavigation) && $moduleNavigation): ?>
      <section class="cms-nav-group" aria-label="ابزارهای افزونه">
        <h2>ابزارهای افزونه</h2>
        <?php foreach ($moduleNavigation as $moduleItem):
          $modulePath = (string)($moduleItem['path'] ?? '');
          if ($scopedMenu && \VazinCMS\SiteScopedAdminSurfaceGate::ownerTool($modulePath)
              && ($currentUser['role'] ?? '') !== 'owner') continue;
          if (!preg_match('#^/admin/[a-z0-9/_?=&-]+$#D', $modulePath) || str_contains($modulePath, '..')) continue;
        ?>
        <a class="cms-nav-link <?= $workspacePath === parse_url($modulePath,PHP_URL_PATH) ? 'is-current' : '' ?>" href="<?= Security::e($modulePath) ?>" data-search-terms="<?= \VazinCMS\UiLocale::protect(Security::e($searchAliases[$modulePath] ?? '')) ?>">
          <span class="cms-nav-glyph" aria-hidden="true">◇</span><span><?= Security::e(\VazinCMS\UiLocale::t((string)($moduleItem['label'] ?? 'افزونه'))) ?></span>
        </a>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>
    </nav>
    <p class="cms-no-menu-results" data-cms-menu-empty hidden>موردی پیدا نشد.</p>
  </div>
  <div class="cms-sidebar-footer">
    <nav class="cms-languages" aria-label="زبان پیشخوان">
      <?php foreach (\VazinCMS\UiLocale::supported() as $code => $languageName): ?>
        <a lang="<?= $code ?>" dir="<?= in_array($code, ['fa','ar'], true) ? 'rtl' : 'ltr' ?>"
           href="<?= Security::e($languagePath . '?' . http_build_query(['ui_lang'=>$code] + $languageQuery)) ?>"
           <?= $code === \VazinCMS\UiLocale::locale() ? 'aria-current="true"' : '' ?>><?= \VazinCMS\UiLocale::protect(Security::e($languageName)) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="cms-sidebar-release"><span class="cms-release-dot" aria-hidden="true"></span><span>نسل ۱۲ هسته ماژولار</span><small><bdi dir="ltr"><?= Security::e((string)$appVersion) ?></bdi></small></div>
    <a class="cms-external-link" href="/" target="_blank" rel="noopener noreferrer">مشاهده سایت <span aria-hidden="true">↗</span></a>
  </div>
</aside>
<button class="cms-sidebar-scrim" type="button" data-cms-nav-scrim aria-label="بستن منوی مدیریت" hidden></button>
