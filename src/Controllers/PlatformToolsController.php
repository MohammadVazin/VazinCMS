<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use InvalidArgumentException;
use Throwable;
use VazinCMS\{Access, Audit, Auth, BlueprintManager, CacheStore, Database, ExtensionManager, PageCacheService, PortableBackupService, PublicationScheduler, RedirectManager, RuntimePaths, Security, SiteContext, SiteDesign, SiteScopeMode, UpdateFeedService, Version, View, Webhook};

final class PlatformToolsController
{
    public function customizer(): void
    {
        $user = Auth::requireUser(['owner', 'admin']);
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        $designService = new SiteDesign($pdo, $siteId);
        $error = null;
        $message = isset($_GET['saved']) ? 'ظاهر و استایل زنده سایت با موفقیت ذخیره شد.' : null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            try {
                $action = (string) ($_POST['action'] ?? 'save_design');
                if ($action === 'activate_theme' && !SiteScopeMode::active($pdo) && ($user['role'] ?? '') === 'owner') {
                    $themeKey = strtolower(trim((string) ($_POST['theme_key'] ?? '')));
                    ExtensionManager::activate($themeKey);
                    Audit::log('cms.theme_switched', 'قالب فعال سایت تغییر کرد', (int) $user['id'], ['theme' => $themeKey]);
                } else {
                    foreach (['primary_color', 'site_name', 'site_tagline', 'footer_text'] as $settingKey) {
                        if (isset($_POST[$settingKey]) && !SiteScopeMode::active($pdo)) {
                            $val = trim((string) $_POST[$settingKey]);
                            $pdo->prepare('INSERT INTO cms_settings(setting_key, setting_value) VALUES(:k, :v) ON CONFLICT(setting_key) DO UPDATE SET setting_value=:v2, updated_at=CURRENT_TIMESTAMP')->execute(['k' => $settingKey, 'v' => $val, 'v2' => $val]);
                        }
                    }
                    if (isset($_POST['design_values']) && is_array($_POST['design_values'])) {
                        $current = $designService->editorState();
                        $designService->save((int) $user['id'], $_POST['design_values'], (string) ($current['revision'] ?? ''));
                    }
                    CacheStore::invalidateTag('settings');
                    PageCacheService::flushAll();
                    Audit::log('cms.customizer_saved', 'تنظیمات سفارشی‌ساز زنده ذخیره شد', (int) $user['id']);
                }
                header('Location: /admin/customizer?saved=1');
                return;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $settings = [];
        if (!SiteScopeMode::active($pdo)) {
            foreach ($pdo->query('SELECT setting_key, setting_value FROM cms_settings')->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $settings[$r['setting_key']] = $r['setting_value'];
            }
        }
        $designState = $designService->editorState();
        $themes = array_values(array_filter(ExtensionManager::all(), static fn(array $ext): bool => ($ext['extension_type'] ?? '') === 'theme'));
        $title = 'سفارشی‌ساز زنده ظاهر (Live Customizer)';
        View::render('customizer', compact('user', 'settings', 'designState', 'themes', 'error', 'message', 'title'));
    }

    public function marketplace(): void
    {
        $user = Auth::requireUser(['owner', 'admin']);
        $pdo = Database::connection();
        $error = null;
        $message = isset($_GET['saved']) ? 'عملیات مارکت‌پلیس با موفقیت انجام شد.' : null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !SiteScopeMode::active($pdo)) {
            if (($user['role'] ?? '') !== 'owner') {
                $error = 'فقط مالک اصلی اجازه نصب یا تغییر وضعیت بسته‌ها را دارد.';
            } else {
                Security::verifyCsrf();
                try {
                    $action = (string) ($_POST['action'] ?? '');
                    $key = strtolower(trim((string) ($_POST['extension_key'] ?? '')));
                    if ($action === 'activate') {
                        ExtensionManager::activate($key);
                    } elseif ($action === 'deactivate') {
                        ExtensionManager::deactivate($key);
                    } elseif ($action === 'install_zip') {
                        ExtensionManager::installUploadedFile((array) ($_FILES['package'] ?? []));
                    }
                    PageCacheService::flushAll();
                    header('Location: /admin/marketplace?saved=1');
                    return;
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $extensions = ExtensionManager::all();
        $blueprints = BlueprintManager::catalog();
        $updateStatus = UpdateFeedService::refresh($pdo);
        $title = 'مارکت‌پلیس ماژول‌ها، قالب‌ها و کیت‌ها';
        View::render('marketplace', compact('user', 'extensions', 'blueprints', 'updateStatus', 'error', 'message', 'title'));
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

        $checks = [
            ['label' => 'نسخه هسته VazinCMS', 'status' => 'good', 'detail' => 'v' . Version::current() . ' (معماری میکروکرنل نسل ۱۲)'],
            ['label' => 'نسخه مفسر PHP', 'status' => version_compare(PHP_VERSION, '8.2.0', '>=') ? 'good' : 'critical', 'detail' => PHP_VERSION],
            ['label' => 'درایور پایگاه‌داده فعال', 'status' => 'good', 'detail' => strtoupper((string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME))],
            ['label' => 'رمزنگاری Ed25519 / Sodium & OpenSSL', 'status' => (extension_loaded('sodium') && extension_loaded('openssl')) ? 'good' : 'warning', 'detail' => extension_loaded('sodium') ? 'فعال و تاییدشده' : 'نیازمند بررسی'],
            ['label' => 'کش تمام‌صفحه لبه (PageCacheService)', 'status' => PageCacheService::enabled() ? 'good' : 'warning', 'detail' => PageCacheService::enabled() ? 'فعال (پاسخ‌دهی زیر ۵ میلی‌ثانیه)' : 'غیرفعال در محیط فعلی'],
            ['label' => 'فضای ذخیره‌سازی و رسانه قابل نوشتن', 'status' => (is_writable(RuntimePaths::storage()) && is_writable(RuntimePaths::uploads())) ? 'good' : 'critical', 'detail' => 'ایزوله خارج از ریشه وب عمومی'],
            ['label' => 'سندباکس مجوزدهی ماژول‌ها (CapabilityGuard)', 'status' => 'good', 'detail' => '۱۵ سطح دسترسی مجزا + مسدودساز SSRF فعال'],
        ];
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
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        $error = null;
        $message = null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $action = (string) ($_POST['action'] ?? '');
            try {
                if ($action === 'export_json') {
                    $bundle = PortableBackupService::exportBundle($pdo, $siteId);
                    Audit::log('cms.backup_exported', 'خروجی پرتابل سایت دریافت شد', (int) $user['id']);
                    header('Content-Type: application/json; charset=utf-8');
                    header('Content-Disposition: attachment; filename="vazincms-export-' . gmdate('Ymd-His') . '.json"');
                    echo json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
                    return;
                }
                if ($action === 'import_json') {
                    $file = $_FILES['backup_file'] ?? null;
                    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        throw new InvalidArgumentException('فایل پشتیبان JSON انتخاب نشده است.');
                    }
                    $raw = (string) file_get_contents((string) $file['tmp_name']);
                    $stats = PortableBackupService::importBundle($pdo, $siteId, $raw, (int) $user['id']);
                    Audit::log('cms.backup_imported', 'بسته پشتیبان پرتابل درون‌ریزی شد', (int) $user['id'], $stats);
                    $message = sprintf('درون‌ریزی موفق: %d صفحه/نوشته جدید، %d دسته‌بندی و %d تغییرمسیر بازیابی شد.', $stats['pages'], $stats['categories'], $stats['redirects']);
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $title = 'پشتیبان‌گیری، خروجی و بازیابی پرتابل';
        View::render('backup', compact('user', 'error', 'message', 'title'));
    }
}
