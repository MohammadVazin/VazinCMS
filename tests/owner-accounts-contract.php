<?php
declare(strict_types=1);

use VazinCMS\{Auth, Database, InstallationDatabase, LocalStaffAuthenticator, Security, SiteContext};
use VazinCMS\Controllers\OwnerAccountsController;

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_SECURE=false');
putenv('VAZIN_ID_REQUIRED=false');
$_SERVER['HTTP_HOST'] = 'staff.example.test';
require dirname(__DIR__) . '/src/bootstrap.php';

$db = Database::connection();
InstallationDatabase::initialize('Site owner', 'owner@example.test', bin2hex(random_bytes(16)), [
    'host' => $_SERVER['HTTP_HOST'], 'locale' => 'en', 'name' => 'Staff test',
]);
SiteContext::resolve($db);
Auth::login(1);
$controller = new OwnerAccountsController();
$token = Security::csrf();
$request = static function (string $area, ?array $post, int $expected) use ($controller, $token): string {
    $_POST = ($post ?? []) + ['_csrf' => $token];
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    $_SERVER['REQUEST_URI'] = '/admin/' . $area;
    http_response_code(200);
    ob_start();
    $controller->$area();
    $html = ob_get_clean();
    if (http_response_code() !== $expected) {
        throw new RuntimeException($area . ' expected ' . $expected . ', got ' . http_response_code());
    }
    return $html;
};
$check = static function (bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException('Owner accounts failed at ' . $test);
};
$create = ['action' => 'create', 'role' => 'support', 'email' => 'Member@example.test',
           'name' => 'New Member', 'password' => bin2hex(random_bytes(14))];
foreach (['users', 'roles', 'profile'] as $area) {
    $check(str_contains($request($area, null, 200), 'cms-owner-tool'), 'render ' . $area);
    $request($area, ['_csrf' => 'wrong'], 419);
}
$request('users', ['role' => 'owner'] + $create, 422);
$request('users', ['password' => 'short'] + $create, 422);
$request('users', $create, 303);
$request('users', $create, 422);
$member = LocalStaffAuthenticator::verify($db, $create['email'], $create['password']);
$check($member !== null && $member['role'] === 'support', 'staff sign-in');
$id = (int) $member['id'];
$check($db->query("SELECT site_role FROM cms_site_memberships WHERE site_id=1 AND user_id=$id")->fetchColumn() === 'support', 'site role');
$check(str_contains($request('roles', null, 200), 'value="support" selected'), 'actual role selected');
$db->exec("INSERT INTO active_sessions(user_id,session_hash) VALUES ($id,'example-hash')");
$db->exec("INSERT INTO cms_site_admin_sessions(site_id,user_id,active_session_id,session_hash,bound_host,
           auth_provider,session_version,expires_at) VALUES(1,$id,last_insert_rowid(),'example-hash',
           'staff.example.test','password',1,'2030-01-01')");
$access = ['action' => 'access', 'user_id' => (string) $id, 'role' => 'admin', 'version' => '1', 'status' => 'active'];
$request('roles', ['user_id' => '1'] + $access, 422);
$request('roles', ['role' => 'owner'] + $access, 422);
$request('roles', ['user_id' => '999'] + $access, 422);
$request('roles', $access, 303);
$request('roles', $access, 422);
$check($db->query("SELECT site_role FROM cms_site_memberships WHERE site_id=1 AND user_id=$id")->fetchColumn() === 'admin', 'promoted');
foreach (['active_sessions', 'cms_site_admin_sessions'] as $table) {
    $check((int) $db->query("SELECT COUNT(*) FROM $table WHERE user_id=$id AND revoked_at IS NULL")->fetchColumn() === 0, 'target revoked');
    $check((int) $db->query("SELECT COUNT(*) FROM $table WHERE user_id=1 AND revoked_at IS NULL")->fetchColumn() === 1, 'owner session retained');
}
$request('roles', ['version' => '2', 'role' => 'support', 'status' => 'suspended'] + $access, 303);
$check(LocalStaffAuthenticator::verify($db, $create['email'], $create['password']) === null, 'suspended');
$request('profile', ['action' => 'profile', 'name' => 'Renamed owner', 'bio' => '<b>Biography</b>',
    'user_id' => (string) $id, 'role' => 'client', 'email' => 'other@example.test'], 303);
$profile = $request('profile', null, 200);
$check(str_contains($profile, '&lt;b&gt;Biography&lt;/b&gt;') && str_contains($profile, 'Renamed owner'), 'profile escaped');
$check(Auth::user()['role'] === 'owner' && Auth::user()['email'] === 'owner@example.test', 'login unchanged');
$db->exec("CREATE TRIGGER stop_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'test'); END");
$request('users', ['email' => 'rollback@example.test'] + $create, 409);
$check((int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() === 2, 'account transaction rollback');
$db->exec('DROP TRIGGER stop_audit');
$db->exec("UPDATE cms_site_memberships SET site_role='support' WHERE user_id=1");
$request('users', $create, 403);
$db->exec("UPDATE cms_site_memberships SET site_role='owner' WHERE user_id=1");
$db->exec("INSERT INTO cms_sites(site_key,name) VALUES ('second','Second Site')");
$request('users', null, 403);
$request('roles', $access, 403);
echo "OWNER_ACCOUNTS=PASS site_membership,permissions,csrf,roles,session_revocation,profile,rollback\n";
