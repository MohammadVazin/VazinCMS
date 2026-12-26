<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$check = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$themeHead = (string) file_get_contents($root . '/extensions/themes/vazin-default/views/head.php');
$platformCss = (string) file_get_contents($root . '/public/assets/platform-1010.css');
foreach ([
    '<link rel="preload" href="/assets/Vazirmatn.woff2" as="font" type="font/woff2" crossorigin>',
    '/assets/platform-1010.css?v=',
    "ThemeManager::assetUrl('theme.css'))?>?v=1.1.1",
] as $needle) {
    $check(str_contains($themeHead, $needle), 'Active bundled theme omits required public UI asset: ' . $needle);
}
$check(
    strpos($themeHead, '/assets/theme-90.css') < strpos($themeHead, '/assets/platform-1010.css')
        && strpos($themeHead, '/assets/platform-1010.css') < strpos($themeHead, "ThemeManager::assetUrl('theme.css')"),
    'Active bundled theme must load the shared platform CSS after base styles and before theme overrides.'
);
foreach ([
    'font-family: "Vazirmatn"',
    'font-weight: 100 900',
    'font-display: swap',
    'button,',
    'select,',
    'textarea { font: inherit; }',
    'button:focus-visible',
    '.platform-shell',
] as $needle) {
    $check(str_contains($platformCss, $needle), 'Platform UI stylesheet is missing required contract: ' . $needle);
}

foreach (['vazin-default', 'vazin-editorial', 'vazin-storefront'] as $name) {
    $base = $root . '/extensions/themes/' . $name . '/views';
    $header = file_get_contents($base . '/head.php');
    $footer = file_get_contents($base . '/foot.php');
    foreach (['/assets/Vazirmatn.woff2', '/assets/theme-90.css', '/assets/platform-1010.css',
        'data-menu-toggle', 'data-theme-toggle', 'data-locale-switch', 'data-site-menu'] as $required) {
        $check(str_contains($header, $required), "$name missing $required");
    }
    $check(str_contains($footer, '/assets/theme-90.js'), "$name missing navigation script");
}
foreach (['cms-page', 'site-home', 'cms-archive', 'taxonomy-archive', 'shop', 'product-single', 'courses', 'course-single', 'search', 'not-found'] as $view) {
    $template = (string)file_get_contents($root . '/views/public/' . $view . '.php');
    $check(!str_contains($template, '<main'), 'Nested main in ' . $view);
    $check(!str_contains($template, 'style="'), 'Inline styles in ' . $view);
}
require_once $root . '/src/Security.php';
require_once $root . '/src/SiteLocale.php';
require_once $root . '/src/BlockEditor.php';

