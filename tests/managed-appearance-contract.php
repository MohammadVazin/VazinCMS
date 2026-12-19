<?php
declare(strict_types=1);
namespace VazinCMS;

use PDO;
use RuntimeException;
use VazinCMS\Controllers\PlatformToolsController;

// Keep this CLI fixture independent of any deployed config, session and registry.
if (PHP_SAPI !== 'cli') exit(1);
foreach (['Security','UiLocale','LocalizedTemplate','SiteContext','DatabaseTransaction','SiteAppearanceSettings',
    'SiteDesign','Controllers/PlatformToolsController'] as $file) {
    require dirname(__DIR__).'/src/'.$file.'.php';
}
final class Auth
{
    public static string $role = 'owner';
    public static function requireUser(array $roles): array { return ['id'=>1,'role'=>self::$role]; }
}
final class Database
{
    public static PDO $db;
    public static function connection(): PDO { return self::$db; }
}
final class SiteScopeMode { public static function active(PDO $db): bool { return false; } }
final class Audit { public static function log(...$args): void {} }
final class CacheStore { public static function invalidateTag(string $tag): void {} }
final class PageCacheService { public static function flushAll(): void {} }
final class BlueprintManager { public static function catalog(): array { return []; } }
final class ExtensionManager
{
    public static array $actions = [];
    public static function activate(string $key): void { self::$actions[] = $key; }
    public static function all(): array
    {
        $rows = [];
        foreach (['theme','module'] as $kind) {
            foreach (['active','inactive','removed','broken'] as $status) {
                $key = $kind.'-'.$status;
                $rows[] = ['name'=>$key,'extension_key'=>$key,'extension_type'=>$kind,'status'=>$status,
                    'source'=>'bundled','version'=>'1.0.0','compatibility_errors'=>[]];
            }
        }
        return $rows;
    }
}
final class View
{
    public static function render(string $name, array $data): void
    {
        UiLocale::boot('en');
        echo UiLocale::html(LocalizedTemplate::render([dirname(__DIR__).'/views/'.$name.'.php'], $data));
    }
}

$db = Database::$db = new PDO('sqlite::memory:');
$db->exec("CREATE TABLE cms_sites(id INTEGER PRIMARY KEY,status TEXT);
    INSERT INTO cms_sites VALUES (1,'active');
    CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,status TEXT);
    INSERT INTO users VALUES (1,'owner','active');
    CREATE TABLE cms_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,updated_at TEXT);
    INSERT INTO cms_settings VALUES ('site_name','Original',NULL)");
$assert = static function (bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException($test);
};
$call = static function (string $method, int $status=200, array $post=[]) use ($assert): string {
    $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
    $_POST = $post + ['_csrf'=>Security::csrf()];
    http_response_code(200);
    ob_start();
    try { (new PlatformToolsController())->$method(); } finally { $html = ob_get_clean(); }
    $assert(http_response_code() === $status, $method.' HTTP '.http_response_code().' expected '.$status);
    return $html;
};

$html = $call('customizer');
$assert(str_contains($html, 'Active theme') && str_contains($html, 'name="theme_key" value="theme-inactive"')
    && !str_contains($html, 'name="theme_key" value="theme-active"'), 'active theme controls');
$identity = ['action'=>'save_design','site_name'=>'New name','primary_color'=>'#3156d3','site_tagline'=>'Tag','footer_text'=>'Foot'];
$name = static fn()=> $db->query("SELECT setting_value FROM cms_settings WHERE setting_key='site_name'")->fetchColumn();
$call('customizer',422,['primary_color'=>'#ffffff']+$identity);
$assert($name() === 'Original', 'invalid color must not change name');
$call('customizer',303,$identity);
$assert($name() === 'New name', 'identity persisted');
$design = new SiteDesign($db,1);
$post = ['action'=>'save_design','design_values'=>SiteDesign::defaults(),'design_version'=>$design->read(1)['version']];
$call('customizer',303,$post);
$saved = $design->read(1);
$call('customizer',409,$post);
$assert($saved['enabled'] && $saved === $design->read(1), 'stale design write rejected');
$call('customizer',422,['action'=>'activate_theme','theme_key'=>'module-inactive']);
$call('customizer',303,['action'=>'activate_theme','theme_key'=>'theme-inactive']);
$assert(ExtensionManager::$actions === ['theme-inactive'], 'only a theme may be selected');

$html = $call('marketplace');
$assert(!str_contains($html, 'module-removed') && !str_contains($html, 'theme-removed'), 'removed packages hidden');
$assert(substr_count($html, 'name="action" value="deactivate"') === 1
    && str_contains($html, 'name="extension_key" value="module-active"')
    && !str_contains($html, 'name="extension_key" value="theme-active"'), 'only active module can be deactivated');
$assert(substr_count($html, 'name="action" value="activate"') === 2, 'only compatible inactive packages');
$_GET = ['q'=>'no such package'];
$assert(str_contains($call('marketplace'), 'No matching packages.'), 'empty marketplace');
$_GET = [];
Auth::$role = 'admin';
$assert(!str_contains($call('marketplace'), 'method="post"'), 'marketplace read only for non-owner');
$assert(!str_contains($call('customizer'), 'name="theme_key"'), 'no admin theme controls');
$call('customizer',403,['action'=>'activate_theme','theme_key'=>'theme-inactive']);
$call('marketplace',403,['action'=>'activate','extension_key'=>'theme-inactive']);
$assert(ExtensionManager::$actions === ['theme-inactive'], 'no unauthorized changes');
echo "MANAGED_APPEARANCE_CONTRACT=PASS\n";
