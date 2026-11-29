<?php
declare(strict_types=1);

namespace VazinCMS;

use InvalidArgumentException;
use PDO;
use Throwable;

final class MenuService
{
    /** @var array<int,bool> */
    private static array $upgraded = [];

    /**
     * @return array<string,string>
     */
    public static function locations(): array
    {
        return [
            'header' => 'منوی اصلی هدر (Header)',
            'footer' => 'منوی ستون فوتر (Footer)',
            'mobile' => 'منوی کشویی موبایل (Mobile)',
            'topbar' => 'نوار بالای سایت (Topbar)',
        ];
    }

    public static function ensureColumns(PDO $pdo): void
    {
        $hash = spl_object_id($pdo);
        if (isset(self::$upgraded[$hash])) {
            return;
        }
        $columns = [
            'location'     => "VARCHAR(30) NOT NULL DEFAULT 'header'",
            'parent_id'    => 'INTEGER NOT NULL DEFAULT 0',
            'target_blank' => 'INTEGER NOT NULL DEFAULT 0',
        ];
        foreach ($columns as $col => $ddl) {
            try {
                $pdo->exec("ALTER TABLE cms_menu_items ADD COLUMN {$col} {$ddl}");
            } catch (Throwable) {
                // Column already exists or table managed externally
            }
        }
        self::$upgraded[$hash] = true;
    }

    /**
     * @param array<string,mixed> $input
     */
    public static function saveItem(PDO $pdo, array $input, ?int $siteId = null): int
    {
        self::ensureColumns($pdo);
        $label = mb_substr(trim((string) ($input['label'] ?? '')), 0, 120);
        $url = trim((string) ($input['url'] ?? ''));
        $locale = strtolower(trim((string) ($input['locale'] ?? 'fa')));
        $location = strtolower(trim((string) ($input['location'] ?? 'header')));
        if (!isset(self::locations()[$location])) {
            $location = 'header';
        }
        if ($label === '' || !in_array($locale, ['fa', 'ar', 'en', 'ru', 'tr', 'hy', 'kk', 'tg', 'zh'], true)) {
            throw new InvalidArgumentException('عنوان یا زبان منو معتبر نیست.');
        }
        if (preg_match('#^(?:/|https://|mailto:|tel:)#i', $url) !== 1 || str_starts_with($url, '//')) {
            throw new InvalidArgumentException('نشانی منو باید با / یا https:// آغاز شود.');
        }
        $position = max(0, min(9999, (int) ($input['position'] ?? 0)));
        $parentId = max(0, (int) ($input['parent_id'] ?? 0));
        $targetBlank = !empty($input['target_blank']) ? 1 : 0;
        $isEnabled = isset($input['is_enabled']) ? (!empty($input['is_enabled']) ? 1 : 0) : 1;
        $id = max(0, (int) ($input['id'] ?? 0));

        if ($parentId > 0 && $parentId === $id) {
            $parentId = 0;
        }

        $scoped = SiteScopeMode::active($pdo) && $siteId !== null;
        if ($id > 0) {
            $sql = 'UPDATE cms_menu_items SET locale=:locale, location=:location, parent_id=:parent_id, label=:label, url=:url, position=:position, target_blank=:target_blank, is_enabled=:is_enabled WHERE id=:id'
                . ($scoped ? ' AND site_id=:site_id' : '');
            $params = [
                'locale' => $locale,
                'location' => $location,
                'parent_id' => $parentId,
                'label' => $label,
                'url' => $url,
                'position' => $position,
                'target_blank' => $targetBlank,
                'is_enabled' => $isEnabled,
                'id' => $id,
            ];
            if ($scoped) {
                $params['site_id'] = $siteId;
            }
            $pdo->prepare($sql)->execute($params);
            PageCacheService::flushAll();
            return $id;
        }

        if ($scoped) {
            $stmt = $pdo->prepare('INSERT INTO cms_menu_items(site_id, locale, location, parent_id, label, url, position, target_blank, is_enabled) VALUES(:site_id, :locale, :location, :parent_id, :label, :url, :position, :target_blank, :is_enabled)');
            $stmt->execute([
                'site_id' => $siteId,
                'locale' => $locale,
                'location' => $location,
                'parent_id' => $parentId,
                'label' => $label,
                'url' => $url,
                'position' => $position,
                'target_blank' => $targetBlank,
                'is_enabled' => $isEnabled,
            ]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO cms_menu_items(locale, location, parent_id, label, url, position, target_blank, is_enabled) VALUES(:locale, :location, :parent_id, :label, :url, :position, :target_blank, :is_enabled)');
            $stmt->execute([
                'locale' => $locale,
                'location' => $location,
                'parent_id' => $parentId,
                'label' => $label,
                'url' => $url,
                'position' => $position,
                'target_blank' => $targetBlank,
                'is_enabled' => $isEnabled,
            ]);
        }
        PageCacheService::flushAll();
        return (int) $pdo->lastInsertId();
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listAll(PDO $pdo, ?int $siteId = null): array
    {
        self::ensureColumns($pdo);
        if (SiteScopeMode::active($pdo) && $siteId !== null) {
            $stmt = $pdo->prepare('SELECT * FROM cms_menu_items WHERE site_id = :site ORDER BY locale ASC, location ASC, parent_id ASC, position ASC, id ASC');
            $stmt->execute(['site' => $siteId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $pdo->query('SELECT * FROM cms_menu_items ORDER BY locale ASC, location ASC, parent_id ASC, position ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Build hierarchical nested menu tree for public rendering.
     *
     * @return list<array<string,mixed>>
     */
    public static function tree(PDO $pdo, string $locale, string $location = 'header', ?int $siteId = null): array
    {
        self::ensureColumns($pdo);
        if (SiteScopeMode::active($pdo) && $siteId !== null) {
            $stmt = $pdo->prepare("SELECT * FROM cms_menu_items WHERE site_id = :site AND locale = :locale AND (location = :loc OR (:loc2 = 'header' AND (location IS NULL OR location = ''))) AND is_enabled = 1 ORDER BY position ASC, id ASC");
            $stmt->execute(['site' => $siteId, 'locale' => $locale, 'loc' => $location, 'loc2' => $location]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM cms_menu_items WHERE locale = :locale AND (location = :loc OR (:loc2 = 'header' AND (location IS NULL OR location = ''))) AND is_enabled = 1 ORDER BY position ASC, id ASC");
            $stmt->execute(['locale' => $locale, 'loc' => $location, 'loc2' => $location]);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $byId = [];
        foreach ($rows as $r) {
            $r['children'] = [];
            $byId[(int) $r['id']] = $r;
        }
        $roots = [];
        foreach ($byId as $id => &$node) {
            $pid = (int) ($node['parent_id'] ?? 0);
            if ($pid > 0 && isset($byId[$pid]) && $pid !== $id) {
                $byId[$pid]['children'][] = &$node;
            } else {
                $roots[] = &$node;
            }
        }
        unset($node);
        return $roots;
    }
}
