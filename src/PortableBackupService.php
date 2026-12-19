<?php
declare(strict_types=1);

namespace VazinCMS;

use InvalidArgumentException;
use PDO;
use Throwable;

final class PortableBackupService
{
    private const FORMAT = 'vazincms-portable-backup/v1';
    private const SETTINGS = ['site_name', 'site_tagline', 'site_description', 'footer_text'];
    private const LOCALES = ['fa', 'ar', 'en', 'ru', 'tr', 'hy', 'kk', 'tg', 'zh'];

    public static function exportBundle(PDO $pdo, int $siteId): array
    {
        $scoped = self::scope($pdo, $siteId);
        self::prepareSchema($pdo);
        $settings = self::readSiteRows($pdo, 'SELECT setting_key, setting_value FROM cms_settings', '', 'setting_key', $scoped, $siteId);
        $pages = self::readSiteRows(
            $pdo,
            "SELECT id, slug, locale, title, body, status, is_home, content_type, meta_title, meta_description,
                    canonical_url, featured_image, og_title, og_description, schema_type, robots_index,
                    robots_follow, published_at, block_schema_version, block_document,
                    CASE WHEN EXISTS (
                        SELECT 1 FROM cms_post_meta m
                        WHERE m.site_id = :meta_site AND m.page_id = cms_pages.id
                        AND (m.post_password <> '' OR m.editorial_state = 'private')
                    ) THEN 1 ELSE 0 END AS requires_review
             FROM cms_pages",
            "trash_status = 'active'",
            'id',
            $scoped,
            $siteId,
            ['meta_site' => $siteId]
        );
        $termQuery = $pdo->prepare(
            "SELECT r.object_id, t.taxonomy_key, t.locale, t.slug
             FROM cms_v12_term_links r JOIN cms_v12_terms t ON t.id = r.term_id AND t.site_id = r.site_id
             WHERE r.site_id = :site AND r.object_type = 'page' AND t.taxonomy_key IN ('category', 'tag')
             ORDER BY r.object_id, t.taxonomy_key, t.locale, t.slug"
        );
        $termQuery->execute(['site' => $siteId]);
        $pageTerms = [];
        foreach ($termQuery->fetchAll(PDO::FETCH_ASSOC) as $term) {
            $pageTerms[(int) $term['object_id']][$term['taxonomy_key']][] = [
                'locale' => $term['locale'],
                'slug' => $term['slug'],
            ];
        }
        foreach ($pages as &$page) {
            $page['taxonomy_terms'] = $pageTerms[(int) $page['id']] ?? [];
            unset($page['id']);
            if ((int) $page['requires_review'] === 1) {
                $page['status'] = 'draft';
                $page['is_home'] = 0;
                $page['published_at'] = null;
            }
        }
        unset($page);

        $bundle = [
            'format' => self::FORMAT,
            'cms_version' => Version::current(),
            'exported_at' => gmdate('c'),
            'settings' => array_intersect_key(
                array_column($settings, 'setting_value', 'setting_key'),
                array_flip(self::SETTINGS)
            ),
            'pages' => $pages,
            'menus' => MenuService::listAll($pdo, $siteId),
            'categories' => TaxonomyService::listTerms($pdo, $siteId, 'category'),
            'tags' => TaxonomyService::listTerms($pdo, $siteId, 'tag'),
            'widgets' => WidgetService::listAll($pdo, $siteId),
            'redirects' => self::readSiteRows(
                $pdo, 'SELECT source_path, target_url, status_code FROM cms_redirects', '', 'id', $scoped, $siteId
            ),
            'checksum_sha256' => self::digest($pages),
        ];
        $bundle['bundle_sha256'] = self::digest($bundle);
        return $bundle;
    }