$render = static function(string $name, string $locale, array $settings = [], array $vars = []) use ($root): string {
    $publicLabels = \VazinCMS\SiteLocale::labels($locale);
    $catalog = \VazinCMS\SiteLocale::catalogLabels($locale);
    $localeQuery = '?ui_lang=' . $locale;
    $siteName = 'Sample <Site>';
    $page = $vars['page'] ?? null;
    extract($vars, EXTR_SKIP);
    ob_start();
    include $root . '/views/public/' . $name . '.php';
    return (string)ob_get_clean();
};
foreach (['fa', 'en', 'ar', 'ru'] as $locale) {
    $home = $render('site-home', $locale);
    $check(str_contains($home, 'Sample &lt;Site&gt;') && substr_count($home, '<h1>') === 1, 'home identity');
    $check(str_contains($home, 'href="/'.$locale.'/archive"') && str_contains($home, 'href="/'.$locale.'/search"'), 'fresh install links');
    $check(!str_contains($home, '/page/contact') && !str_contains($home, '/page/about'), 'links to unpublished pages');
    $safe = $render('site-home', $locale, [
        'primary_cta_url' => '//example.invalid', 'secondary_cta_url' => 'javascript:noop()',
        'features_json' => '[null,{},[[0],"bad"]]', 'hero_title.'.$locale => 'Owner & heading',
    ]);
    $check(!str_contains($safe, 'example.invalid') && !str_contains($safe, 'javascript:') && !str_contains($safe, 'feature-grid'), 'invalid home data');
    $check(str_contains($safe, '<h1>Owner &amp; heading</h1>'), 'localized heading');
    $notFound = $render('not-found', $locale);
    $check(str_contains($notFound, 'href="/'.$locale.'"') && str_contains($notFound, 'dir="ltr">404'), 'recovery links');
    $locked = $render('cms-page', $locale, [], ['page'=>['title'=>'Article','body'=>'NONPUBLIC_TEXT'], 'passwordRequired'=>true]);
    $check(!str_contains($locked, 'NONPUBLIC_TEXT') && str_contains($locked, 'name="post_password"'), 'locked article');
    $emptyShop = $render('shop', $locale, [], ['products'=>[]]);
    $check(str_contains($emptyShop, \VazinCMS\SiteLocale::catalogLabels($locale)['noProducts']), 'empty catalog');
}
$examples = [
    'editorialHome' => true,
    'latestPosts' => [['slug' => 'river', 'title' => 'Town & river']],
];
$market = ['shopPreview' => [[
    'slug' => 'print', 'title' => 'Ink & paper', 'image_url' => '/uploads/'.str_repeat('c',32).'.webp',
    'price' => '7.50', 'currency' => 'USD', 'is_digital' => false, 'stock' => 3,
]]];
$coverPage = ['title' => 'Cover', 'body' => '', 'featured_image' => '/uploads/'.str_repeat('d',32).'.webp'];
foreach (['fa', 'en', 'ar', 'ru'] as $locale) {
    $editorial = $render('site-home', $locale, [], $examples);
    $check(!str_contains($editorial, 'class="vz-art"')
        && substr_count($editorial, 'Town &amp; river') === 1
        && str_contains($editorial, 'href="/'.$locale.'/page/river"'), 'live headlines');
    $shop = $render('site-home', $locale, [], $market);
    $check(!str_contains($shop, 'class="vz-art"') && str_contains($shop, 'loading="eager"')
        && substr_count($shop, 'Ink &amp; paper') === 1 && str_contains($shop, '7.50 USD')
        && str_contains($shop, 'href="/shop/print?ui_lang='.$locale.'"'), 'live storefront');
    foreach ([[$examples, 'Town &amp; river'], [$market, 'Ink &amp; paper']] as [$fixture, $linkText]) {
        $covered = $render('site-home', $locale, [], $fixture + ['page' => $coverPage]);
        $check(str_contains($covered, 'class="vz-cover"') && substr_count($covered, $linkText) === 1
            && strpos($covered, $linkText) > strpos($covered, 'class="vz-cover"'), 'owner cover before links');
    }
    $empty = $render('site-home', $locale, [], ['editorialHome' => true, 'shopPreview' => []]);
    $check(str_contains($empty, 'class="vz-art"') && !str_contains($empty, 'vz-headlines')
        && !str_contains($empty, 'vz-shop-preview'), 'no empty panels');
}
$paragraph = \VazinCMS\BlockEditor::encode(['schema'=>1,'blocks'=>[
    ['type'=>'paragraph','data'=>['text'=>'Only in blocks']],
]]);
$check(str_contains($render('site-home', 'en', [], ['page'=>['title'=>'Story','body'=>'','block_document'=>$paragraph]]), 'Only in blocks'), 'paragraph-only homepage content');
$columns = ['schema'=>1, 'blocks'=>[['type'=>'columns', 'data'=>['columns'=>[
    ['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Right column']]]],
    ['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Left column']]]],
]]]]];
$html = $render('site-home', 'en', [], ['page'=>[
    'title'=>'Our story', 'body'=>'Legacy fallback', 'featured_image'=>'/uploads/'.str_repeat('c',32).'.webp',
    'block_document'=>\VazinCMS\BlockEditor::encode($columns),
]]);
$check(str_contains($html, 'Right column') && str_contains($html, 'Left column') && !str_contains($html, 'Legacy fallback'), 'home columns');
$check(str_contains($html, 'id="home-content"') && str_contains($html, 'class="vz-cover"'), 'home cover and content');
$check(\VazinCMS\SiteLocale::amount(25.50) === '25.50' && \VazinCMS\SiteLocale::amount(2500) === '2,500', 'fractional prices');
echo "Public theme UI contract: OK\n";
