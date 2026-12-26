<?php
declare(strict_types=1);

use VazinCMS\{Database, InstallationDatabase, PostMetaService, SiteAppearanceSettings, SiteCanvas, SiteContext, SiteDesign, SiteScopedContentRepository, SiteScopedContentWriter, SiteTemplateBuilder, TaxonomyService, WidgetService};

if (PHP_SAPI !== 'cli') exit(1);

$dir = sys_get_temp_dir() . '/cms-appearance-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create test storage');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('VAZINCMS_STORAGE_PATH=' . $dir);
putenv('VAZINCMS_EXTENSIONS_PATH=' . $dir);
putenv('VAZINCMS_UPLOADS_PATH=' . $dir);
putenv('EXTERNAL_DELIVERY_ENABLED=false');
putenv('APP_KEY=' . bin2hex(random_bytes(32)));
require dirname(__DIR__) . '/src/bootstrap.php';

$check = static function (bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException('Appearance contract failed: ' . $reason);
};

try {
    InstallationDatabase::initialize('Test Owner', 'owner@example.test', bin2hex(random_bytes(20)), [
        'name' => 'Site under test', 'host' => 'appearance.example.test', 'locale' => 'en',
    ]);
    $db = Database::connection();
    $site = SiteContext::resolve($db, 'appearance.example.test');
    $id = (int) $site['id'];
    $owner = (int) $db->query("SELECT id FROM users WHERE role='owner'")->fetchColumn();
    $design = new SiteDesign($db, $id);
    $before = $design->read($owner);
    $values = SiteDesign::presets()['editorial']['values'];
    $design->save($owner, $values, $before['version']);
    $check($design->publicState()['values'] === $values, 'saved colors');
    $templates = new SiteTemplateBuilder($db, $id);
    $templates->activate($owner, 'editorial', $templates->read($owner)['version']);
    $check($templates->publicState()['template_key'] === 'editorial', 'active template');
    $canvas = new SiteCanvas($db, $id);
    $canvas->save($owner, $canvas->read($owner)['version'], 'editorial', 'page', SiteCanvas::defaults('page'));
    $check($canvas->publicLayout('editorial', 'page') !== null, 'active page layout');

    $settings = new SiteScopedContentRepository($db, $id);
    $initial = $settings->settingsMap();
    $check($initial['default_locale'] === 'en' &&
        json_decode($initial['enabled_locales'], true, 8, JSON_THROW_ON_ERROR) === ['en'], 'initial site language');
    (new SiteScopedContentWriter($db, $id))->saveSettings($owner, ['site_name' => 'Test Identity']);
    $check($settings->settingsMap()['site_name'] === 'Test Identity', 'saved branding');
    $check(WidgetService::publicAreas($db, $id, 'en', 'page_sidebar') === [], 'empty installation');
    $widget = WidgetService::save($db, $id, ['locale' => 'en', 'area_key' => 'announcement_bar',
        'widget_type' => 'text_box', 'text' => '<em>Announcement</em>', 'cta_url' => '//example.test']);
    $areas = WidgetService::publicAreas($db, $id, 'en', 'page_sidebar');
    $check(str_contains($areas['announcement_bar'], '&lt;em&gt;Announcement&lt;/em&gt;'), 'escaped text');
    $check(!str_contains($areas['announcement_bar'], 'href='), 'unsafe link suppressed');
    $check(WidgetService::publicAreas($db, $id, 'fa', 'page_sidebar') === [], 'language scope');
    $check(WidgetService::publicAreas($db, $id + 1, 'en', 'page_sidebar') === [], 'site scope');
    try {
        WidgetService::delete($db, $id + 1, $widget);
        throw new RuntimeException('Another site could delete a widget');
    } catch (InvalidArgumentException) {
        $check(count(WidgetService::listAll($db, $id)) === 1, 'foreign delete');
    }
    WidgetService::delete($db, $id, $widget);
    $check(WidgetService::publicAreas($db, $id, 'en', 'page_sidebar') === [], 'owner delete');

    $term = TaxonomyService::saveTerm($db, $id, ['name' => 'Updates', 'slug' => 'updates',
        'taxonomy_key' => 'category', 'locale' => 'en']);
    $termId = (int) $term['id'];
    $db->exec("INSERT INTO cms_pages(site_id, locale, slug, title, body, content_type, status, editorial_state)
        VALUES(1, 'en', 'post-test', 'Post test', 'Post body', 'post', 'published', 'published')");
    $postId = (int) $db->lastInsertId();
    TaxonomyService::syncObjectTerms($db, $id, 'page', $postId, 'category', [$termId]);
    WidgetService::save($db, $id, ['locale' => 'en', 'area_key' => 'blog_sidebar', 'widget_type' => 'recent_posts']);
    $archive = static fn() => TaxonomyService::publishedPagesForTerm($db, $id, $termId, 'en');
    $recent = static fn() => WidgetService::publicAreas($db, $id, 'en', 'blog_sidebar')['blog_sidebar'] ?? '';
    $check(count($archive()) === 1 && str_contains($recent(), 'Post test'), 'public archive and recent posts');
    $feed = static fn() => \VazinCMS\FeedService::recentPosts($db, $id, 'en');
    $check(count($feed()) === 1, 'published article missing in feeds');
    $check($canvas->archive('en')['total'] === 1 && count($settings->latestPosts('en')) === 1, 'public posts list');
    foreach ([['editorial_state' => 'private'], ['editorial_state' => 'published', 'post_password' => 'restricted']] as $meta) {
        PostMetaService::save($db, $id, $postId, $meta);
        $check($feed() === [], 'restricted article in feeds');
        $hidden = $canvas->archive('en');
        $check($hidden['total'] === 0 && $hidden['items'] === [] && $settings->latestPosts('en') === [], 'hidden home and paged archive');
        $check($archive() === [] && !str_contains($recent(), 'Post test'), 'hidden archive and recent posts');
    }

    // Test a legacy global key occupied by a different site independently of the single-site trigger.
    $foreign = new PDO('sqlite::memory:');
    $foreign->exec("CREATE TABLE cms_settings(site_id INTEGER,setting_key TEXT PRIMARY KEY,setting_value TEXT,updated_at TEXT)");
    $foreign->exec("INSERT INTO cms_settings(site_id,setting_key,setting_value) VALUES(2,'unowned_test','unchanged')");
    try {
        SiteAppearanceSettings::write($foreign, $id, 'unowned_test', 'changed');
        throw new RuntimeException('Unowned setting collision was accepted');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'tenant_setting_conflict', 'foreign setting conflict');
    }
    $check($foreign->query("SELECT setting_value FROM cms_settings WHERE setting_key='unowned_test'")->fetchColumn() === 'unchanged', 'owner isolation');
    $check(\VazinCMS\SiteScopedAdminSurfaceGate::standaloneOwner($db, $id, $owner), 'owner of single site');
    $db->exec("INSERT INTO cms_sites (site_key,name) VALUES ('secondary', 'Second site')");
    $check(!\VazinCMS\SiteScopedAdminSurfaceGate::standaloneOwner($db, $id, $owner), 'second site closes owner tools');
    echo "STANDALONE_APPEARANCE_CONTRACT=PASS\n";
} finally {
    Database::reset();
    foreach (new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    ) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($dir);
}
