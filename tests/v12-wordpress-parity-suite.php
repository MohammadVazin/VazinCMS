<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$tmpDir = sys_get_temp_dir() . '/vazin-v12-parity-' . bin2hex(random_bytes(4));
@mkdir($tmpDir . '/storage', 0775, true);
@mkdir($tmpDir . '/uploads', 0775, true);
@mkdir($tmpDir . '/cache', 0775, true);
@mkdir($tmpDir . '/extensions/modules', 0775, true);
@mkdir($tmpDir . '/extensions/themes', 0775, true);

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=' . $tmpDir . '/storage/v12.sqlite');
putenv('VAZINCMS_STORAGE_PATH=' . $tmpDir . '/storage');
putenv('VAZINCMS_UPLOADS_PATH=' . $tmpDir . '/uploads');
putenv('VAZINCMS_CACHE_PATH=' . $tmpDir . '/cache');
putenv('APP_KEY=' . str_repeat('a', 64));
putenv('CMS_OWNER_NAME=V12 Owner');
putenv('CMS_OWNER_EMAIL=owner@v12.test');
putenv('CMS_OWNER_PASSWORD=StrongPassword1234!');

ob_start();
require $root . '/scripts/automated-install.php';
ob_end_clean();

use VazinCMS\{
    BlockEditor,
    BlockPatternRegistry,
    Database,
    ExtensionManager,
    ExtensionRuntime,
    FeedService,
    MenuService,
    ModuleDatabase,
    OEmbedService,
    PortableBackupService,
    PostMetaService,
    PublicationScheduler,
    RoleManager,
    ShortcodeRegistry,
    SitemapService,
    TaxonomyService,
    Version,
    WidgetService
};

$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('V12_PARITY_FAIL: ' . $label);
    }
    $checks++;
};

$pdo = Database::connection();
$restoreFile = $tmpDir . '/storage/portable-restore.sqlite';
$pdo->exec('VACUUM INTO ' . $pdo->quote($restoreFile));
$assert(Version::current() === '12.0.3', 'version_12_0_3');

// 1. Verify all 10 Schema v2 modules auto-discovered & active on fresh install
ExtensionManager::reset();
ExtensionManager::synchronize();
ExtensionRuntime::reset();
ExtensionRuntime::ensureBooted();
$activeKeys = array_column(ExtensionManager::activeModules(), 'extension_key');
foreach ([
    'vazin-commerce', 'vazin-lms', 'vazin-booking', 'vazin-forms',
    'vazin-comments', 'vazin-analytics', 'vazin-memberships',
    'vazin-kb', 'vazin-sliders', 'vazin-campaigns',
] as $modKey) {
    $assert(in_array($modKey, $activeKeys, true), 'module_active_' . $modKey);
}
$assert(count($activeKeys) >= 12, 'active_modules_count');

// 2. Block Studio v12 (27 blocks, TOC auto-anchoring, Table, Tabs, Quote, Video oEmbed, Shortcodes & Patterns)
$assert(count(BlockEditor::supportedTypes()) >= 27, '27_core_blocks_supported');
$patterns = BlockPatternRegistry::all();
$assert(count($patterns) >= 4, 'block_patterns_available');

$doc = [
    'schema' => 1,
    'blocks' => [
        ['type' => 'toc', 'data' => ['title' => 'فهرست مطالب مقاله']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'بخش اول معرفی']],
        ['type' => 'quote', 'data' => ['text' => 'سادگی اوج ظرافت است <script>bad</script>', 'cite' => 'داوینچی']],
        ['type' => 'table', 'data' => ['csv' => "امکانات | وضعیت\nسئو | بومی"]],
        ['type' => 'video', 'data' => ['url' => 'https://www.aparat.com/v/abcd12', 'caption' => 'ویدیوی آموزشی']],
        ['type' => 'tabs', 'data' => ['items' => [['title' => 'تب ۱', 'content' => 'محتوای اول']]]],
        ['type' => 'divider', 'data' => []],
        ['type' => 'spacer', 'data' => ['height' => 40]],
    ],
];
$encoded = BlockEditor::encode($doc);
$assert(BlockEditor::hasStructuredBlocks($doc), 'structured_blocks_detected');
$html = BlockEditor::render(BlockEditor::decode($encoded));
$assert(str_contains($html, 'class="cms-toc"') && str_contains($html, 'href="#sec-2"') && str_contains($html, 'id="sec-2"'), 'toc_auto_anchor_links');
$assert(str_contains($html, 'cms-data-table') && str_contains($html, '<th>امکانات</th>'), 'table_block_rendered');
$assert(str_contains($html, 'aparat.com/video/video/embed/videohash/abcd12'), 'aparat_oembed_rendered');
$assert(!str_contains($html, '<script>bad</script>'), 'quote_xss_escaped');