    public static function importBundle(PDO $pdo, int $siteId, string $json, int $actorId, bool $requireChecksums = false): array
    {
        if (strlen($json) > 10 * 1024 * 1024) {
            throw new InvalidArgumentException('حجم فایل پشتیبان بیش از حد مجاز (۱۰ مگابایت) است.');
        }
        $bundle = json_decode($json, true, 64);
        if (!is_array($bundle) || ($bundle['format'] ?? null) !== self::FORMAT) {
            throw new InvalidArgumentException('فرمت بسته پشتیبان معتبر نیست.');
        }
        foreach (['pages', 'menus', 'categories', 'tags', 'widgets', 'redirects'] as $section) {
            if (($section === 'pages' || array_key_exists($section, $bundle)) &&
                (!is_array($bundle[$section] ?? null) || !array_is_list($bundle[$section]))) {
                throw new InvalidArgumentException('ساختار بخش‌های فایل پشتیبان معتبر نیست.');
            }
            foreach ($bundle[$section] ?? [] as $row) {
                if (!is_array($row)) {
                    throw new InvalidArgumentException('ساختار ردیف فایل پشتیبان معتبر نیست.');
                }
            }
        }
        $verifiedPages = self::verifyDigest($bundle, 'checksum_sha256', $bundle['pages']);
        $verifiedVisibility = self::verifyDigest($bundle, 'bundle_sha256', array_diff_key($bundle, ['bundle_sha256' => true]));
        if ($requireChecksums && (!$verifiedPages || !$verifiedVisibility)) {
            throw new InvalidArgumentException('Missing backup checksums.');
        }
        $scoped = self::scope($pdo, $siteId);
        if ($scoped) {
            $member = $pdo->prepare(
                "SELECT 1 FROM cms_site_memberships m JOIN users u ON u.id = m.user_id
                 WHERE m.site_id = :site AND u.id = :actor AND u.status = 'active'
                 AND m.site_role IN ('owner', 'admin')"
            );
            $member->execute(['site' => $siteId, 'actor' => $actorId]);
            if (!$member->fetchColumn()) {
                throw new InvalidArgumentException('بازیابی به دسترسی مدیریت همین سایت نیاز دارد.');
            }
        }
        if ($pdo->inTransaction()) {
            throw new InvalidArgumentException('بازیابی باید در تراکنش مستقل اجرا شود.');
        }
        self::prepareSchema($pdo);

        $pdo->beginTransaction();
        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $lock = $pdo->prepare('SELECT id FROM cms_sites WHERE id = :site FOR UPDATE');
                $lock->execute(['site' => $siteId]);
                $lock->closeCursor();
            }
            $stats = [];
            foreach (['categories' => 'category', 'tags' => 'tag'] as $section => $taxonomy) {
                $rows = $bundle[$section] ?? [];
                self::restoreTree($rows, static function (array $row) use ($pdo, $siteId, $taxonomy): int {
                    $row['taxonomy_key'] = $taxonomy;
                    return (int) TaxonomyService::saveTerm($pdo, $siteId, $row)['id'];
                });
                $stats[$section] = count($rows);
            }

