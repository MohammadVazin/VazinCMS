<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use InvalidArgumentException;
use PDO;
use VazinCMS\{Database, ExtensionManager, PageCacheService, PortableBackupService,
    RuntimePaths, SiteAppearanceSettings, SiteContext, SiteScopedContentRepository,
    SiteScopedRuntimePolicy, Version, View};

/** App verifies the single-site owner, bound session, method and CSRF before dispatch. */
final class StandaloneToolsController
{
    private const LIMIT = 10485760;
    private const TITLES = [
        '/admin/backup' => 'پشتیبان‌گیری، بازیابی و ارتقا',
        '/admin/redirects' => 'تغییرمسیرها',
        '/admin/marketplace' => 'قالب‌ها و افزونه‌ها',
        '/admin/site-health' => 'سلامت سایت و کش',
    ];

    public function handle(string $toolPath, array $user): void
    {
        $db = Database::connection();
        $site = SiteContext::id();
        $title = self::TITLES[$toolPath];
        $stats = $_SESSION['tool_result'][$toolPath] ?? null;
        unset($_SESSION['tool_result'][$toolPath]);
        $error = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $action = $this->input('action');
                if ($toolPath === '/admin/backup' && $action === 'export_json') {
                    $json = json_encode(PortableBackupService::exportBundle($db, $site),
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    header('Content-Type: application/json; charset=utf-8');
                    header('Content-Disposition: attachment; filename="VazinCMS-content-' . gmdate('Ymd-His') . '.json"');
                    echo $json;
                    return;
                }
                $result = $this->save($db, $site, (int) $user['id'], $toolPath, $action);
                $_SESSION['tool_result'][$toolPath] = $result;
                header('Location: ' . $toolPath, true, 303);
                return;
            } catch (\Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                $stats = null;
                $error = true;
                http_response_code(422);
                error_log('[VazinCMS owner] ' . $toolPath . ' ' . get_class($e));
            }
        }

        $rows = [];
        $active = null;
        if ($toolPath === '/admin/redirects') {
            $stmt = $db->prepare('SELECT id,source_path,target_url,status_code,hits FROM cms_redirects WHERE site_id=:site ORDER BY id DESC');
            $stmt->execute(['site'=>$site]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($toolPath === '/admin/marketplace') {
            $active = ExtensionManager::activeTheme()['extension_key'] ?? null;
            foreach ($db->query("SELECT * FROM cms_extensions WHERE source='bundled' ORDER BY extension_type DESC, extension_key") as $item) {
                if ($item['extension_type'] === 'theme') {
                    if (ExtensionManager::bundledTheme($item['extension_key'])) $rows[] = $item;
                } elseif (SiteScopedRuntimePolicy::moduleAllowed($item)) {
                    $rows[] = $item;
                }
            }
        } elseif ($toolPath === '/admin/site-health') {
            $rows = [
                'VazinCMS' => Version::current(),
                'PHP' => PHP_VERSION,
                'SQLite' => (string) $db->query('SELECT sqlite_version()')->fetchColumn(),
                'SQLite quick_check' => $db->query('PRAGMA quick_check(1)')->fetchColumn() === 'ok',
                'storage' => is_writable(RuntimePaths::storage()),
                'public/uploads' => is_writable(dirname(__DIR__,2).'/public/uploads'),
                'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
                'post_max_size' => (string) ini_get('post_max_size'),
                'mbstring' => extension_loaded('mbstring'),
                'OpenSSL' => extension_loaded('openssl'),
                'cURL' => extension_loaded('curl'),
                'SimpleXML' => extension_loaded('simplexml'),
                'DOM' => extension_loaded('dom'),
            ];
            $active = PageCacheService::enabled();
        }
        View::render('standalone-tools', compact('user','toolPath','title','rows','active','stats','error'));
    }

    private function input(string $key): string
    {
        return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }

    private function save(PDO $db, int $site, int $actor, string $toolPath, string $action): array
    {
        switch ($toolPath . ':' . $action) {
            case '/admin/backup:import_json':
                $file = $_FILES['backup'] ?? [];
                if ($this->input('confirm') !== '1' || ($file['error'] ?? null) !== UPLOAD_ERR_OK ||
                    !is_uploaded_file($file['tmp_name']) || $file['size'] > self::LIMIT) {
                    throw new InvalidArgumentException();
                }
                return PortableBackupService::importBundle($db, $site,
                    (string) file_get_contents($file['tmp_name'], false, null, 0, self::LIMIT + 1), $actor, true);
            case '/admin/marketplace:select_theme':
                $key = $this->input('theme');
                if (!ExtensionManager::bundledTheme($key)) throw new InvalidArgumentException();
                SiteAppearanceSettings::write($db, $site, 'owner_theme', $key);
                break;
            case '/admin/redirects:save':
                $source = rtrim($this->input('source'), '/');
                $target = $this->input('target');
                if (!str_starts_with($target, '/') || !in_array($this->input('code'), ['301','302','307','308'], true)
                    || preg_match('~^/(admin|api|install|login|logout|auth|health|uploads|assets)(/|$)~', $source)) {
                    throw new InvalidArgumentException();
                }
                (new SiteScopedContentRepository($db, $site))->saveRedirect($actor, $source, $target, (int)$this->input('code'));
                break;
            case '/admin/redirects:delete':
                $stmt = $db->prepare('DELETE FROM cms_redirects WHERE site_id=:site AND id=:id');
                $stmt->execute(['site'=>$site,'id'=>$this->input('id')]);
                if ($stmt->rowCount() !== 1) throw new InvalidArgumentException();
                break;
            case '/admin/site-health:flush':
                break;
            default:
                throw new InvalidArgumentException();
        }
        PageCacheService::flushAll();
        return [];
    }
}