// YouTube privacy-enhanced oEmbed
$yt = OEmbedService::render('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
$assert(str_contains($yt, 'youtube-nocookie.com/embed/dQw4w9WgXcQ'), 'youtube_nocookie_oembed');

// 3. Taxonomies (Hierarchical Categories, Inline Tags & Custom Taxonomies)
$parentCat = TaxonomyService::saveTerm($pdo, 1, ['taxonomy_key' => 'category', 'locale' => 'fa', 'name' => 'فناوری', 'slug' => 'tech']);
$childCat = TaxonomyService::saveTerm($pdo, 1, ['taxonomy_key' => 'category', 'locale' => 'fa', 'name' => 'هوش مصنوعی', 'slug' => 'ai', 'parent_id' => (int) $parentCat['id']]);
$assert((int) $childCat['parent_id'] === (int) $parentCat['id'], 'hierarchical_category_parent');

TaxonomyService::saveCustomTaxonomy($pdo, 1, 'brand', 'برندها', true, ['product']);
$allTax = TaxonomyService::allTaxonomies($pdo, 1);
$assert(isset($allTax['brand']), 'custom_taxonomy_registered');

$pdo->prepare("INSERT INTO cms_pages(site_id, slug, locale, title, body, status, is_home, content_type, block_schema_version, block_document) VALUES(1, 'ai-guide', 'fa', 'راهنمای هوش مصنوعی', 'متن کامل مقاله', 'published', 0, 'post', 1, :bdoc)")->execute(['bdoc' => $encoded]);
$postId = (int) $pdo->lastInsertId();
TaxonomyService::syncObjectTerms($pdo, 1, 'page', $postId, 'category', [(int) $childCat['id']]);
TaxonomyService::syncInlineTags($pdo, 1, 'page', $postId, 'fa', 'یادگیری ماشین، شبکه عصبی, LLM');
$postTags = TaxonomyService::objectTerms($pdo, 1, 'page', $postId, 'tag');
$assert(count($postTags) === 3, 'inline_tags_auto_created_and_synced');
$termPosts = TaxonomyService::publishedPagesForTerm($pdo, 1, (int) $childCat['id'], 'fa');
$assert(count($termPosts) === 1 && $termPosts[0]['slug'] === 'ai-guide', 'published_pages_for_term');

// 4. Hierarchical Multi-Location Menus & Dynamic Widgets
$rootMenuId = MenuService::saveItem($pdo, ['locale' => 'fa', 'location' => 'header', 'label' => 'محصولات', 'url' => '/shop', 'position' => 1], 1);
$subMenuId = MenuService::saveItem($pdo, ['locale' => 'fa', 'location' => 'header', 'parent_id' => $rootMenuId, 'label' => 'افزونه‌ها', 'url' => '/extensions', 'position' => 2], 1);
$tree = MenuService::tree($pdo, 'fa', 'header', 1);
$foundNested = false;
foreach ($tree as $node) {
    if ((int) $node['id'] === $rootMenuId && count($node['children']) === 1 && (int) $node['children'][0]['id'] === $subMenuId) {
        $foundNested = true;
    }
}
$assert($foundNested, 'hierarchical_menu_tree_built');

WidgetService::save($pdo, 1, ['area_key' => 'blog_sidebar', 'widget_type' => 'recent_posts', 'locale' => 'fa', 'title' => 'تازه‌ترین مطالب']);
WidgetService::save($pdo, 1, ['area_key' => 'blog_sidebar', 'widget_type' => 'categories', 'locale' => 'fa', 'title' => 'دسته‌ها']);
$sidebarHtml = WidgetService::renderArea($pdo, 1, 'blog_sidebar', 'fa');
$assert(str_contains($sidebarHtml, 'راهنمای هوش مصنوعی') && str_contains($sidebarHtml, 'هوش مصنوعی'), 'dynamic_widgets_rendered');

// 5. Shortcodes, RSS 2.0, JSON Feed & Sitemap
$scHtml = ShortcodeRegistry::process('شروع [recent_posts count="2" locale="fa"] پایان', 'fa');
$assert(str_contains($scHtml, 'راهنمای هوش مصنوعی'), 'shortcode_recent_posts_rendered');

$rss = FeedService::renderRss($pdo, 1, 'Vazin Test', 'https://example.test', 'fa');
$jsonFeed = FeedService::renderJsonFeed($pdo, 1, 'Vazin Test', 'https://example.test', 'fa');
$sitemap = SitemapService::renderXml($pdo, 1, 'https://example.test');
$assert(str_contains($rss, '<rss version="2.0"') && str_contains($rss, 'ai-guide'), 'rss_feed_valid');
$assert(str_contains($jsonFeed, 'jsonfeed.org/version/1.1') && str_contains($jsonFeed, 'ai-guide'), 'json_feed_valid');
$assert(str_contains($sitemap, 'https://example.test/fa/category/ai'), 'sitemap_includes_categories');

// 6. RBAC Roles, Password-Protected Content & Scheduled Auto-Publishing
$pdo->prepare("INSERT INTO users(name, email, password_hash, role, status) VALUES('Author User', 'author@v12.test', :h, 'support', 'active')")->execute(['h' => password_hash('Password123456!', PASSWORD_DEFAULT)]);
$authorId = (int) $pdo->lastInsertId();
RoleManager::saveProfile($pdo, $authorId, 'author', 'نویسنده ارشد تکنولوژی');
$authorUser = ['id' => $authorId, 'role' => 'support'];
$assert(RoleManager::effectiveRole($pdo, $authorUser) === 'author', 'effective_editorial_role_author');
$assert(RoleManager::can($pdo, $authorUser, 'publish_posts') && !RoleManager::can($pdo, $authorUser, 'manage_options'), 'author_capabilities_enforced');

PostMetaService::save($pdo, 1, $postId, ['editorial_state' => 'published', 'post_password' => 'SecretPass99', 'excerpt' => 'چکیده آزمایشی']);
$assert(!PostMetaService::verifyPassword($pdo, 1, $postId, 'wrong') && PostMetaService::verifyPassword($pdo, 1, $postId, 'SecretPass99'), 'post_password_gate_verified');

// Scheduled post due in past auto-publishes
$pastUtc = gmdate('Y-m-d H:i:s', time() - 120);
$pdo->prepare("INSERT INTO cms_pages(site_id, slug, locale, title, body, status, is_home, content_type, published_at, block_schema_version, block_document) VALUES(1, 'scheduled-news', 'fa', 'خبر زمان‌بندی‌شده', 'متن خبر', 'draft', 0, 'post', :pub, 1, '')")->execute(['pub' => $pastUtc]);
$schedId = (int) $pdo->lastInsertId();
PostMetaService::save($pdo, 1, $schedId, ['editorial_state' => 'scheduled']);
$publishedDue = PublicationScheduler::publishDue($pdo);
$assert($publishedDue === 1, 'scheduled_post_auto_published');
$newStatus = (string) $pdo->query("SELECT status FROM cms_pages WHERE id = {$schedId}")->fetchColumn();
$assert($newStatus === 'published', 'scheduled_post_flipped_to_published');

// 7. New Schema v2 Modules: Knowledge Base, Sliders & Campaigns + Single Product/Course Slugs
$kbSvc = new \VazinCMS\Modules\Kb\KbService(new ModuleDatabase($pdo, 'vazin-kb', 1));
$kbArt = $kbSvc->createArticle(['title' => 'نحوه اتصال دامنه', 'slug' => 'connect-domain', 'category_name' => 'دامنه', 'body' => 'رکورد A را تنظیم کنید.']);
$kbSvc->voteHelpful((int) $kbArt['id'], true);
$assert(($kbSvc->findBySlug('connect-domain')['helpful_yes'] ?? 0) == 1, 'kb_article_and_vote');

$sliderSvc = new \VazinCMS\Modules\Sliders\SliderService(new ModuleDatabase($pdo, 'vazin-sliders', 1));
$sliderSvc->addSlide(['slider_key' => 'home-hero', 'badge' => 'جدید', 'title' => 'نسل ۱۲ وزین', 'cta_url' => '/shop']);
$assert(str_contains(\VazinCMS\BlockRegistry::render('vazin-sliders/carousel', ['slider_key' => 'home-hero']), 'نسل ۱۲ وزین'), 'slider_carousel_block');

$campSvc = new \VazinCMS\Modules\Campaigns\CampaignService(new ModuleDatabase($pdo, 'vazin-campaigns', 1));
$campSvc->createCampaign(['campaign_key' => 'spring', 'title' => 'جشنواره بهاره', 'coupon_code' => 'SPRING30']);
$assert(str_contains(\VazinCMS\BlockRegistry::render('vazin-campaigns/countdown', ['campaign_key' => 'spring']), 'SPRING30'), 'campaign_countdown_block');

// 8. Portable Backup Export & Import Roundtrip
$sourceRedirect = new \VazinCMS\SiteScopedContentRepository($pdo, 1);
$sourceOwner = (int) $pdo->query("SELECT id FROM users WHERE role = 'owner' LIMIT 1")->fetchColumn();
$pdo->prepare("INSERT OR IGNORE INTO cms_site_memberships(site_id, user_id, site_role) VALUES(1, ?, 'owner')")
    ->execute([$sourceOwner]);
$sourceRedirect->saveRedirect($sourceOwner, '/old-guide', '/fa/page/ai-guide', 301);
(new \VazinCMS\SiteScopedContentWriter($pdo, 1))->saveSettings($sourceOwner, ['site_tagline' => 'Portable site tagline']);
$pdo->prepare("INSERT INTO cms_settings(site_id, setting_key, setting_value) VALUES(1, 'fixture_password', 'never-portable')")
    ->execute();
$bundle = PortableBackupService::exportBundle($pdo, 1);
$assert(($bundle['format'] ?? '') === 'vazincms-portable-backup/v1' && count($bundle['pages']) >= 2, 'portable_backup_export');
$assert(!isset($bundle['settings']['fixture_password']), 'portable_settings_exclude_sensitive_keys');
$restore = new PDO('sqlite:' . $restoreFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$restore->exec('PRAGMA foreign_keys=ON');
$restoreOwner = (int) $restore->query("SELECT id FROM users WHERE role = 'owner' LIMIT 1")->fetchColumn();
if (\VazinCMS\SiteScopeMode::active($restore)) {
    $restore->prepare("INSERT OR IGNORE INTO cms_site_memberships(site_id, user_id, site_role) VALUES(1, ?, 'owner')")
        ->execute([$restoreOwner]);
}
MenuService::saveItem($restore, ['label' => 'Existing item', 'url' => '/existing', 'locale' => 'en'], 1);
TaxonomyService::saveTerm($restore, 1, ['taxonomy_key' => 'category', 'name' => 'Existing category']);
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
$restored = PortableBackupService::importBundle($restore, 1, json_encode($bundle, $jsonFlags | JSON_PRETTY_PRINT), $restoreOwner);
$assert($restored['pages'] >= 2 && $restored['menus'] >= 2 && $restored['widgets'] >= 1 && $restored['tags'] >= 3, 'portable_content_sections_restored');
$restoredPost = $restore->query("SELECT id, status FROM cms_pages WHERE slug = 'ai-guide'")->fetch(PDO::FETCH_ASSOC);
$assert($restoredPost['status'] === 'draft', 'portable_protected_page_restored_as_draft');
$assert(count(TaxonomyService::objectTerms($restore, 1, 'page', (int) $restoredPost['id'], 'tag')) === 3, 'portable_page_tag_assignments_restored');
$restoredChild = TaxonomyService::findTermBySlug($restore, 1, 'category', 'fa', 'ai');
$restoredParent = TaxonomyService::findTermBySlug($restore, 1, 'category', 'fa', 'tech');
$assert((int) $restoredChild['parent_id'] === (int) $restoredParent['id'] && (int) $restoredParent['id'] !== (int) $parentCat['id'], 'portable_taxonomy_parent_remapped');
$restoredMenus = MenuService::tree($restore, 'fa', 'header', 1);
$assert(array_filter($restoredMenus, static fn(array $row): bool => $row['children'] !== []) !== [], 'portable_menu_parent_remapped');
$assert($restored['redirects'] === 1 && $restore->query("SELECT target_url FROM cms_redirects WHERE source_path = '/old-guide'")->fetchColumn() === '/fa/page/ai-guide', 'portable_redirect_restored');
$assert($restore->query("SELECT setting_value FROM cms_settings WHERE setting_key = 'site_tagline'")->fetchColumn() === 'Portable site tagline', 'portable_public_setting_restored');
$retry = PortableBackupService::importBundle($restore, 1, json_encode($bundle, $jsonFlags), $restoreOwner);
$assert($retry['pages'] === 0 && $retry['menus'] === 0 && $retry['widgets'] === 0, 'portable_restore_retry_has_no_duplicates');

$rejectBackup = static function (array $candidate) use ($restore, $restoreOwner, $jsonFlags): string {
    try {
        PortableBackupService::importBundle($restore, 1, json_encode($candidate, $jsonFlags), $restoreOwner);
    } catch (InvalidArgumentException | RuntimeException $error) {
        if ($error instanceof PDOException) {
            throw $error;
        }
        return $error->getMessage();
    }
    throw new RuntimeException('Invalid portable backup was accepted.');
};
$tampered = $bundle;
$tampered['widgets'][0]['title'] = 'Changed after export';
$assert(str_contains($rejectBackup($tampered), 'هش'), 'portable_bundle_checksum_covers_widgets');

$invalid = $bundle;
$page = ['slug' => 'rollback-check', 'locale' => 'en', 'title' => 'Rollback check', 'status' => 'draft'];
$invalid['pages'][] = $page;
$invalid['redirects'][] = ['source_path' => '/rollback-check', 'target_url' => '/', 'status_code' => 999];
$invalid['checksum_sha256'] = hash('sha256', json_encode($invalid['pages'], $jsonFlags));
unset($invalid['bundle_sha256']);
$invalid['bundle_sha256'] = hash('sha256', json_encode($invalid, $jsonFlags));
$assert(in_array($rejectBackup($invalid), ['Invalid redirect status.', 'tenant_invalid_redirect'], true), 'portable_invalid_redirect_reported');
$assert((int) $restore->query("SELECT COUNT(*) FROM cms_pages WHERE slug = 'rollback-check'")->fetchColumn() === 0, 'portable_invalid_redirect_rolls_back_pages');

$legacy = ['format' => $bundle['format'], 'pages' => [array_replace($page, ['status' => 'published'])]];
$legacy['checksum_sha256'] = hash('sha256', json_encode($legacy['pages'], $jsonFlags));
PortableBackupService::importBundle($restore, 1, json_encode($legacy, $jsonFlags), $restoreOwner);
$assert($restore->query("SELECT status FROM cms_pages WHERE slug = 'rollback-check'")->fetchColumn() === 'draft', 'portable_legacy_visibility_requires_review');
$assert($restore->query("SELECT status FROM cms_pages WHERE slug = 'scheduled-news'")->fetchColumn() === 'published', 'portable_public_page_retains_visibility');

if (\VazinCMS\SiteScopeMode::active($restore)) {
    $restore->exec("INSERT INTO cms_sites (id, site_key, name, status) VALUES (2, 'other-test', 'Other test site', 'staging')");
    MenuService::saveItem($restore, ['label' => 'Second site only', 'url' => '/second-site', 'locale' => 'en'], 2);
    $other = PortableBackupService::exportBundle($restore, 2);
    $assert($other['pages'] === [] && count($other['menus']) === 1 && $other['menus'][0]['label'] === 'Second site only', 'portable_export_respects_site_scope');
    try {
        PortableBackupService::importBundle($restore, 2, json_encode($legacy, $jsonFlags), $restoreOwner);
        throw new RuntimeException('An owner of the first site restored into the second site.');
    } catch (InvalidArgumentException $error) {
        $assert(str_contains($error->getMessage(), 'همین سایت'), 'portable_restore_requires_target_site_membership');
    }
}

echo "V12_WORDPRESS_PARITY_SUITE=PASS checks={$checks} all_generation_12_pillars_verified\n";
