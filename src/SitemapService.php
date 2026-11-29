<?php
declare(strict_types=1);

namespace VazinCMS;

use PDO;
use Throwable;

final class SitemapService
{
    public static function renderXml(PDO $pdo, int $siteId, string $baseUrl): string
    {
        $baseUrl = rtrim($baseUrl, '/');
        if ($baseUrl === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = preg_replace('/[^a-zA-Z0-9.:-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
            $baseUrl = $scheme . '://' . $host;
        }

        $urls = [];
        $now = gmdate('Y-m-d H:i:s');

        try {
            if (SiteScopeMode::active($pdo)) {
                $stmt = $pdo->prepare("SELECT locale, slug, is_home, updated_at, created_at FROM cms_pages WHERE site_id = :site AND status = 'published' AND trash_status = 'active' AND robots_index = 1 AND (published_at IS NULL OR published_at <= :now) ORDER BY id DESC LIMIT 2000");
                $stmt->execute(['site' => $siteId, 'now' => $now]);
            } else {
                $stmt = $pdo->prepare("SELECT locale, slug, is_home, updated_at, created_at FROM cms_pages WHERE status = 'published' AND trash_status = 'active' AND robots_index = 1 AND (published_at IS NULL OR published_at <= :now) ORDER BY id DESC LIMIT 2000");
                $stmt->execute(['now' => $now]);
            }
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $loc = !empty($row['is_home'])
                    ? $baseUrl . '/' . $row['locale']
                    : $baseUrl . '/' . $row['locale'] . '/page/' . $row['slug'];
                $lastmod = substr((string) ($row['updated_at'] ?: $row['created_at'] ?: gmdate('Y-m-d')), 0, 10);
                $urls[$loc] = ['loc' => $loc, 'lastmod' => $lastmod, 'priority' => !empty($row['is_home']) ? '1.0' : '0.8'];
            }
        } catch (Throwable) {
        }

        // Include taxonomy archives (categories & tags)
        try {
            TaxonomyService::ensureSchema($pdo);
            foreach (TaxonomyService::listTerms($pdo, $siteId, 'category') as $cat) {
                $loc = $baseUrl . '/' . $cat['locale'] . '/category/' . $cat['slug'];
                $urls[$loc] = ['loc' => $loc, 'lastmod' => gmdate('Y-m-d'), 'priority' => '0.6'];
            }
        } catch (Throwable) {
        }

        // Include active Commerce products & LMS courses
        try {
            $shopDb = new ModuleDatabase($pdo, 'vazin-commerce', $siteId);
            foreach ($shopDb->where('products', ['status' => 'active'], 'id DESC', 500) as $prod) {
                if (!empty($prod['slug'])) {
                    $loc = $baseUrl . '/shop/' . $prod['slug'];
                    $urls[$loc] = ['loc' => $loc, 'lastmod' => substr((string) ($prod['updated_at'] ?: gmdate('Y-m-d')), 0, 10), 'priority' => '0.8'];
                }
            }
        } catch (Throwable) {
        }

        try {
            $lmsDb = new ModuleDatabase($pdo, 'vazin-lms', $siteId);
            foreach ($lmsDb->where('courses', ['status' => 'published'], 'id DESC', 500) as $course) {
                if (!empty($course['slug'])) {
                    $loc = $baseUrl . '/courses/' . $course['slug'];
                    $urls[$loc] = ['loc' => $loc, 'lastmod' => substr((string) ($course['updated_at'] ?: gmdate('Y-m-d')), 0, 10), 'priority' => '0.7'];
                }
            }
        } catch (Throwable) {
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= '  <url>'
                . '<loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>'
                . '<lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</lastmod>'
                . '<priority>' . $u['priority'] . '</priority>'
                . "</url>\n";
        }
        $xml .= "</urlset>\n";
        return $xml;
    }

    public static function renderRobotsTxt(PDO $pdo, int $siteId, string $baseUrl): string
    {
        $baseUrl = rtrim($baseUrl, '/');
        if ($baseUrl === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = preg_replace('/[^a-zA-Z0-9.:-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
            $baseUrl = $scheme . '://' . $host;
        }
        $custom = '';
        try {
            if (!SiteScopeMode::active($pdo)) {
                $stmt = $pdo->prepare("SELECT setting_value FROM cms_settings WHERE setting_key = 'robots_txt_custom' LIMIT 1");
                $stmt->execute();
                $custom = trim((string) ($stmt->fetchColumn() ?: ''));
            }
        } catch (Throwable) {
        }
        if ($custom !== '') {
            return $custom . "\nSitemap: {$baseUrl}/sitemap.xml\n";
        }
        return "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /install\nDisallow: /login\nSitemap: {$baseUrl}/sitemap.xml\n";
    }
}
