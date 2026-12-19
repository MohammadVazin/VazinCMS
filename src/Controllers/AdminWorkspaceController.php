<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use PDO;
use VazinCMS\Auth;
use VazinCMS\Database;
use VazinCMS\SiteContext;
use VazinCMS\SiteScopeMode;
use VazinCMS\View;

/**
 * Read-only CMS landing page. This is deliberately single-site-only until
 * the tenant-scoped query and authorization rollout has independently passed.
 */
final class AdminWorkspaceController
{
    public function index(): void
    {
        $user = Auth::requireUser(['owner', 'admin', 'support']);
        // Support can link an explicitly provisioned account to Vazin ID,
        // but must not see or mutate editorial data without content permission.
        if (($user['role'] ?? '') === 'support') {
            View::render('admin-support', ['user' => $user, 'title' => 'پیشخوان پشتیبانی']);
            return;
        }
        $pdo = Database::connection();

        $siteCount = (int) $pdo->query('SELECT COUNT(*) FROM cms_sites')->fetchColumn();
        if ($siteCount !== 1) {
            http_response_code(409);
            View::render('error', [
                'title' => 'پیشخوان نیازمند جداسازی سایت‌هاست',
                'message' => 'داشبورد تجمیعی چندسایتی تا تأیید مجوزها و جداسازی داده‌ها فعال نمی‌شود.',
            ]);
            return;
        }

        // The legacy editor keeps private, scheduled and review posts in the
        // draft bucket for public visibility. The scoped workflow may instead
        // record a review state directly on the page. Count and label alike.
        // Older sites may not yet have initialized the optional metadata table.
        $site = SiteContext::id();
        $scoped = SiteScopeMode::active($pdo);
        $hasMeta = (bool)$pdo->query($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "SELECT 1 FROM sqlite_master WHERE type='table' AND name='cms_post_meta'"
            : "SELECT 1 FROM information_schema.tables WHERE table_schema=current_schema() AND table_name='cms_post_meta'"
        )->fetchColumn();
        $join = $hasMeta ? 'LEFT JOIN cms_post_meta m ON m.page_id=p.id AND m.site_id=:meta_site' : '';
        $metaState = $hasMeta
            ? "WHEN m.editorial_state IN ('private','scheduled','pending_review') THEN m.editorial_state" : '';
        $pages = "SELECT p.id,p.title,p.locale,p.content_type,p.updated_at,
                    CASE WHEN p.status='published' THEN 'published'
                         $metaState
                         WHEN p.editorial_state IN ('in_review','approved','scheduled','rejected') THEN p.editorial_state
                         ELSE p.status END AS status
                  FROM cms_pages p $join WHERE p.trash_status='active'"
                  . ($scoped ? ' AND p.site_id=:site' : '');
        $params = $scoped ? ['site' => $site] : [];
        if ($hasMeta) $params['meta_site'] = $site;
        $totals = $pdo->prepare(
            "SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status='published' THEN 1 ELSE 0 END),0) AS published,
                COALESCE(SUM(CASE WHEN status='draft' THEN 1 ELSE 0 END),0) AS drafts
             FROM ($pages) AS visible_pages"
        );
        $totals->execute($params);
        $stats = $totals->fetch(PDO::FETCH_ASSOC);
        $media = $pdo->prepare('SELECT COUNT(*) FROM cms_media' . ($scoped ? ' WHERE site_id=:site' : ''));
        $media->execute($scoped ? ['site' => $site] : []);
        $stats['media'] = (int)$media->fetchColumn();
        $latest = $pdo->prepare($pages . ' ORDER BY p.updated_at DESC,p.id DESC LIMIT 6');
        $latest->execute($params);
        $recent = $latest->fetchAll(PDO::FETCH_ASSOC);
        View::render('admin-home', [
            'user' => $user,
            'stats' => $stats,
            'recent' => $recent,
            'title' => 'پیشخوان',
        ]);
    }
}
