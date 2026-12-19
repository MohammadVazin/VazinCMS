<?php
declare(strict_types=1);

namespace VazinCMS;

use InvalidArgumentException;
use PDO;

final class TaxonomyService
{
    /** @var array<string,bool> */
    private static array $initialized = [];

    /** @var array<string,array{label:string,hierarchical:bool,object_types:list<string>}> */
    private static array $runtimeTaxonomies = [];

    /**
     * @return array<string,array{label:string,hierarchical:bool,object_types:list<string>}>
     */
    public static function builtInTaxonomies(): array
    {
        return [
            'category' => [
                'label' => 'دسته‌بندی‌ها',
                'hierarchical' => true,
                'object_types' => ['post', 'page'],
            ],
            'tag' => [
                'label' => 'برچسب‌ها',
                'hierarchical' => false,
                'object_types' => ['post', 'page'],
            ],
            'product_cat' => [
                'label' => 'دسته‌بندی محصولات',
                'hierarchical' => true,
                'object_types' => ['product'],
            ],
            'course_cat' => [
                'label' => 'دسته‌بندی دوره‌ها',
                'hierarchical' => true,
                'object_types' => ['course'],
            ],
        ];
    }

    /**
     * @param list<string> $objectTypes
     */
    public static function register(string $key, string $label, bool $hierarchical = true, array $objectTypes = ['post']): void
    {
        $key = strtolower(trim($key));
        if (preg_match('/^[a-z0-9][a-z0-9_-]{1,48}$/', $key) !== 1) {
            throw new InvalidArgumentException('کلید طبقه‌بندی معتبر نیست.');
        }
        self::$runtimeTaxonomies[$key] = [
            'label' => mb_substr(trim($label) ?: $key, 0, 120),
            'hierarchical' => $hierarchical,
            'object_types' => array_values(array_filter(array_map('strval', $objectTypes))),
        ];
    }

