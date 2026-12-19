<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use InvalidArgumentException;
use Throwable;
use VazinCMS\{Access, Audit, Auth, BlueprintManager, CacheStore, Database, DatabaseTransaction, ExtensionManager, PageCacheService, PortableBackupService, PublicationScheduler, RedirectManager, RuntimePaths, Security, SiteContext, SiteDesign, SiteScopeMode, Version, View, Webhook};

final class PlatformToolsController
{
    public function customizer(): void
    {
        $user = Auth::requireUser(['owner', 'admin']);
        $pdo = Database::connection();
        header('Cache-Control: no-store');
        if (SiteScopeMode::active($pdo)) {
            http_response_code(403);
            return;
        }
        $actor = (int) $user['id'];
        $designService = new SiteDesign($pdo, SiteContext::id());
        $designState = $designService->read($actor);
        $themes = array_values(array_filter(ExtensionManager::all(), static fn(array $ext): bool =>
            $ext['extension_type'] === 'theme' && $ext['source'] === 'bundled' && $ext['status'] !== 'removed'));
        $settings = $pdo->query("SELECT setting_key, setting_value FROM cms_settings
            WHERE setting_key IN ('site_name','site_tagline','primary_color','footer_text')")->fetchAll(\PDO::FETCH_KEY_PAIR);
        $limits = ['site_name' => 160, 'site_tagline' => 240, 'primary_color' => 7, 'footer_text' => 500];
        $error = null;
        $saved = isset($_GET['saved']);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $saved = false;
            try {
                Security::verifyCsrf();
            } catch (Throwable) {
                http_response_code(419);
                View::render('error', ['title' => 'درخواست نامعتبر', 'message' => 'فرم را دوباره باز کنید.']);
                return;
            }
            try {
                $action = $_POST['action'] ?? 'save_design';
                if ($action === 'activate_theme') {
                    if ($user['role'] !== 'owner') {
                        http_response_code(403);
                        return;
                    }
                    $themeKey = strtolower(trim((string) ($_POST['theme_key'] ?? '')));
                    if (!in_array($themeKey, array_column($themes, 'extension_key'), true)) {
                        throw new InvalidArgumentException('invalid_theme');
                    }
                    ExtensionManager::activate($themeKey);
                } elseif ($action === 'save_design' && isset($_POST['design_values'])) {
                    // The advanced design owns a separate, versioned transaction.
                    // Never overwrite stale edits with a version read during POST.
                    if (!is_array($_POST['design_values']) || array_intersect_key($_POST, $limits)) {
                        throw new InvalidArgumentException('invalid_design');
                    }
                    $designService->save($actor, $_POST['design_values'], (string) ($_POST['design_version'] ?? ''));
                } elseif ($action === 'save_design') {
                    $changes = [];
                    foreach ($limits as $key => $limit) {
                        if (!is_string($_POST[$key] ?? null) || mb_strlen($_POST[$key]) > $limit) {
                            throw new InvalidArgumentException('invalid_customizer_field');
                        }
                        $changes[$key] = trim($_POST[$key]);
                    }
                    $settings = $changes;
                    if ($changes['site_name'] === '') {
                        throw new InvalidArgumentException('invalid_site_name');
                    }
                    SiteDesign::validate(['primary' => $changes['primary_color']] + SiteDesign::defaults());
                    DatabaseTransaction::immediate($pdo, static function () use ($pdo, $changes): void {
                        $write = $pdo->prepare('INSERT INTO cms_settings(setting_key,setting_value) VALUES(?,?)
                            ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value,updated_at=CURRENT_TIMESTAMP');
                        foreach ($changes as $key => $value) {
                            $write->execute([$key, $value]);
                        }
                    });
                } else {
                    throw new InvalidArgumentException('invalid_customizer_action');
                }
                try {
                    CacheStore::invalidateTag('settings');
                    PageCacheService::flushAll();
                    if ($action === 'activate_theme') {
                        Audit::log('cms.theme_switched', 'قالب فعال سایت تغییر کرد', $actor, ['theme' => $themeKey]);
                    } else {
                        Audit::log('cms.customizer_saved', 'تنظیمات سفارشی‌ساز زنده ذخیره شد', $actor);
                    }
                } catch (Throwable) {
                    error_log('[VazinCMS customizer] post-save cache or audit unavailable');
                }
                header('Location: /admin/customizer?saved=1', true, 303);
                return;
            } catch (Throwable $e) {
                $error = $e->getMessage() === 'design_changed' ? 'conflict' : 'invalid';
                http_response_code($error === 'conflict' ? 409 : 422);
            }
        }

        $title = 'سفارشی‌سازی ظاهر';
        View::render('customizer', compact('user', 'settings', 'designState', 'themes', 'error', 'saved', 'title'));
    }

    public function marketplace(): void
    {
        $user = Auth::requireUser(['owner', 'admin']);
        $pdo = Database::connection();
        header('Cache-Control: no-store');
        $error = false;
        $saved = isset($_GET['saved']);
        $canManage = $user['role'] === 'owner' && !SiteScopeMode::active($pdo);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $saved = false;
            if (!$canManage) {
                http_response_code(403);
                return;
            } else {
                try {
                    Security::verifyCsrf();
                } catch (Throwable) {
                    http_response_code(419);
                    View::render('error', ['title' => 'درخواست نامعتبر', 'message' => 'فرم را دوباره باز کنید.']);
                    return;
                }
                try {
                    $action = (string) ($_POST['action'] ?? '');
                    $key = strtolower(trim((string) ($_POST['extension_key'] ?? '')));
                    if ($action === 'activate') {
                        ExtensionManager::activate($key);
                    } elseif ($action === 'deactivate') {
                        ExtensionManager::deactivate($key);
                    } elseif ($action === 'install_zip') {
                        ExtensionManager::installUploadedFile((array) ($_FILES['package'] ?? []));
                    } else {
                        throw new InvalidArgumentException('invalid_marketplace_action');
                    }
                    CacheStore::invalidateTag('settings');
                    PageCacheService::flushAll();
                    header('Location: /admin/marketplace?saved=1', true, 303);
                    return;
                } catch (Throwable) {
                    http_response_code(422);
                    $error = true;
                }
            }
        }

        $extensions = array_filter(ExtensionManager::all(), static fn(array $ext): bool => $ext['status'] !== 'removed');
        $blueprints = BlueprintManager::catalog();
        $title = 'بازار افزونه‌ها';
        View::render('marketplace', compact('user', 'extensions', 'blueprints', 'canManage', 'error', 'saved', 'title'));
    }

