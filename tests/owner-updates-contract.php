<?php
declare(strict_types=1);

use VazinCMS\{Auth, CoreUpdateBridge, Database, InstallationDatabase, Security, SiteContext, Version};
use VazinCMS\Controllers\OwnerUpdatesController;

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_SECURE=false');
putenv('VAZIN_ID_REQUIRED=false');
$_SERVER['HTTP_HOST'] = 'updates.example.test';
$_SERVER['REQUEST_URI'] = '/admin/updates';
require dirname(__DIR__) . '/src/bootstrap.php';
$db = Database::connection();
InstallationDatabase::initialize('Site owner', 'owner@example.test', bin2hex(random_bytes(16)), [
    'host'=>$_SERVER['HTTP_HOST'], 'locale'=>'en', 'name'=>'Update test',
]);
SiteContext::resolve($db);
Auth::login(1);
$token = Security::csrf();
$assert = static function (bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException('Update gate failed at ' . $test);
};
$render = static function (int $status, ?array $post=null) use ($assert): string {
    $_SERVER['REQUEST_METHOD'] = $post===null ? 'GET' : 'POST';
    $_POST = $post ?? [];
    http_response_code(200);
    ob_start();
    (new OwnerUpdatesController())->handle();
    $body = ob_get_clean();
    $assert(http_response_code()===$status, 'expected HTTP ' . $status);
    return $body;
};
$_SESSION['update_check'] = ['until'=>time()+120, 'release'=>[
    'version'=>Version::current(), 'size'=>100, 'sha256'=>str_repeat('a',64),
]];
$body = $render(200);
$assert(str_contains($body, 'refresh-core-update') && !str_contains($body,'install-core-update'), 'no reinstall');
$render(419, ['action'=>'install']);
$render(409, ['_csrf'=>$token, 'action'=>'install','offer'=>'forged','version'=>'15.0.0','url'=>'https://invalid.example']);
$render(422, ['_csrf'=>$token, 'action'=>'rollback']);
$render(303, ['_csrf'=>$token, 'action'=>'check']);
$assert(!isset($_SESSION['update_check']), 'refresh');
$db->exec("UPDATE cms_site_memberships SET site_role='admin' WHERE user_id=1");
$render(403);
putenv('VAZINCMS_UPDATE_SOCKET=/tmp/other.sock');
putenv('VAZINCMS_STORAGE_PATH=/tmp/fixture');
putenv('APP_URL=https://updates.example.test');
$assert(!CoreUpdateBridge::configured(), 'fixed socket only');
putenv('VAZINCMS_UPDATE_SOCKET=/run/vazincms-update/request.sock');
$assert(CoreUpdateBridge::configured(), 'dedicated host');
$_SERVER['HTTP_HOST']='other.example.test';
$assert(!CoreUpdateBridge::configured(), 'reject wrong host');
echo "OWNER_UPDATES=PASS csrf,receipt,refresh,owner,offer,host\n";
