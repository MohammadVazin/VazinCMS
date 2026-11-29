<?php
declare(strict_types=1);

namespace VazinCMS;

use InvalidArgumentException;
use PDO;

final class PortableBackupService
{
    /**
     * Export portable site bundle (pages, posts, blocks, menus, taxonomies, widgets, redirects, settings).
     * Never exports user password hashes, session tokens, or secret keys.
     *
     * @return array<string,mixed>
     */
    public static function exportBundle(PDO $pdo, int $siteId): array
    {
        TaxonomyService::ensureSchema($pdo);
        WidgetService::ensureSchema($pdo);
        MenuService::ensureColumns($pdo);

        $settings = [];
        foreach ($pdo->query('SELECT setting_key, setting_value FROM cms_settings')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $k = (string) $r['setting_key'];
            if (str_contains($k, 'secret') || str_contains($k, 'token') || str_contains($k, 'key')) {
                continue;
            }
            $settings[$k] = $r['setting_value'];
        }

        $pages = $pdo->query("SELECT slug, locale, title, body, status, is_home, content_type, meta_title, meta_description, canonical_url, featured_image, og_title, og_description, schema_type, robots_index, robots_follow, published_at, block_schema_version, block_document FROM cms_pages WHERE trash_status = 'active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $menus = MenuService::listAll($pdo);
        $redirects = $pdo->query('SELECT source_path, target_url, status_code FROM cms_redirects ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
        $widgets = WidgetService::listAll($pdo, $siteId);
        $categories = TaxonomyService::listTerms($pdo, $siteId, 'category');
        $tags = TaxonomyService::listTerms($pdo, $siteId, 'tag');

        $payload = [
            'format' => 'vazincms-portable-backup/v1',
            'cms_version' => Version::current(),
            'exported_at' => gmdate('c'),
            'settings' => $settings,
            'pages' => $pages,
            'menus' => $menus,
            'categories' => $categories,
            'tags' => $tags,
            'widgets' => $widgets,
            'redirects' => $redirects,
        ];
        $payload['checksum_sha256'] = hash('sha256', (string) json_encode($payload['pages'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $payload;
    }

    /**
     * Import portable JSON bundle safely (idempotent upsert by locale+slug / source_path).
     *
     * @return array{pages:int,categories:int,redirects:int}
     */
    public static function importBundle(PDO $pdo, int $siteId, string $json, int $actorId): array
    {
        if (strlen($json) > 10 * 1024 * 1024) {
            throw new InvalidArgumentException('حجم فایل پشتیبان بیش از حد مجاز (۱۰ مگابایت) است.');
        }
        $bundle = json_decode($json, true, 64);
        if (!is_array($bundle) || ($bundle['format'] ?? '') !== 'vazincms-portable-backup/v1') {
            throw new InvalidArgumentException('فرمت بسته پشتیبان معتبر نیست.');
        }

        $stats = ['pages' => 0, 'categories' => 0, 'redirects' => 0];

        foreach ((array) ($bundle['categories'] ?? []) as $cat) {
            if (!is_array($cat) || empty($cat['name'])) continue;
            TaxonomyService::saveTerm($pdo, $siteId, [
                'taxonomy_key' => 'category',
                'locale' => (string) ($cat['locale'] ?? 'fa'),
                'name' => (string) $cat['name'],
                'slug' => (string) ($cat['slug'] ?? ''),
                'description' => (string) ($cat['description'] ?? ''),
            ]);
            $stats['categories']++;
        }

        foreach ((array) ($bundle['redirects'] ?? []) as $red) {
            if (!is_array($red) || empty($red['source_path']) || empty($red['target_url'])) continue;
            try {
                RedirectManager::save($pdo, (string) $red['source_path'], (string) $red['target_url'], (int) ($red['status_code'] ?? 301), $actorId);
                $stats['redirects']++;
            } catch (\Throwable) {
            }
        }

        foreach ((array) ($bundle['pages'] ?? []) as $p) {
            if (!is_array($p)) continue;
            $slug = strtolower(trim((string) ($p['slug'] ?? '')));
            $locale = strtolower(trim((string) ($p['locale'] ?? 'fa')));
            $title = trim((string) ($p['title'] ?? ''));
            if (!preg_match('/^[a-z0-9][a-z0-9-]{0,188}$/', $slug) || $title === '') continue;
            $chk = $pdo->prepare('SELECT id FROM cms_pages WHERE locale = :l AND slug = :s LIMIT 1');
            $chk->execute(['l' => $locale, 's' => $slug]);
            if ($chk->fetchColumn()) {
                continue;
            }
            $blockJson = (string) ($p['block_document'] ?? '');
            if ($blockJson !== '') {
                try {
                    $blockJson = BlockEditor::encode(BlockEditor::decode($blockJson));
                } catch (\Throwable) {
                    $blockJson = BlockEditor::encode(BlockEditor::legacy((string) ($p['body'] ?? '')));
                }
            }
            if (SiteScopeMode::active($pdo)) {
                $stmt = $pdo->prepare("INSERT INTO cms_pages(site_id, slug, locale, title, body, status, is_home, content_type, meta_title, meta_description, block_schema_version, block_document) VALUES(:site, :slug, :locale, :title, :body, :status, 0, :ctype, :mtitle, :mdesc, 1, :bdoc)");
                $stmt->execute([
                    'site' => $siteId,
                    'slug' => $slug,
                    'locale' => in_array($locale, ['fa', 'ar', 'en', 'ru', 'tr', 'hy', 'kk', 'tg', 'zh'], true) ? $locale : 'fa',
                    'title' => mb_substr($title, 0, 190),
                    'body' => (string) ($p['body'] ?? ''),
                    'status' => ($p['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
                    'ctype' => ($p['content_type'] ?? 'page') === 'post' ? 'post' : 'page',
                    'mtitle' => mb_substr((string) ($p['meta_title'] ?? ''), 0, 255),
                    'mdesc' => mb_substr((string) ($p['meta_description'] ?? ''), 0, 320),
                    'bdoc' => $blockJson,
                ]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO cms_pages(slug, locale, title, body, status, is_home, content_type, meta_title, meta_description, block_schema_version, block_document) VALUES(:slug, :locale, :title, :body, :status, 0, :ctype, :mtitle, :mdesc, 1, :bdoc)");
                $stmt->execute([
                    'slug' => $slug,
                    'locale' => in_array($locale, ['fa', 'ar', 'en', 'ru', 'tr', 'hy', 'kk', 'tg', 'zh'], true) ? $locale : 'fa',
                    'title' => mb_substr($title, 0, 190),
                    'body' => (string) ($p['body'] ?? ''),
                    'status' => ($p['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
                    'ctype' => ($p['content_type'] ?? 'page') === 'post' ? 'post' : 'page',
                    'mtitle' => mb_substr((string) ($p['meta_title'] ?? ''), 0, 255),
                    'mdesc' => mb_substr((string) ($p['meta_description'] ?? ''), 0, 320),
                    'bdoc' => $blockJson,
                ]);
            }
            $stats['pages']++;
        }

        PageCacheService::flushAll();
        return $stats;
    }
}
