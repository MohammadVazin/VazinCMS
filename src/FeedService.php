<?php
declare(strict_types=1);

namespace VazinCMS;

use PDO;

final class FeedService
{
    /**
     * @return list<array<string,mixed>>
     */
    public static function recentPosts(PDO $pdo, int $siteId, ?string $locale = null, int $limit = 25): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $limit = max(1, min(100, $limit));
        if (SiteScopeMode::active($pdo)) {
            if ($locale !== null && $locale !== '') {
                $stmt = $pdo->prepare("SELECT id, locale, slug, title, body, meta_description, published_at, created_at, updated_at FROM cms_pages WHERE site_id = :site AND locale = :locale AND content_type = 'post' AND status = 'published' AND trash_status = 'active' AND (published_at IS NULL OR published_at <= :now) ORDER BY id DESC LIMIT {$limit}");
                $stmt->execute(['site' => $siteId, 'locale' => $locale, 'now' => $now]);
            } else {
                $stmt = $pdo->prepare("SELECT id, locale, slug, title, body, meta_description, published_at, created_at, updated_at FROM cms_pages WHERE site_id = :site AND content_type = 'post' AND status = 'published' AND trash_status = 'active' AND (published_at IS NULL OR published_at <= :now) ORDER BY id DESC LIMIT {$limit}");
                $stmt->execute(['site' => $siteId, 'now' => $now]);
            }
        } else {
            if ($locale !== null && $locale !== '') {
                $stmt = $pdo->prepare("SELECT id, locale, slug, title, body, meta_description, published_at, created_at, updated_at FROM cms_pages WHERE locale = :locale AND content_type = 'post' AND status = 'published' AND trash_status = 'active' AND (published_at IS NULL OR published_at <= :now) ORDER BY id DESC LIMIT {$limit}");
                $stmt->execute(['locale' => $locale, 'now' => $now]);
            } else {
                $stmt = $pdo->prepare("SELECT id, locale, slug, title, body, meta_description, published_at, created_at, updated_at FROM cms_pages WHERE content_type = 'post' AND status = 'published' AND trash_status = 'active' AND (published_at IS NULL OR published_at <= :now) ORDER BY id DESC LIMIT {$limit}");
                $stmt->execute(['now' => $now]);
            }
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function renderRss(PDO $pdo, int $siteId, string $siteName, string $baseUrl, ?string $locale = null): string
    {
        $baseUrl = self::normalizeBaseUrl($baseUrl);
        $posts = self::recentPosts($pdo, $siteId, $locale, 30);
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $lang = $locale ?: 'fa';

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n<channel>\n";
        $xml .= '  <title>' . $esc($siteName) . "</title>\n";
        $xml .= '  <link>' . $esc($baseUrl . '/' . $lang) . "</link>\n";
        $xml .= '  <description>' . $esc('آخرین نوشته‌های ' . $siteName) . "</description>\n";
        $xml .= '  <language>' . $esc($lang) . "</language>\n";
        $xml .= '  <generator>VazinCMS ' . $esc(Version::current()) . "</generator>\n";
        $xml .= '  <atom:link href="' . $esc($baseUrl . '/feed') . '" rel="self" type="application/rss+xml"/>' . "\n";

        foreach ($posts as $p) {
            $url = $baseUrl . '/' . $p['locale'] . '/page/' . $p['slug'];
            $summary = trim((string) ($p['meta_description'] ?? ''));
            if ($summary === '') {
                $summary = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($p['body'] ?? ''))) ?? ''), 0, 280);
            }
            $ts = strtotime((string) ($p['published_at'] ?: $p['created_at'] ?: 'now')) ?: time();
            $xml .= "  <item>\n";
            $xml .= '    <title>' . $esc((string) $p['title']) . "</title>\n";
            $xml .= '    <link>' . $esc($url) . "</link>\n";
            $xml .= '    <guid isPermaLink="true">' . $esc($url) . "</guid>\n";
            $xml .= '    <pubDate>' . gmdate(DATE_RSS, $ts) . "</pubDate>\n";
            $xml .= '    <description>' . $esc($summary) . "</description>\n";
            $xml .= "  </item>\n";
        }
        $xml .= "</channel>\n</rss>\n";
        return $xml;
    }

    public static function renderJsonFeed(PDO $pdo, int $siteId, string $siteName, string $baseUrl, ?string $locale = null): string
    {
        $baseUrl = self::normalizeBaseUrl($baseUrl);
        $posts = self::recentPosts($pdo, $siteId, $locale, 30);
        $items = [];
        foreach ($posts as $p) {
            $url = $baseUrl . '/' . $p['locale'] . '/page/' . $p['slug'];
            $ts = strtotime((string) ($p['published_at'] ?: $p['created_at'] ?: 'now')) ?: time();
            $items[] = [
                'id' => $url,
                'url' => $url,
                'title' => (string) $p['title'],
                'summary' => (string) ($p['meta_description'] ?: mb_substr(strip_tags((string) ($p['body'] ?? '')), 0, 240)),
                'content_text' => (string) ($p['body'] ?? ''),
                'language' => (string) $p['locale'],
                'date_published' => gmdate('c', $ts),
            ];
        }
        return (string) json_encode([
            'version' => 'https://jsonfeed.org/version/1.1',
            'title' => $siteName,
            'home_page_url' => $baseUrl . '/',
            'feed_url' => $baseUrl . '/feed.json',
            'items' => $items,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    private static function normalizeBaseUrl(string $baseUrl): string
    {
        $baseUrl = rtrim($baseUrl, '/');
        if ($baseUrl !== '') {
            return $baseUrl;
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = preg_replace('/[^a-zA-Z0-9.:-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        return $scheme . '://' . $host;
    }
}
