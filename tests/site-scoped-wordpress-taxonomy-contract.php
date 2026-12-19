<?php
declare(strict_types=1);

use VazinCMS\{Database, InstallationDatabase, PortableBackupService, SiteScopedWordPressImporter,
    TaxonomyService, WordPressTaxonomyBridge};

$tmp = sys_get_temp_dir() . '/cms-wxr-terms-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('VAZINCMS_STORAGE_PATH=' . $tmp);
putenv('VAZINCMS_UPLOADS_PATH=' . $tmp);
putenv('APP_KEY=' . bin2hex(random_bytes(32)));
require dirname(__DIR__) . '/src/bootstrap.php';

$check = static function (bool $ok, string $reason): void {
    if (!$ok) {
        throw new RuntimeException('WXR_TAXONOMY_FAIL: ' . $reason);
    }
};
InstallationDatabase::initialize('WXR test', 'owner@example.test', bin2hex(random_bytes(16)), [
    'host' => 'wxr.example.test', 'locale' => 'en', 'name' => 'WXR test',
]);
$db = Database::connection();
$db->exec('VACUUM INTO ' . $db->quote($tmp . '/restore.sqlite'));
$owner = (int) $db->query("SELECT id FROM users WHERE role='owner'")->fetchColumn();
$db->exec("INSERT INTO cms_sites (id, site_key, name, status) VALUES (2, 'second', 'Second', 'staging')");
$wxr = <<<'XML'
<rss version="2.0" xmlns:wp="https://wordpress.org/export/1.2/"
 xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><item>
 <wp:post_id>7</wp:post_id><wp:post_type>post</wp:post_type><wp:post_name>story</wp:post_name>
 <title>Story</title><content:encoded>Text</content:encoded>
 <category domain="category" nicename="world">World</category>
 <category domain="post_tag" nicename="world">World tag</category>
 <category domain="post_tag" nicename="world">World tag</category>
 <category domain="post_tag" nicename="2026">Year</category>
 <category domain="custom" nicename="ignore">Ignored</category>
</item></channel></rss>
XML;
$path = $tmp . '/sample.xml';
file_put_contents($path, $wxr);
$import = static fn(string $locale): array =>
    SiteScopedWordPressImporter::importFile($db, $path, 1, $owner, ['locale' => $locale]);

// Both schemas and the import receipt belong to the same unit of work.
TaxonomyService::ensureSchema($db);
$db->exec("CREATE TRIGGER stop_links BEFORE INSERT ON cms_v12_term_links
    BEGIN SELECT RAISE(ABORT, 'fixture_stop'); END");
try {
    $import('en');
    throw new RuntimeException('Expected import failure');
} catch (PDOException $e) {
    $check(str_contains($e->getMessage(), 'fixture_stop'), 'unexpected failure');
}
foreach (['cms_site_import_jobs', 'cms_site_import_items', 'cms_terms', 'cms_term_relationships',
          'cms_v12_terms', 'cms_v12_term_links'] as $table) {
    $check((int) $db->query("SELECT COUNT(*) FROM $table")->fetchColumn() === 0, 'partial write to ' . $table);
}
$db->exec('DROP TRIGGER stop_links');
TaxonomyService::saveTerm($db, 2, [
    'taxonomy_key' => 'category', 'locale' => 'en', 'slug' => 'world', 'name' => 'Other site',
]);
$result = $import('en');
$check($result['created'] === 1 && $result['terms_created'] === 3, 'legacy counts');
$page = (int) $db->query("SELECT id FROM cms_pages WHERE slug='story' AND site_id=1")->fetchColumn();
$check(count(TaxonomyService::objectTerms($db, 1, 'page', $page, 'category')) === 1, 'category');
$check(count(TaxonomyService::objectTerms($db, 1, 'page', $page, 'tag')) === 2, 'distinct tags');
$check(TaxonomyService::objectTerms($db, 2, 'page', $page) === [], 'site scope');
$check($import('en')['replayed'] && count(TaxonomyService::objectTerms($db, 1, 'page', $page)) === 3, 'retry');
$bundle = PortableBackupService::exportBundle($db, 1);
$check(count($bundle['categories']) === 1 && count($bundle['tags']) === 2, 'portable export');
$target = new PDO('sqlite:' . $tmp . '/restore.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$target->exec('PRAGMA foreign_keys = ON');
PortableBackupService::importBundle($target, 1, json_encode($bundle, JSON_THROW_ON_ERROR), $owner);
$restored = (int) $target->query("SELECT id FROM cms_pages WHERE slug='story' AND site_id=1")->fetchColumn();
$check(count(TaxonomyService::objectTerms($target, 1, 'page', $restored)) === 3, 'restored links');

file_put_contents($path, str_replace('>World<', '>جهان<', $wxr));
$import('fa');
$check(TaxonomyService::findTermBySlug($db, 1, 'category', 'fa', 'world')['name'] === 'جهان', 'translation');
$check(TaxonomyService::findTermBySlug($db, 1, 'category', 'en', 'world')['name'] === 'World', 'English label');
$other = TaxonomyService::findTermBySlug($db, 2, 'category', 'en', 'world');
$check($other['name'] === 'Other site' && (int) $other['item_count'] === 0, 'unrelated site modified');
$db->beginTransaction();
try {
    WordPressTaxonomyBridge::attach($db, 1, $page, (int) $result['job_id'], ['tag' => ['x' => 'X']]);
    throw new RuntimeException('Completed job could replace editor changes');
} catch (RuntimeException $e) {
    $check($e->getMessage() === 'tenant_wxr_draft_mismatch', 'completed job');
} finally {
    $db->rollBack();
}
unset($target);
unlink($tmp . '/restore.sqlite');
unlink($path);
echo "WXR_TAXONOMY=PASS rollback,replay,locale,site_boundary,editor,portable_restore,completed_job\n";
