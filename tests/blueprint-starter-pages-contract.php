<?php
declare(strict_types=1);

use VazinCMS\{BlockEditor, BlueprintManager, Database, InstallationDatabase, SiteContext, SiteScopeMode};

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$storage = sys_get_temp_dir() . '/cms-blueprints-' . bin2hex(random_bytes(8));
if (!mkdir($storage, 0700)) {
    throw new RuntimeException('Cannot create blueprint test storage');
}
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('VAZINCMS_STORAGE_PATH=' . $storage);
putenv('VAZINCMS_EXTENSIONS_PATH=' . $storage);
putenv('VAZINCMS_UPLOADS_PATH=' . $storage);
putenv('SESSION_SECURE=false');
putenv('EXTERNAL_DELIVERY_ENABLED=false');
putenv('APP_KEY=' . bin2hex(random_bytes(32)));
require dirname(__DIR__) . '/src/bootstrap.php';

$check = static function (bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException('Blueprint contract failed: ' . $reason);
};

try {
    // Use the installer schema with its existing English home page. Every kit
    // starts from the same state, including the owner's original content.
    InstallationDatabase::initialize('Test Owner', 'owner@example.test', bin2hex(random_bytes(20)), [
        'name' => 'Site under test', 'host' => 'blueprints.example.test', 'locale' => 'en',
    ]);
    $db = Database::connection();
    $site = SiteContext::resolve($db, 'blueprints.example.test');
    $check(SiteScopeMode::active($db) && (int) $site['id'] === 1, 'scoped schema');
    $owner = (int) $db->query("SELECT id FROM users WHERE role='owner'")->fetchColumn();
    $db->exec("UPDATE cms_pages SET title='Owner edit' WHERE site_id=1 AND locale='en' AND slug='home'");
    $kits = BlueprintManager::catalog();
    $check(count($kits) >= 7, 'missing built-in kits');
    $pages = 0;
    $menus = 0;
    foreach ($kits as $key => $kit) {
        $db->beginTransaction();
        try {
            BlueprintManager::apply($db, $key, 'en', $owner);
            $check($db->query("SELECT title FROM cms_pages WHERE site_id=1 AND locale='en' AND slug='home'")
                ->fetchColumn() === 'Owner edit', $key . ' overwrote the owner home page');

            foreach (['fa', 'ru', 'ar'] as $locale) {
                $result = BlueprintManager::apply($db, $key, $locale, $owner);
                $check($result['seeded_pages'] === count($kit['starter_pages']), $key . ' missing pages');
                $query = $db->prepare('SELECT * FROM cms_pages WHERE site_id=1 AND locale=? AND slug=?');
                foreach ($kit['starter_pages'] as $spec) {
                    $query->execute([$locale, $spec['slug']]);
                    $row = $query->fetch();
                    $query->closeCursor();
                    $reason = $key . '/' . $locale . '/' . $spec['slug'];
                    $check($row && (int) $row['block_schema_version'] === BlockEditor::SCHEMA, "$reason schema");
                    $doc = BlockEditor::decode($row['block_document']);
                    $expected = $spec['blocks'];
                    foreach ($expected as $i => $block) {
                        $cta = $block['data']['cta_url'] ?? '';
                        if (str_starts_with($cta, '/fa/')) {
                            $expected[$i]['data']['cta_url'] = '/' . $locale . substr($cta, 3);
                        }
                    }
                    $check($doc['blocks'] === $expected, "$reason editable blocks or locale links");
                    $check($row['body'] !== '' && BlockEditor::render($doc) === $row['body'], "$reason rendering");
                    $check($row['status'] === 'published' && $row['editorial_state'] === 'published', "$reason publication");
                    $pages++;
                }
            }

            // Reapplying must preserve content and leave exactly one copy of each menu link.
            foreach (['en', 'fa', 'ru', 'ar'] as $locale) {
                $result = BlueprintManager::apply($db, $key, $locale, $owner);
                $check($result['seeded_pages'] === 0, $key . ' repeated page');
                $query = $db->prepare('SELECT url FROM cms_menu_items WHERE site_id=1 AND locale=? ORDER BY position');
                $query->execute([$locale]);
                $expected = array_map(static fn(string $url): string =>
                    $url === '/fa' || str_starts_with($url, '/fa/') ? '/' . $locale . substr($url, 3) : $url,
                    array_column($kit['menus'], 'url')
                );
                $check($query->fetchAll(PDO::FETCH_COLUMN) === $expected, $key . '/' . $locale . ' menu URLs');
                $menus += count($expected);
            }
        } finally {
            $db->rollBack();
        }
    }

    $db->exec("CREATE TRIGGER test_page_insert BEFORE INSERT ON cms_pages
        BEGIN SELECT RAISE(ABORT, 'write rejected by fixture'); END");
    try {
        BlueprintManager::apply($db, 'blog', 'fa', $owner);
        throw new RuntimeException('A failed insert was reported as success');
    } catch (PDOException $error) {
        $check(str_contains($error->getMessage(), 'write rejected by fixture'), 'unexpected database error');
    }
    printf("Blueprint contract passed: %d kits, %d editable pages, %d menu links\n", count($kits), $pages, $menus);
} finally {
    Database::reset();
    foreach (new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($storage, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    ) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($storage);
}
