<?php
declare(strict_types=1);

use VazinCMS\{Auth, Database, ExtensionManager, InstallationDatabase, PortableBackupService,
    Security, SiteContext, SiteScopedAdminSurfaceGate, SiteScopedContentWriter};
use VazinCMS\Controllers\{SiteScopedAdminContentController, StandaloneToolsController};

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_SECURE=false');
putenv('VAZIN_ID_REQUIRED=false');
$_SERVER['HTTP_HOST'] = 'owner.example.test';
require dirname(__DIR__) . '/src/bootstrap.php';
$db = Database::connection();
InstallationDatabase::initialize('Site owner', 'owner@example.test', bin2hex(random_bytes(16)), [
    'host' => $_SERVER['HTTP_HOST'], 'locale' => 'en', 'name' => 'Tools test',
]);
SiteContext::resolve($db);
Auth::login(1);
$owner = Auth::requireUser(['owner']);
$site = SiteContext::id();
$check = static function (bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException('Owner dashboard failed at ' . $test);
};
$check(SiteScopedAdminSurfaceGate::standaloneOwner($db, $site, 1), 'site owner');
$check(!SiteScopedAdminSurfaceGate::standaloneOwner($db, $site + 1, 1), 'wrong site');
$check(!SiteScopedAdminSurfaceGate::standaloneOwner($db, $site, 999), 'unknown user');
$controller = new StandaloneToolsController();
$request = static function (string $area, array $post = [], int $expected = 200) use ($controller, $owner, $check): string {
    $_POST = $post + ['_csrf'=>Security::csrf()];
    $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
    $_SERVER['REQUEST_URI'] = '/admin/' . $area;
    http_response_code(200);
    ob_start();
    if ($area === 'menus') {
        (new SiteScopedAdminContentController())->menus();
    } else {
        $controller->handle($_SERVER['REQUEST_URI'], $owner);
    }
    $html = ob_get_clean();
    $check(http_response_code() === $expected, $area . ' response');
    return $html;
};
set_error_handler(static function (int $level, string $message): bool {
    if (!(error_reporting() & $level)) return false;
    throw new ErrorException($message, 0, $level);
}, E_WARNING | E_NOTICE);
try {
    (new SiteScopedContentWriter($db, $site))->saveMenu(1, 'en', 'Unique navigation item', '/en', 10);
    $html = $request('menus');
    $check(str_contains($html, 'Unique navigation item'), 'sidebar must preserve menu rows');
    foreach (['backup','updates','marketplace','design','layouts','template-builder','customizer','widgets','taxonomies',
              'redirects','site-health','webhooks','kb','users','roles','profile'] as $name) {
        $check(str_contains($html, 'href="/admin/' . $name . '"'), 'owner navigation ' . $name);
    }
    $check(str_contains($request('backup'), 'id="restore-content"'), 'restore form');
    $json = $request('backup', ['action'=>'export_json']);
    $bundle = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    $check(isset($bundle['checksum_sha256'], $bundle['bundle_sha256']), 'content digests');
    unset($bundle['bundle_sha256']);
    try {
        PortableBackupService::importBundle($db, $site, json_encode($bundle, JSON_THROW_ON_ERROR), 1, true);
        throw new RuntimeException('Unverified import was accepted');
    } catch (InvalidArgumentException) {}
    $request('redirects', ['action'=>'save','source'=>'/guide','target'=>'/en','code'=>'302'], 303);
    $check(str_contains($request('redirects'), '/guide'), 'stored redirect');
    $request('redirects', ['action'=>'save','source'=>'/guide','target'=>'//invalid.example','code'=>'302'], 422);
    $check(str_contains($request('site-health'), 'quick_check'), 'health');
    $request('marketplace', ['action'=>'select_theme','theme'=>'vazin-editorial'], 303);
    $check(ExtensionManager::activeTheme()['extension_key'] === 'vazin-editorial', 'theme selection');
    $check(str_contains($request('marketplace'), 'vazin-storefront'), 'theme list');
    $check($db->query("SELECT status FROM cms_extensions WHERE extension_key='vazin-editorial'")->fetchColumn() === 'inactive', 'global registry unchanged');
} finally {
    restore_error_handler();
}
echo "OWNER_TOOLS=PASS navigation,menus,backup,redirects,health,theme\n";