    public function redirects(): void
    {
        $user = Access::require('content');
        $pdo = Database::connection();
        $error = null;
        $message = isset($_GET['saved']) ? 'تغییرمسیر با موفقیت ثبت شد.' : null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $action = (string) ($_POST['action'] ?? 'save');
            try {
                if ($action === 'delete' && !SiteScopeMode::active($pdo)) {
                    $id = (int) ($_POST['id'] ?? 0);
                    $pdo->prepare('DELETE FROM cms_redirects WHERE id = :id')->execute(['id' => $id]);
                    Audit::log('cms.redirect_deleted', 'تغییرمسیر حذف شد', (int) $user['id'], ['id' => $id]);
                } else {
                    RedirectManager::save(
                        $pdo,
                        (string) ($_POST['source_path'] ?? ''),
                        (string) ($_POST['target_url'] ?? ''),
                        (int) ($_POST['status_code'] ?? 301),
                        (int) $user['id']
                    );
                    Audit::log('cms.redirect_saved', 'تغییرمسیر ثبت شد', (int) $user['id'], ['source' => $_POST['source_path'] ?? '']);
                }
                PageCacheService::flushAll();
                header('Location: /admin/redirects?saved=1');
                return;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $redirects = SiteScopeMode::active($pdo)
            ? []
            : $pdo->query('SELECT * FROM cms_redirects ORDER BY hits DESC, id DESC LIMIT 300')->fetchAll(\PDO::FETCH_ASSOC);
        $title = 'مدیریت تغییرمسیرها (Redirects 301/302)';
        View::render('redirects', compact('user', 'redirects', 'error', 'message', 'title'));
    }

    public function siteHealth(): void
    {
        $user = Access::require('system');
        $pdo = Database::connection();
        $message = null;
        $error = null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $action = (string) ($_POST['action'] ?? '');
            try {
                if ($action === 'flush_cache') {
                    PageCacheService::flushAll();
                    CacheStore::flush();
                    $message = 'تمامی کش‌های صفحه و داده با موفقیت پاک‌سازی شدند.';
                } elseif ($action === 'run_cron') {
                    $publishedCount = PublicationScheduler::publishDue($pdo);
                    $message = 'زمان‌بند سامانه اجرا شد (' . $publishedCount . ' نوشته زمان‌بندی‌شده منتشر گردید).';
                }
                Audit::log('cms.site_health_action', 'عملیات نگهداری سلامت سایت انجام شد', (int) $user['id'], ['action' => $action]);
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $extensions = ['sodium','openssl','curl','zip'];
        $missing = array_filter($extensions, static fn(string $name): bool => !extension_loaded($name));
        $writable = is_writable(RuntimePaths::storage()) && is_writable(RuntimePaths::uploads());
        $cache = PageCacheService::enabled();
        $checks = [
            ['label' => 'نسخه هسته VazinCMS', 'status' => 'good', 'detail' => Version::current()],
            ['label' => 'نسخه مفسر PHP', 'status' => version_compare(PHP_VERSION, '8.2.0', '>=') ? 'good' : 'critical', 'detail' => PHP_VERSION],
            ['label' => 'درایور پایگاه‌داده فعال', 'status' => 'good', 'detail' => strtoupper((string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME))],
            ['label' => 'افزونه‌های موردنیاز', 'status' => $missing ? 'warning' : 'good', 'detail' => implode(', ', $missing ?: $extensions)],
            ['label' => 'کش تمام‌صفحه', 'status' => $cache ? 'good' : 'warning', 'detail' => $cache ? 'فعال' : 'غیرفعال'],
            ['label' => 'فضای ذخیره‌سازی و رسانه قابل نوشتن', 'status' => $writable ? 'good' : 'critical', 'detail' => $writable ? 'آماده' : 'نیازمند بررسی'],
        ];
        if (($user['role'] ?? '') === 'owner' && \VazinCMS\CoreUpdateBridge::configured()) {
            $ready = \VazinCMS\CoreUpdateBridge::available();
            $checks[] = ['label'=>'ارتباط با سرویس ارتقا', 'status'=>$ready ? 'good' : 'warning',
                'detail'=>$ready ? 'آماده' : 'نیازمند بررسی'];
        }
        $goodCount = count(array_filter($checks, static fn(array $c): bool => $c['status'] === 'good'));
        $score = (int) round(($goodCount / max(1, count($checks))) * 100);

        $counts = [
            'pages' => (int) $pdo->query("SELECT COUNT(*) FROM cms_pages WHERE trash_status='active'")->fetchColumn(),
            'media' => (int) $pdo->query('SELECT COUNT(*) FROM cms_media')->fetchColumn(),
            'modules' => count(ExtensionManager::activeModules()),
            'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        ];
        $title = 'سلامت سایت، کش و زمان‌بند';
        View::render('site-health', compact('user', 'checks', 'score', 'counts', 'message', 'error', 'title'));
    }

    public function webhooks(): void
    {
        $user = Auth::requireUser(['owner', 'admin']);
        $pdo = Database::connection();
        $error = null;
        $message = isset($_GET['saved']) ? 'تنظیمات وب‌هوک ذخیره شد.' : null;
        $availableEvents = array_values(array_unique(array_merge(Webhook::events(), [
            'content.saved', 'commerce.order_created', 'lms.enrolled', 'booking.created', 'forms.submitted', 'comments.submitted',
        ])));

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $action = (string) ($_POST['action'] ?? 'create');
            try {
                if ($action === 'delete') {
                    $id = (int) ($_POST['id'] ?? 0);
                    $pdo->prepare('DELETE FROM webhook_endpoints WHERE id = :id')->execute(['id' => $id]);
                } elseif ($action === 'toggle') {
                    $id = (int) ($_POST['id'] ?? 0);
                    $pdo->prepare('UPDATE webhook_endpoints SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = :id')->execute(['id' => $id]);
                } else {
                    $url = trim((string) ($_POST['url'] ?? ''));
                    Webhook::validateUrl($url);
                    $secret = bin2hex(random_bytes(24));
                    $protected = Webhook::protect($secret);
                    $selectedEvents = array_values(array_intersect($availableEvents, (array) ($_POST['events'] ?? ['webhook.test'])));
                    if ($selectedEvents === []) {
                        $selectedEvents = ['webhook.test'];
                    }
                    $pdo->prepare('INSERT INTO webhook_endpoints(name, url, secret_encrypted, events, is_active) VALUES(:name, :url, :sec, :ev, 1)')->execute([
                        'name' => mb_substr(trim((string) ($_POST['name'] ?? 'مقصد وب‌هوک')), 0, 120),
                        'url' => $url,
                        'sec' => $protected,
                        'ev' => json_encode($selectedEvents, JSON_UNESCAPED_UNICODE),
                    ]);
                }
                Audit::log('cms.webhook_changed', 'وب‌هوک تغییر کرد', (int) $user['id']);
                header('Location: /admin/webhooks?saved=1');
                return;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $endpoints = [];
        $deliveries = [];
        try {
            $endpoints = $pdo->query('SELECT id, name, url, events, is_active, created_at FROM webhook_endpoints ORDER BY id DESC LIMIT 50')->fetchAll(\PDO::FETCH_ASSOC);
            $deliveries = $pdo->query('SELECT id, endpoint_id, event_type, status, response_code, created_at FROM webhook_deliveries ORDER BY id DESC LIMIT 30')->fetchAll(\PDO::FETCH_ASSOC);
        } catch (Throwable) {
        }
        $title = 'وب‌هوک‌ها و اتوماسیون رویدادها';
        View::render('webhooks', compact('user', 'endpoints', 'deliveries', 'availableEvents', 'error', 'message', 'title'));
    }

    public function backup(): void
    {
        $user = Auth::requireUser(['owner', 'admin']);
        header('Cache-Control: no-store, private');
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'POST'], true)) {
            http_response_code(405);
            header('Allow: GET, POST');
            return;
        }
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        $error = null;
        $stats = $_SESSION['backup_result'] ?? null;
        unset($_SESSION['backup_result']);

        if ($method === 'POST') {
            $stats = null;
            $action = $_POST['action'] ?? '';
            try {
                Security::verifyCsrfToken(is_string($_POST['_csrf'] ?? null) ? $_POST['_csrf'] : '');
                if ($action === 'export_json') {
                    $json = json_encode(PortableBackupService::exportBundle($pdo, $siteId),
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    Audit::log('cms.backup_exported', 'خروجی پرتابل سایت دریافت شد', (int) $user['id']);
                    header('Content-Type: application/json; charset=utf-8');
                    header('Content-Disposition: attachment; filename="vazincms-export-' . gmdate('Ymd-His') . '.json"');
                    echo $json;
                    return;
                }
                $file = $_FILES['backup_file'] ?? [];
                $limit = 10 * 1024 * 1024;
                if ($action !== 'import_json' || ($_POST['confirm'] ?? null) !== '1'
                    || ($file['error'] ?? null) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > $limit
                    || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
                    throw new InvalidArgumentException('Invalid content restore request');
                }
                $raw = file_get_contents($file['tmp_name'], false, null, 0, $limit + 1);
                if ($raw === false) throw new InvalidArgumentException('Unreadable content backup');
                $stats = PortableBackupService::importBundle($pdo, $siteId, $raw, (int)$user['id'], true);
                try {
                    Audit::log('cms.backup_imported', 'بسته پشتیبان پرتابل درون‌ریزی شد', (int) $user['id'], $stats);
                } catch (Throwable) {
                    // The import transaction has committed. Do not invite a second restore.
                    error_log('[VazinCMS] Content restored but audit entry unavailable');
                }
                $_SESSION['backup_result'] = $stats;
                header('Location: /admin/backup', true, 303);
                return;
            } catch (Throwable $e) {
                if (http_response_code() === 419) {
                    $error = 'expired';
                } else {
                    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
                    $error = $action === 'export_json' ? 'export' : 'restore';
                    error_log('[VazinCMS] Content backup: ' . get_class($e));
                }
            }
        }

        $title = 'پشتیبان‌گیری، بازیابی و ارتقا';
        View::render('backup', compact('user', 'error', 'stats', 'title'));
    }
}