            $stats += self::restorePages($pdo, $siteId, $scoped, $bundle['pages'], $verifiedVisibility);
            $stats['menus'] = self::restoreMenus($pdo, $siteId, $bundle['menus'] ?? []);
            $stats['widgets'] = self::restoreWidgets($pdo, $siteId, $bundle['widgets'] ?? []);
            $stats['redirects'] = 0;
            $repository = $scoped ? new SiteScopedContentRepository($pdo, $siteId) : null;
            foreach ($bundle['redirects'] ?? [] as $redirect) {
                $source = (string) ($redirect['source_path'] ?? '');
                $target = (string) ($redirect['target_url'] ?? '');
                $code = (int) ($redirect['status_code'] ?? 301);
                if ($repository !== null) {
                    $repository->saveRedirect($actorId, $source, $target, $code);
                } else {
                    RedirectManager::save($pdo, $source, $target, $code, $actorId);
                }
                $stats['redirects']++;
            }
            $stats['settings'] = self::restoreSettings($pdo, $siteId, $actorId, $scoped, $bundle['settings'] ?? []);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }

        PageCacheService::flushAll();
        return $stats;
    }

    private static function scope(PDO $pdo, int $siteId): bool
    {
        $scoped = SiteScopeMode::active($pdo);
        $site = $pdo->prepare("SELECT 1 FROM cms_sites WHERE id = :id AND status IN ('active', 'staging')");
        $site->execute(['id' => $siteId]);
        if (!$site->fetchColumn()) {
            throw new InvalidArgumentException('سایت مقصد پشتیبان معتبر نیست.');
        }
        return $scoped;
    }

    private static function prepareSchema(PDO $pdo): void
    {
        TaxonomyService::ensureSchema($pdo);
        WidgetService::ensureSchema($pdo);
        MenuService::ensureColumns($pdo);
        PostMetaService::ensureSchema($pdo);
    }

    private static function readSiteRows(
        PDO $pdo, string $query, string $filter, string $order, bool $scoped, int $siteId, array $params = []
    ): array {
        $predicates = $filter === '' ? [] : [$filter];
        if ($scoped) {
            $predicates[] = 'site_id = :site';
            $params['site'] = $siteId;
        }
        $where = $predicates === [] ? '' : ' WHERE ' . implode(' AND ', $predicates);
        $stmt = $pdo->prepare($query . $where . ' ORDER BY ' . $order);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function restorePages(PDO $pdo, int $siteId, bool $scoped, array $rows, bool $verifiedVisibility): array
    {
        $scope = $scoped ? ['site_id' => $siteId] : [];
        $where = $scoped ? ' AND site_id = :site_id' : '';
        $find = $pdo->prepare('SELECT id FROM cms_pages WHERE locale = :locale AND slug = :slug' . $where);
        $home = $pdo->prepare("SELECT 1 FROM cms_pages WHERE locale = :locale AND status = 'published'
            AND is_home = 1 AND trash_status = 'active'" . $where);
        $stats = ['pages' => 0, 'pages_skipped' => 0, 'pages_drafted' => 0];
        foreach ($rows as $page) {
            $slug = strtolower(trim((string) ($page['slug'] ?? '')));
            $locale = strtolower(trim((string) ($page['locale'] ?? 'fa')));
            $title = trim((string) ($page['title'] ?? ''));
            if (preg_match('/^[a-z0-9][a-z0-9-]{0,188}$/D', $slug) !== 1 || $title === '' ||
                !in_array($locale, self::LOCALES, true)) {
                throw new InvalidArgumentException('عنوان، نشانی یا زبان صفحه در فایل پشتیبان معتبر نیست.');
            }
            $find->execute($scope + ['slug' => $slug, 'locale' => $locale]);
            $exists = $find->fetchColumn();
            $find->closeCursor();
            if ($exists) {
                $stats['pages_skipped']++;
                continue;
            }

            $body = (string) ($page['body'] ?? '');
            $blocks = (string) ($page['block_document'] ?? '');
            $publish = ($page['status'] ?? '') === 'published' && $verifiedVisibility &&
                array_key_exists('requires_review', $page) && in_array($page['requires_review'], [0, '0', false], true);
            $home->execute($scope + ['locale' => $locale]);
            $hasHome = (bool) $home->fetchColumn();
            $home->closeCursor();
            $values = $scope + [
                'slug' => $slug,
                'locale' => $locale,
                'title' => mb_substr($title, 0, 190),
                'body' => $body,
                'status' => $publish ? 'published' : 'draft',
                'editorial_state' => $publish ? 'published' : 'draft',
                'is_home' => $publish && !$hasHome && !empty($page['is_home']) ? 1 : 0,
                'content_type' => ($page['content_type'] ?? '') === 'post' ? 'post' : 'page',
                'published_at' => $publish ? ($page['published_at'] ?? null) : null,
                'robots_index' => (int) ($page['robots_index'] ?? 1) === 1 ? 1 : 0,
                'robots_follow' => (int) ($page['robots_follow'] ?? 1) === 1 ? 1 : 0,
                'block_schema_version' => $blocks === '' ? 0 : BlockEditor::SCHEMA,
                'block_document' => $blocks === '' ? '' : BlockEditor::encode(BlockEditor::decode($blocks)),
            ];
            foreach (['meta_title' => 255, 'meta_description' => 320, 'canonical_url' => 2048,
                         'featured_image' => 2048, 'og_title' => 255, 'og_description' => 320,
                         'schema_type' => 80] as $field => $limit) {
                $values[$field] = mb_substr((string) ($page[$field] ?? ''), 0, $limit);
            }
            $columns = array_keys($values);
            $pgsql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
            $insert = $pdo->prepare('INSERT INTO cms_pages(' . implode(', ', $columns) .
                ') VALUES(:' . implode(', :', $columns) . ')' . ($pgsql ? ' RETURNING id' : ''));
            $insert->execute($values);
            $pageId = (int) ($pgsql ? $insert->fetchColumn() : $pdo->lastInsertId());
            $insert->closeCursor();
            self::restorePageTerms($pdo, $siteId, $pageId, $page['taxonomy_terms'] ?? []);
            $stats['pages']++;
            $stats['pages_drafted'] += $publish ? 0 : 1;
        }
        return $stats;
    }

    private static function restorePageTerms(PDO $pdo, int $siteId, int $pageId, mixed $termGroups): void
    {
        if (!is_array($termGroups)) {
            throw new InvalidArgumentException('طبقه‌بندی‌های صفحه در فایل پشتیبان معتبر نیستند.');
        }
        foreach ($termGroups as $taxonomy => $terms) {
            if (!in_array($taxonomy, ['category', 'tag'], true) || !is_array($terms) || !array_is_list($terms)) {
                throw new InvalidArgumentException('ساختار طبقه‌بندی‌های صفحه معتبر نیست.');
            }
            $ids = [];
            foreach ($terms as $term) {
                if (!is_array($term) || !is_string($term['locale'] ?? null) || !is_string($term['slug'] ?? null)) {
                    throw new InvalidArgumentException('شناسهٔ طبقه‌بندی در فایل پشتیبان معتبر نیست.');
                }
                $match = TaxonomyService::findTermBySlug($pdo, $siteId, $taxonomy, $term['locale'], $term['slug']);
                if ($match === null) {
                    throw new InvalidArgumentException('یکی از طبقه‌بندی‌های صفحه در فایل پشتیبان پیدا نشد.');
                }
                $ids[] = (int) $match['id'];
            }
            TaxonomyService::syncObjectTerms($pdo, $siteId, 'page', $pageId, $taxonomy, $ids);
        }
    }

    private static function restoreTree(array $rows, callable $save): void
    {
        $children = [];
        $seen = [];
        foreach ($rows as $row) {
            $oldId = (int) ($row['id'] ?? 0);
            if ($oldId < 0 || ($oldId > 0 && isset($seen[$oldId]))) {
                throw new InvalidArgumentException('شناسهٔ تکراری یا نامعتبر در ساختار درختی پشتیبان.');
            }
            $seen[$oldId] = true;
            $children[(int) ($row['parent_id'] ?? 0)][] = $row;
        }
        $queue = new \SplQueue();
        $queue->enqueue([0, 0]);
        $restored = 0;
        while (!$queue->isEmpty()) {
            [$oldParent, $newParent] = $queue->dequeue();
            foreach ($children[$oldParent] ?? [] as $row) {
                $oldId = (int) ($row['id'] ?? 0);
                unset($row['id']);
                $row['parent_id'] = $newParent;
                $newId = $save($row);
                $restored++;
                if ($oldId > 0) {
                    $queue->enqueue([$oldId, $newId]);
                }
            }
        }
        if ($restored !== count($rows)) {
            throw new InvalidArgumentException('ساختار درختی پشتیبان والد ناموجود یا حلقه دارد.');
        }
    }

    private static function restoreMenus(PDO $pdo, int $siteId, array $rows): int
    {
        $fields = ['locale', 'location', 'parent_id', 'label', 'url', 'position', 'target_blank', 'is_enabled'];
        $existing = self::matchedRows(MenuService::listAll($pdo, $siteId), $fields);
        $added = 0;
        self::restoreTree($rows, static function (array $row) use ($pdo, $siteId, $fields, &$existing, &$added): int {
            $key = self::rowKey($row, $fields);
            if (!empty($existing[$key])) {
                return array_pop($existing[$key]);
            }
            $added++;
            return MenuService::saveItem($pdo, $row, $siteId);
        });
        return $added;
    }

    private static function restoreWidgets(PDO $pdo, int $siteId, array $rows): int
    {
        $fields = ['area_key', 'widget_type', 'locale', 'title', 'position', 'is_enabled', 'config_json'];
        $existing = self::matchedRows(WidgetService::listAll($pdo, $siteId), $fields);
        $added = 0;
        foreach ($rows as $row) {
            $key = self::rowKey($row, $fields);
            if (!empty($existing[$key])) {
                array_pop($existing[$key]);
                continue;
            }
            $row['config'] = json_decode((string) ($row['config_json'] ?? '{}'), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($row['config'])) {
                throw new InvalidArgumentException('تنظیمات ابزارک در فایل پشتیبان معتبر نیست.');
            }
            unset($row['id']);
            WidgetService::save($pdo, $siteId, $row);
            $added++;
        }
        return $added;
    }

    private static function matchedRows(array $rows, array $fields): array
    {
        $matches = [];
        foreach ($rows as $row) {
            $matches[self::rowKey($row, $fields)][] = (int) $row['id'];
        }
        return array_map('array_reverse', $matches);
    }

    private static function rowKey(array $row, array $fields): string
    {
        return self::digest(array_map(static function (string $field) use ($row): mixed {
            if ($field === 'config_json') {
                return json_decode((string) ($row[$field] ?? '{}'), true, 64, JSON_THROW_ON_ERROR);
            }
            return (string) ($row[$field] ?? '');
        }, $fields));
    }

    private static function restoreSettings(PDO $pdo, int $siteId, int $actorId, bool $scoped, mixed $raw): int
    {
        if (!is_array($raw)) {
            throw new InvalidArgumentException('تنظیمات فایل پشتیبان معتبر نیست.');
        }
        $settings = array_intersect_key($raw, array_flip(self::SETTINGS));
        foreach ($settings as $value) {
            if (!is_string($value) || strlen($value) > 65535) {
                throw new InvalidArgumentException('مقدار تنظیمات سایت در فایل پشتیبان معتبر نیست.');
            }
        }
        if ($scoped) {
            (new SiteScopedContentWriter($pdo, $siteId))->saveSettings($actorId, $settings);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO cms_settings(setting_key, setting_value) VALUES(:key, :value)
                 ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value,
                 updated_at = CURRENT_TIMESTAMP'
            );
            foreach ($settings as $key => $value) {
                $stmt->execute(['key' => $key, 'value' => $value]);
            }
        }
        return count($settings);
    }

    private static function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function verifyDigest(array $bundle, string $field, array $payload): bool
    {
        if (!array_key_exists($field, $bundle)) {
            return false;
        }
        if (!is_string($bundle[$field]) || !hash_equals(self::digest($payload), $bundle[$field])) {
            throw new InvalidArgumentException('هش فایل پشتیبان مطابقت ندارد.');
        }
        return true;
    }
}
