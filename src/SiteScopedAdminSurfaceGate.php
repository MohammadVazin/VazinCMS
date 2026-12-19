<?php
declare(strict_types=1);

namespace VazinCMS;

final class SiteScopedAdminSurfaceGate
{
    private const AUDITED = [
        '/admin' => true,
        '/admin/pages' => true,
        '/admin/pages/autosave' => true,
        '/admin/pages/restore-trash' => true,
        '/admin/menus' => true,
        '/admin/media' => true,
        '/admin/media/picker' => true,
        '/admin/revisions' => true,
        '/admin/settings' => true,
        '/admin/seo' => true,
        '/admin/content-migration' => true,
        '/admin/extensions' => true,
        '/admin/modules' => true,
        '/admin/content-types' => true,
        '/admin/blueprints' => true,
        '/admin/commerce' => true,
        '/admin/lms' => true,
        '/admin/booking' => true,
        '/admin/forms' => true,
        '/admin/comments' => true,
        '/admin/analytics' => true,
        '/admin/memberships' => true,
    ];

    // Deliberately separate from the shared, role-agnostic route list.
    private const OWNER_TOOLS = [
        '/admin/backup', '/admin/updates', '/admin/site-health', '/admin/redirects', '/admin/webhooks',
        '/admin/marketplace', '/admin/kb', '/admin/taxonomies',
        '/admin/sliders', '/admin/campaigns',
        '/admin/customizer', '/admin/design', '/admin/layouts', '/admin/template-builder',
        '/admin/widgets', '/admin/users', '/admin/roles', '/admin/profile',
    ];

    public static function ownerTool(string $path): bool
    {
        return in_array($path, self::OWNER_TOOLS, true);
    }

    public static function standaloneOwner(\PDO $db, int $site, int $actor): bool
    {
        if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'sqlite' || !SiteScopeMode::active($db)) {
            return false;
        }
        $check = $db->prepare("SELECT 1 FROM cms_site_memberships m
            JOIN users u ON u.id=m.user_id JOIN cms_sites s ON s.id=m.site_id
            WHERE m.site_id=:site AND u.id=:actor AND m.site_role='owner'
            AND u.role='owner' AND u.status='active' AND s.status='active'
            AND (SELECT COUNT(*) FROM cms_sites)=1");
        $check->execute(['site' => $site, 'actor' => $actor]);
        return (bool) $check->fetchColumn();
    }

    public static function allowed(string $path): bool
    {
        return isset(self::AUDITED[$path]);
    }

    public static function assertPath(string $path): void
    {
        if (!self::allowed($path)) {
            throw new \RuntimeException('tenant_admin_route_unreviewed');
        }
    }
}