    public static function ensureSchema(PDO $pdo): void
    {
        $hash = spl_object_id($pdo);
        if (isset(self::$initialized[$hash])) {
            return;
        }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $pk = match ($driver) {
            'pgsql' => 'BIGSERIAL PRIMARY KEY',
            'mysql' => 'BIGINT AUTO_INCREMENT PRIMARY KEY',
            default => 'INTEGER PRIMARY KEY AUTOINCREMENT',
        };

        $pdo->exec("CREATE TABLE IF NOT EXISTS cms_v12_taxonomies (
            id {$pk},
            site_id INTEGER NOT NULL DEFAULT 1,
            taxonomy_key VARCHAR(50) NOT NULL,
            label VARCHAR(120) NOT NULL,
            is_hierarchical INTEGER NOT NULL DEFAULT 1,
            object_types_json TEXT NOT NULL DEFAULT '[\"post\"]',
            created_at VARCHAR(40) NOT NULL DEFAULT ''
        )");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_cms_v12_taxonomies_site_key ON cms_v12_taxonomies(site_id, taxonomy_key)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS cms_v12_terms (
            id {$pk},
            site_id INTEGER NOT NULL DEFAULT 1,
            taxonomy_key VARCHAR(50) NOT NULL,
            locale VARCHAR(12) NOT NULL DEFAULT 'fa',
            slug VARCHAR(160) NOT NULL,
            name VARCHAR(180) NOT NULL,
            description TEXT NOT NULL DEFAULT '',
            color VARCHAR(16) NOT NULL DEFAULT '#2457c5',
            parent_id INTEGER NOT NULL DEFAULT 0,
            item_count INTEGER NOT NULL DEFAULT 0,
            created_at VARCHAR(40) NOT NULL DEFAULT ''
        )");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_cms_v12_terms_site_tax_locale_slug ON cms_v12_terms(site_id, taxonomy_key, locale, slug)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS cms_v12_term_links (
            id {$pk},
            site_id INTEGER NOT NULL DEFAULT 1,
            term_id INTEGER NOT NULL,
            object_type VARCHAR(50) NOT NULL DEFAULT 'page',
            object_id INTEGER NOT NULL,
            created_at VARCHAR(40) NOT NULL DEFAULT ''
        )");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_cms_term_rel_unique ON cms_v12_term_links(site_id, term_id, object_type, object_id)");

        self::$initialized[$hash] = true;
    }

    /**
     * @return array<string,array{label:string,hierarchical:bool,object_types:list<string>}>
     */
    public static function allTaxonomies(PDO $pdo, int $siteId = 1): array
    {
        self::ensureSchema($pdo);
        $merged = array_replace(self::builtInTaxonomies(), self::$runtimeTaxonomies);
        $stmt = $pdo->prepare('SELECT taxonomy_key, label, is_hierarchical, object_types_json FROM cms_v12_taxonomies WHERE site_id = :site ORDER BY id ASC');
        $stmt->execute(['site' => $siteId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $types = json_decode((string) ($row['object_types_json'] ?? '["post"]'), true);
            $merged[(string) $row['taxonomy_key']] = [
                'label' => (string) $row['label'],
                'hierarchical' => (int) ($row['is_hierarchical'] ?? 1) === 1,
                'object_types' => is_array($types) ? array_values(array_map('strval', $types)) : ['post'],
            ];
        }
        return $merged;
    }

    /**
     * @param list<string> $objectTypes
     */
    public static function saveCustomTaxonomy(PDO $pdo, int $siteId, string $key, string $label, bool $hierarchical = true, array $objectTypes = ['post']): void
    {
        self::ensureSchema($pdo);
        $key = strtolower(trim($key));
        if (preg_match('/^[a-z0-9][a-z0-9_-]{1,48}$/', $key) !== 1) {
            throw new InvalidArgumentException('کلید طبقه‌بندی فقط حروف انگلیسی کوچک، عدد و خط تیره می‌پذیرد.');
        }
        $label = mb_substr(trim($label), 0, 120);
        if (mb_strlen($label) < 2) {
            throw new InvalidArgumentException('عنوان طبقه‌بندی باید حداقل ۲ کاراکتر باشد.');
        }
        $cleanTypes = [];
        foreach ($objectTypes as $t) {
            $t = strtolower(trim((string) $t));
            if (preg_match('/^[a-z0-9][a-z0-9_-]{0,48}$/', $t) === 1) {
                $cleanTypes[] = $t;
            }
        }
        if ($cleanTypes === []) {
            $cleanTypes = ['post'];
        }
        $exists = $pdo->prepare('SELECT id FROM cms_v12_taxonomies WHERE site_id = :site AND taxonomy_key = :key');
        $exists->execute(['site' => $siteId, 'key' => $key]);
        if ($exists->fetchColumn()) {
            $upd = $pdo->prepare('UPDATE cms_v12_taxonomies SET label = :label, is_hierarchical = :h, object_types_json = :types WHERE site_id = :site AND taxonomy_key = :key');
            $upd->execute([
                'label' => $label,
                'h' => $hierarchical ? 1 : 0,
                'types' => json_encode(array_values(array_unique($cleanTypes)), JSON_UNESCAPED_UNICODE),
                'site' => $siteId,
                'key' => $key,
            ]);
            return;
        }
        $ins = $pdo->prepare('INSERT INTO cms_v12_taxonomies(site_id, taxonomy_key, label, is_hierarchical, object_types_json, created_at) VALUES(:site, :key, :label, :h, :types, :now)');
        $ins->execute([
            'site' => $siteId,
            'key' => $key,
            'label' => $label,
            'h' => $hierarchical ? 1 : 0,
            'types' => json_encode(array_values(array_unique($cleanTypes)), JSON_UNESCAPED_UNICODE),
            'now' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function saveTerm(PDO $pdo, int $siteId, array $input): array
    {
        self::ensureSchema($pdo);
        $taxonomies = self::allTaxonomies($pdo, $siteId);
        $taxonomy = strtolower(trim((string) ($input['taxonomy_key'] ?? 'category')));
        if (!isset($taxonomies[$taxonomy])) {
            throw new InvalidArgumentException('نوع طبقه‌بندی معتبر نیست.');
        }
        $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 180);
        if (mb_strlen($name) < 1) {
            throw new InvalidArgumentException('نام دسته یا برچسب الزامی است.');
        }
        $locale = strtolower(trim((string) ($input['locale'] ?? 'fa')));
        if (!in_array($locale, ['fa', 'ar', 'en', 'ru', 'tr', 'hy', 'kk', 'tg', 'zh'], true)) {
            $locale = 'fa';
        }
        $rawSlug = trim((string) ($input['slug'] ?? ''));
        $slug = self::slugify($rawSlug !== '' ? $rawSlug : $name);
        $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 1000);
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($input['color'] ?? '')) === 1
            ? strtolower((string) $input['color'])
            : '#2457c5';
        $parentId = $taxonomies[$taxonomy]['hierarchical'] ? max(0, (int) ($input['parent_id'] ?? 0)) : 0;
        $id = max(0, (int) ($input['id'] ?? 0));

        if ($parentId > 0 && $parentId === $id) {
            $parentId = 0;
        }

        if ($id > 0) {
            $upd = $pdo->prepare('UPDATE cms_v12_terms SET name = :name, slug = :slug, locale = :locale, description = :desc, color = :color, parent_id = :parent WHERE id = :id AND site_id = :site');
            $upd->execute([
                'name' => $name,
                'slug' => $slug,
                'locale' => $locale,
                'desc' => $description,
                'color' => $color,
                'parent' => $parentId,
                'id' => $id,
                'site' => $siteId,
            ]);
            return self::findTerm($pdo, $siteId, $id) ?? ['id' => $id];
        }

        $chk = $pdo->prepare('SELECT id FROM cms_v12_terms WHERE site_id = :site AND taxonomy_key = :tax AND locale = :locale AND slug = :slug');
        $chk->execute(['site' => $siteId, 'tax' => $taxonomy, 'locale' => $locale, 'slug' => $slug]);
        $existingId = (int) ($chk->fetchColumn() ?: 0);
        if ($existingId > 0) {
            return self::findTerm($pdo, $siteId, $existingId) ?? ['id' => $existingId];
        }

        $ins = $pdo->prepare('INSERT INTO cms_v12_terms(site_id, taxonomy_key, locale, slug, name, description, color, parent_id, item_count, created_at) VALUES(:site, :tax, :locale, :slug, :name, :desc, :color, :parent, 0, :now)');
        $ins->execute([
            'site' => $siteId,
            'tax' => $taxonomy,
            'locale' => $locale,
            'slug' => $slug,
            'name' => $name,
            'desc' => $description,
            'color' => $color,
            'parent' => $parentId,
            'now' => gmdate('Y-m-d H:i:s'),
        ]);
        $newId = (int) $pdo->lastInsertId();
        PageCacheService::invalidateTag('taxonomy:' . $taxonomy);
        return self::findTerm($pdo, $siteId, $newId) ?? ['id' => $newId, 'name' => $name, 'slug' => $slug];
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findTerm(PDO $pdo, int $siteId, int $id): ?array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT * FROM cms_v12_terms WHERE site_id = :site AND id = :id LIMIT 1');
        $stmt->execute(['site' => $siteId, 'id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findTermBySlug(PDO $pdo, int $siteId, string $taxonomy, string $locale, string $slug): ?array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT * FROM cms_v12_terms WHERE site_id = :site AND taxonomy_key = :tax AND locale = :locale AND slug = :slug LIMIT 1');
        $stmt->execute(['site' => $siteId, 'tax' => $taxonomy, 'locale' => $locale, 'slug' => strtolower(trim($slug))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public static function deleteTerm(PDO $pdo, int $siteId, int $termId): void
    {
        self::ensureSchema($pdo);
        $pdo->prepare('UPDATE cms_v12_terms SET parent_id = 0 WHERE site_id = :site AND parent_id = :id')->execute(['site' => $siteId, 'id' => $termId]);
        $pdo->prepare('DELETE FROM cms_v12_term_links WHERE site_id = :site AND term_id = :id')->execute(['site' => $siteId, 'id' => $termId]);
        $pdo->prepare('DELETE FROM cms_v12_terms WHERE site_id = :site AND id = :id')->execute(['site' => $siteId, 'id' => $termId]);
        PageCacheService::flushAll();
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listTerms(PDO $pdo, int $siteId, string $taxonomy, ?string $locale = null): array
    {
        self::ensureSchema($pdo);
        if ($locale !== null && $locale !== '') {
            $stmt = $pdo->prepare('SELECT * FROM cms_v12_terms WHERE site_id = :site AND taxonomy_key = :tax AND locale = :locale ORDER BY parent_id ASC, item_count DESC, name ASC');
            $stmt->execute(['site' => $siteId, 'tax' => $taxonomy, 'locale' => $locale]);
        } else {
            $stmt = $pdo->prepare('SELECT * FROM cms_v12_terms WHERE site_id = :site AND taxonomy_key = :tax ORDER BY locale ASC, parent_id ASC, name ASC');
            $stmt->execute(['site' => $siteId, 'tax' => $taxonomy]);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param list<int> $termIds
     */
    public static function syncObjectTerms(PDO $pdo, int $siteId, string $objectType, int $objectId, string $taxonomy, array $termIds): void
    {
        self::ensureSchema($pdo);
        if ($objectId < 1) {
            return;
        }
        $existingStmt = $pdo->prepare('SELECT r.term_id FROM cms_v12_term_links r INNER JOIN cms_v12_terms t ON t.id = r.term_id AND t.site_id = r.site_id WHERE r.site_id = :site AND r.object_type = :type AND r.object_id = :oid AND t.taxonomy_key = :tax');
        $existingStmt->execute(['site' => $siteId, 'type' => $objectType, 'oid' => $objectId, 'tax' => $taxonomy]);
        $oldIds = array_map('intval', $existingStmt->fetchAll(PDO::FETCH_COLUMN));

        if ($oldIds !== []) {
            $del = $pdo->prepare('DELETE FROM cms_v12_term_links WHERE site_id = :site AND object_type = :type AND object_id = :oid AND term_id = :tid');
            foreach ($oldIds as $tid) {
                $del->execute(['site' => $siteId, 'type' => $objectType, 'oid' => $objectId, 'tid' => $tid]);
            }
        }

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $termIds), static fn(int $v): bool => $v > 0)));
        if ($cleanIds !== []) {
            $ins = $pdo->prepare('INSERT INTO cms_v12_term_links(site_id, term_id, object_type, object_id, created_at) VALUES(:site, :tid, :type, :oid, :now)');
            $chk = $pdo->prepare('SELECT id FROM cms_v12_terms WHERE site_id = :site AND id = :tid AND taxonomy_key = :tax');
            foreach ($cleanIds as $tid) {
                $chk->execute(['site' => $siteId, 'tid' => $tid, 'tax' => $taxonomy]);
                if ($chk->fetchColumn()) {
                    $ins->execute(['site' => $siteId, 'tid' => $tid, 'type' => $objectType, 'oid' => $objectId, 'now' => gmdate('Y-m-d H:i:s')]);
                }
            }
        }

        foreach (array_unique(array_merge($oldIds, $cleanIds)) as $tid) {
            self::refreshTermCount($pdo, $siteId, $tid);
        }
    }

    /**
     * Sync comma-separated tag names (creating missing tags on the fly, just like WordPress!).
     */
    public static function syncInlineTags(PDO $pdo, int $siteId, string $objectType, int $objectId, string $locale, string $commaSeparatedTags): void
    {
        self::ensureSchema($pdo);
        $parts = preg_split('/[,،]+/u', $commaSeparatedTags) ?: [];
        $ids = [];
        foreach (array_slice($parts, 0, 30) as $raw) {
            $name = trim($raw);
            if ($name === '') {
                continue;
            }
            $term = self::saveTerm($pdo, $siteId, [
                'taxonomy_key' => 'tag',
                'locale' => $locale,
                'name' => $name,
            ]);
            if (!empty($term['id'])) {
                $ids[] = (int) $term['id'];
            }
        }
        self::syncObjectTerms($pdo, $siteId, $objectType, $objectId, 'tag', $ids);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function objectTerms(PDO $pdo, int $siteId, string $objectType, int $objectId, ?string $taxonomy = null): array
    {
        self::ensureSchema($pdo);
        if ($taxonomy !== null) {
            $stmt = $pdo->prepare('SELECT t.* FROM cms_v12_terms t INNER JOIN cms_v12_term_links r ON r.term_id = t.id AND r.site_id = t.site_id WHERE r.site_id = :site AND r.object_type = :type AND r.object_id = :oid AND t.taxonomy_key = :tax ORDER BY t.name ASC');
            $stmt->execute(['site' => $siteId, 'type' => $objectType, 'oid' => $objectId, 'tax' => $taxonomy]);
        } else {
            $stmt = $pdo->prepare('SELECT t.* FROM cms_v12_terms t INNER JOIN cms_v12_term_links r ON r.term_id = t.id AND r.site_id = t.site_id WHERE r.site_id = :site AND r.object_type = :type AND r.object_id = :oid ORDER BY t.taxonomy_key ASC, t.name ASC');
            $stmt->execute(['site' => $siteId, 'type' => $objectType, 'oid' => $objectId]);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function publishedPagesForTerm(PDO $pdo, int $siteId, int $termId, string $locale, int $limit = 30): array
    {
        self::ensureSchema($pdo);
        PostMetaService::ensureSchema($pdo);
        $pageSite = '';
        $params = ['site' => $siteId, 'visibility_site' => $siteId, 'tid' => $termId,
            'locale' => $locale, 'now' => gmdate('Y-m-d H:i:s')];
        if (SiteScopeMode::active($pdo)) {
            $pageSite = ' AND p.site_id = :page_site';
            $params['page_site'] = $siteId;
        }
        // The archive displays excerpts. Omit restricted entries before selecting the page window.
        $stmt = $pdo->prepare("SELECT p.* FROM cms_pages p
            INNER JOIN cms_v12_term_links r ON r.object_id = p.id AND r.object_type = 'page'
            WHERE r.site_id = :site AND r.term_id = :tid {$pageSite}
            AND p.locale = :locale AND p.trash_status = 'active' AND p.status = 'published'
            AND (p.published_at IS NULL OR p.published_at <= :now)
            AND NOT EXISTS (SELECT 1 FROM cms_post_meta m WHERE m.site_id = :visibility_site
                AND m.page_id = p.id AND (m.post_password <> '' OR m.editorial_state <> 'published'))
            ORDER BY p.id DESC LIMIT " . max(1, min(100, $limit)));
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function refreshTermCount(PDO $pdo, int $siteId, int $termId): void
    {
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM cms_v12_term_links WHERE site_id = :site AND term_id = :tid');
        $cntStmt->execute(['site' => $siteId, 'tid' => $termId]);
        $cnt = (int) $cntStmt->fetchColumn();
        $pdo->prepare('UPDATE cms_v12_terms SET item_count = :cnt WHERE site_id = :site AND id = :tid')->execute([
            'cnt' => $cnt,
            'site' => $siteId,
            'tid' => $termId,
        ]);
    }

    public static function slugify(string $value): string
    {
        $ascii = strtolower(trim($value));
        $ascii = preg_replace('/[^a-z0-9-]+/', '-', $ascii) ?? '';
        $ascii = trim($ascii, '-');
        if ($ascii === '') {
            $ascii = 'term-' . substr(md5($value), 0, 8);
        }
        return substr($ascii, 0, 150);
    }
}
