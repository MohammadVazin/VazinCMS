<?php
declare(strict_types=1);

use VazinCMS\{Auth, Database, PostMetaService, SchemaHealth, Security, SiteContext};
use VazinCMS\Controllers\{AdminWorkspaceController, PlatformToolsController};

if (PHP_SAPI !== 'cli') exit(1);

$root = dirname(__DIR__);
$runtime = sys_get_temp_dir() . '/cms-dashboard-' . bin2hex(random_bytes(10));
if (!mkdir($runtime, 0700)) throw new RuntimeException('Cannot initialize test storage');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('VAZINCMS_STORAGE_PATH=' . $runtime);
putenv('VAZINCMS_UPLOADS_PATH=' . $runtime);
putenv('VAZINCMS_EXTENSIONS_PATH=' . $runtime);
putenv('APP_URL=https://dashboard.example.test');
putenv('VAZINCMS_UPDATE_SOCKET=/run/vazincms-update/request.sock');
putenv('EXTERNAL_DELIVERY_ENABLED=false');
putenv('APP_KEY=' . bin2hex(random_bytes(32)));
$_SERVER['HTTP_HOST'] = 'dashboard.example.test';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_COOKIE = ['vazincms_locale' => 'fa'];
$_SESSION = [];
require $root . '/src/bootstrap.php';

$check = static function (bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException('Dashboard contract failed: ' . $reason);
};
$render = static function (callable $action): string {
    http_response_code(200);
    ob_start();
    $action();
    return (string)ob_get_clean();
};

try {
    // Exercise the real dedicated-site dispatch targets before tenant migration.
    $db = Database::connection();
    $db->exec((string)file_get_contents($root . '/database/schema-sqlite.sql'));
    $files = glob($root . '/database/migrations/*-sqlite.sql') ?: [];
    $version = static fn(string $file): string => explode('-', basename($file))[0];
    usort($files, static fn(string $a, string $b): int => version_compare($version($a), $version($b)));
    foreach ($files as $file) {
        if (version_compare($version($file), '10.31.0', '>=')) break;
        $exists = $db->prepare('SELECT 1 FROM schema_migrations WHERE version=?');
        $exists->execute([$version($file)]);
        if ($exists->fetchColumn()) continue;
        $db->exec((string)file_get_contents($file));
        $db->prepare('INSERT OR IGNORE INTO schema_migrations(version) VALUES (?)')->execute([$version($file)]);
    }
    SchemaHealth::repairAuthentication();
    SiteContext::resolve($db);
    $db->exec("INSERT INTO users(name,email,password_hash,role,status)
        VALUES ('پیشخوان <owner>','owner@example.test','unused','owner','active')");
    $owner = (int)$db->lastInsertId();
    Auth::login($owner);
    $check((Auth::user()['role'] ?? '') === 'owner', 'owner session');

    $home = [new AdminWorkspaceController(), 'index'];
    $backup = [new PlatformToolsController(), 'backup'];
    $check(str_contains($render($home), 'cms-overview-title'), 'first load without post metadata');
    $insert = $db->prepare("INSERT INTO cms_pages(title,slug,content_type,locale,status,editorial_state)
        VALUES (?,?,?,'fa',?,?)");
    foreach (['private','scheduled','pending_review','draft','published','approved'] as $state) {
        $insert->execute(['پیشخوان <item>', str_replace('_', '-', $state), $state === 'draft' ? 'page' : 'post',
            $state === 'published' ? 'published' : 'draft', $state === 'approved' ? 'approved' : 'draft']);
        $ids[$state] = (int)$db->lastInsertId();
        if (in_array($state, ['private','scheduled','pending_review'], true)) {
            PostMetaService::save($db, SiteContext::id(), $ids[$state], ['editorial_state'=>$state]);
        }
    }
    $html = $render($home);
    foreach (['خصوصی','زمان‌بندی‌شده','در انتظار بررسی','تأییدشده','پیش‌نویس','منتشرشده'] as $label) {
        $check(str_contains($html, '>' . $label . '</span>'), 'status ' . $label);
    }
    $check(str_contains($html, '?type=post&amp;edit=' . $ids['private'] . '"'), 'edit post filter');
    $check(str_contains($html, '?type=page&amp;edit=' . $ids['draft'] . '"'), 'edit page filter');
    $check(preg_match('~پیش‌نویس‌ها</span>.*?</div>\s*<strong>1</strong>~s', $html) === 1,
        'review, private and scheduled content included in draft count');
    $_COOKIE['vazincms_locale'] = 'en';
    $html = $render($home);
    $check(str_contains($html, 'پیشخوان &lt;owner&gt;') && str_contains($html, 'پیشخوان &lt;item&gt;'),
        'translated or unescaped owner or page title');

    $html = $render($backup);
    $check(str_contains($html, 'href="/admin/updates"') && str_contains($html, 'name="confirm" required'),
        'owner upgrade link and restore confirmation');
    putenv('VAZINCMS_UPDATE_SOCKET');
    $check(!str_contains($render($backup), 'href="/admin/updates"'), 'unconfigured service link');
    putenv('VAZINCMS_UPDATE_SOCKET=/run/vazincms-update/request.sock');
    $db->exec("UPDATE users SET role='admin' WHERE id=$owner");
    $check(!str_contains($render($backup), 'href="/admin/updates"'), 'admin-only account sees owner link');
    $db->exec("UPDATE users SET role='owner' WHERE id=$owner");
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['action'=>'import_json'];
    $html = $render($backup);
    $check(http_response_code() === 419 && str_contains($html, 'role="alert"'), 'invalid CSRF');
    $_POST['_csrf'] = Security::csrf();
    $html = $render($backup);
    $check(http_response_code() === 422 && str_contains($html, 'role="alert"'), 'missing confirmation');
    $_POST['action'] = 'export_json';
    $bundle = json_decode($render($backup), true, 64, JSON_THROW_ON_ERROR);
    $check(isset($bundle['bundle_sha256'], $bundle['checksum_sha256']) && count($bundle['pages']) >= 6,
        'content export lacks both checksums or rows');
    Auth::logout();
} finally {
    Database::reset();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($runtime, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($runtime);
}

echo "Dashboard overview and managed content backup: PASS\n";
