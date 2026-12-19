<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use InvalidArgumentException;
use Throwable;
use VazinCMS\{Access, Audit, Auth, Database, Security, SiteContext, SiteScopeMode, View, WidgetService};

final class WidgetAdminController
{
    public function index(): void
    {
        $pdo = Database::connection();
        $user = SiteScopeMode::active($pdo) ? Auth::requireUser(['owner']) : Access::require('content');
        $siteId = SiteContext::id();
        header('Cache-Control: no-store');
        $error = false;
        $saved = isset($_GET['saved']);
        $areas = WidgetService::areas();
        $types = array_intersect_key(WidgetService::types(), array_flip(WidgetService::DISPLAY_TYPES));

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
                $action = $_POST['action'] ?? 'save';
                if ($action === 'delete') {
                    $id = (int) filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                    if ($id < 1) throw new InvalidArgumentException('Widget unavailable');
                    WidgetService::delete($pdo, $siteId, $id);
                } elseif ($action === 'save') {
                    $data = array_intersect_key($_POST, array_flip([
                        'widget_type', 'area_key', 'title', 'locale', 'position', 'limit', 'text', 'cta_label', 'cta_url',
                    ]));
                    foreach ($data as $field => $value) {
                        if (!is_string($value)) throw new InvalidArgumentException('Invalid input');
                        $data[$field] = trim($value);
                    }
                    if (!isset($types[$data['widget_type'] ?? ''], $areas[$data['area_key'] ?? ''])
                        || !in_array($data['locale'] ?? 'all', ['all', 'fa', 'en', 'ar', 'ru'], true)
                        || (($data['cta_url'] ?? '') !== '' && !WidgetService::validLink($data['cta_url']))
                        || ($data['widget_type'] === 'text_box' && ($data['text'] ?? '') === ''
                            && ($data['title'] ?? '') === '' && ($data['cta_url'] ?? '') === '')) {
                        throw new InvalidArgumentException('Invalid widget');
                    }
                    $id = WidgetService::save($pdo, $siteId, $data);
                } else {
                    throw new InvalidArgumentException('Invalid action');
                }
                try {
                    Audit::log($action === 'delete' ? 'cms.widget_deleted' : 'cms.widget_saved',
                        'تغییر ابزارک', (int) $user['id'], ['site_id' => $siteId, 'widget_id' => $id]);
                } catch (Throwable) {
                    error_log('[VazinCMS] Widget audit unavailable');
                }
                header('Location: /admin/widgets?saved=1', true, 303);
                return;
            } catch (Throwable) {
                http_response_code(422);
                $error = true;
            }
        }

        $widgets = WidgetService::listAll($pdo, $siteId);
        $title = 'ابزارک‌ها';
        View::render('widgets', compact('user', 'areas', 'types', 'widgets', 'error', 'saved', 'title'));
    }
}
