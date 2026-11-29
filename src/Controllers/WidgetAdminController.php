<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use Throwable;
use VazinCMS\{Access, Audit, Database, Security, SiteContext, View, WidgetService};

final class WidgetAdminController
{
    public function index(): void
    {
        $user = Access::require('content');
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        $error = null;
        $message = isset($_GET['saved']) ? 'ابزارک‌ها با موفقیت به‌روزرسانی شدند.' : null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $action = (string) ($_POST['action'] ?? 'save');
            try {
                if ($action === 'delete') {
                    $id = (int) ($_POST['id'] ?? 0);
                    WidgetService::delete($pdo, $siteId, $id);
                    Audit::log('cms.widget_deleted', 'ابزارک حذف شد', (int) $user['id'], ['widget_id' => $id]);
                } else {
                    $id = WidgetService::save($pdo, $siteId, $_POST);
                    Audit::log('cms.widget_saved', 'ابزارک ذخیره شد', (int) $user['id'], ['widget_id' => $id]);
                }
                header('Location: /admin/widgets?saved=1');
                return;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $areas = WidgetService::areas();
        $types = WidgetService::types();
        $widgets = WidgetService::listAll($pdo, $siteId);
        $title = 'ابزارک‌ها و سایدبارها';
        View::render('widgets', compact('user', 'areas', 'types', 'widgets', 'error', 'message', 'title'));
    }
}
