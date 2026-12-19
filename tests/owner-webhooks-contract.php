<?php
declare(strict_types=1);
use VazinCMS\{Auth, Database, InstallationDatabase, Security, SiteContext, Webhook};
use VazinCMS\Controllers\OwnerWebhooksController;

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_SECURE=false');
putenv('VAZIN_ID_REQUIRED=false');
putenv('EXTERNAL_DELIVERY_ENABLED=false');
$testApplicationKey = bin2hex(random_bytes(32));
putenv('APP_KEY=' . $testApplicationKey);
$_SERVER['HTTP_HOST'] = 'hooks.example.test';
$_SERVER['REQUEST_URI'] = '/admin/webhooks';
require dirname(__DIR__) . '/src/bootstrap.php';
$db = Database::connection();
InstallationDatabase::initialize('Site owner', 'owner@example.test', bin2hex(random_bytes(16)), [
    'host' => $_SERVER['HTTP_HOST'], 'locale' => 'en', 'name' => 'Hook test',
]);
SiteContext::resolve($db);
Auth::login(1);
$controller = new OwnerWebhooksController();
$secret = bin2hex(random_bytes(24));
$token = Security::csrf();
$check = static function (bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException('Owner webhooks failed at ' . $test);
};
$request = static function (?array $post, int $expected) use ($controller, $token, $secret, $check): string {
    $_POST = ($post ?? []) + ['_csrf' => $token];
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    http_response_code(200);
    ob_start();
    $controller->handle();
    $html = ob_get_clean();
    $check(http_response_code() === $expected, 'expected ' . $expected . ' got ' . http_response_code());
    $check(!str_contains($html, $secret), 'no signing key in response');
    return $html;
};
// A public IP literal avoids DNS lookups. The test only uses an in-memory queue, never a worker.
$create = ['action' => 'create', 'name' => 'QA endpoint', 'url' => 'https://93.184.216.34/hook', 'secret' => $secret];
$request(['_csrf' => 'invalid'] + $create, 419);
$request(['url' => 'http://93.184.216.34/hook'] + $create, 422);
$request(['url' => 'https://127.0.0.1/hook'] + $create, 422);
$request(['url' => 'https://93.184.216.34/hook?token=value'] + $create, 422);
$request(['secret' => 'too-short'] + $create, 422);
putenv('APP_KEY=');
$request($create, 409);
putenv('APP_KEY=' . $testApplicationKey);
$request($create, 303);
$row = $db->query('SELECT * FROM webhook_endpoints')->fetch();
$id = (string) $row['id'];
$check((int) $row['is_active'] === 0 && $row['secret_encrypted'] !== $secret &&
    Webhook::reveal($row['secret_encrypted']) === $secret, 'encrypted and initially disabled');
$db->exec("INSERT INTO webhook_endpoints(name,url,secret_hash,secret_encrypted,events,is_active)
           VALUES('Unmapped endpoint','https://example.test/','hash','sealed','[]',0)");
$html = $request(null, 200);
$check(str_contains($html, 'QA endpoint') && !str_contains($html, 'Unmapped endpoint')
    && !str_contains($html, $row['secret_encrypted']), 'site listing');
$request(['action' => 'delete', 'id' => (string) $db->lastInsertId(), 'confirm' => '1'], 422);
$request(['action' => 'enable', 'id' => $id], 409);
$test = ['action' => 'test', 'id' => $id, 'consent' => '1'];
$request($test, 409);
putenv('EXTERNAL_DELIVERY_ENABLED=true');
$request($test, 422);
$request(['action' => 'enable', 'id' => $id], 303);
$request(['consent' => '0'] + $test, 422);
$check((int) $db->query('SELECT COUNT(*) FROM webhook_deliveries')->fetchColumn() === 0, 'consent enforced');
$request($test, 303);
$job = $db->query('SELECT * FROM webhook_deliveries')->fetch();
$check((string) $job['endpoint_id'] === $id && $job['event_type'] === 'webhook.test'
    && $job['status'] === 'pending' && !str_contains($job['payload'], $secret), 'synthetic queue only');
putenv('EXTERNAL_DELIVERY_ENABLED=false');
$request($test, 409);
$request(['action' => 'delete', 'id' => $id, 'confirm' => '1'], 422);
$request(['action' => 'disable', 'id' => $id], 303);
$check($db->query('SELECT status FROM webhook_deliveries')->fetchColumn() === 'cancelled', 'cancel pending');
$request(['action' => 'delete', 'id' => $id], 422);
$request(['action' => 'delete', 'id' => $id, 'confirm' => '1'], 303);
$check((int) $db->query('SELECT COUNT(*) FROM cms_owner_webhook_targets')->fetchColumn() === 0
    && (int) $db->query('SELECT COUNT(*) FROM webhook_deliveries')->fetchColumn() === 0
    && $db->query('SELECT name FROM webhook_endpoints')->fetchColumn() === 'Unmapped endpoint', 'delete scoped');
$check(!str_contains(implode('', $db->query('SELECT metadata FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN)), $secret), 'audit');
$db->exec("INSERT INTO cms_sites(site_key,name) VALUES ('second','Second Site')");
$request($create, 403);
echo "OWNER_WEBHOOKS=PASS isolated,policy,encryption,consent,queue,disable,delete\n";
