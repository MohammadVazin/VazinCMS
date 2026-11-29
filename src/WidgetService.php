<?php
declare(strict_types=1);

namespace VazinCMS;

use InvalidArgumentException;
use PDO;
use Throwable;

final class WidgetService
{
    /** @var array<int,bool> */
    private static array $initialized = [];

    /** @var array<string,array{label:string,render:callable}> */
    private static array $customTypes = [];

    /**
     * @return array<string,string>
     */
    public static function areas(): array
    {
        return [
            'blog_sidebar'     => 'سایدبار وبلاگ و نوشته‌ها',
            'page_sidebar'     => 'سایدبار صفحات داخلی',
            'shop_sidebar'     => 'سایدبار فروشگاه',
            'footer_col_1'     => 'ستون اول فوتر',
            'footer_col_2'     => 'ستون دوم فوتر',
            'footer_col_3'     => 'ستون سوم فوتر',
            'announcement_bar' => 'نوار اعلان بالای سایت',
        ];
    }

    /**
     * @return array<string,string>
     */
    public static function types(): array
    {
        $base = [
            'search'       => 'جعبه جست‌وجوی سایت',
            'recent_posts' => 'آخرین نوشته‌ها',
            'categories'   => 'فهرست دسته‌بندی‌ها',
            'tag_cloud'    => 'ابر برچسب‌ها',
            'text_box'     => 'کادر متن و دکمه فراخوان (CTA)',
            'newsletter'   => 'فرم عضویت در خبرنامه',
            'social_links' => 'پیوندهای شبکه‌های اجتماعی',
            'custom_links' => 'فهرست پیوندهای سفارشی',
        ];
        foreach (self::$customTypes as $key => $meta) {
            $base[$key] = $meta['label'];
        }
        return $base;
    }

    public static function registerType(string $key, string $label, callable $render): void
    {
        $key = strtolower(trim($key));
        if (preg_match('/^[a-z0-9][a-z0-9_-]{1,48}$/', $key) !== 1) {
            throw new InvalidArgumentException('کلید ابزارک معتبر نیست.');
        }
        self::$customTypes[$key] = ['label' => $label, 'render' => $render];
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
        $pdo->exec("CREATE TABLE IF NOT EXISTS cms_widgets (
            id {$pk},
            site_id INTEGER NOT NULL DEFAULT 1,
            area_key VARCHAR(40) NOT NULL,
            widget_type VARCHAR(50) NOT NULL,
            locale VARCHAR(12) NOT NULL DEFAULT 'all',
            title VARCHAR(180) NOT NULL DEFAULT '',
            config_json TEXT NOT NULL DEFAULT '{}',
            position INTEGER NOT NULL DEFAULT 0,
            is_enabled INTEGER NOT NULL DEFAULT 1,
            created_at VARCHAR(40) NOT NULL DEFAULT ''
        )");
        self::$initialized[$hash] = true;
    }

    /**
     * @param array<string,mixed> $input
     */
    public static function save(PDO $pdo, int $siteId, array $input): int
    {
        self::ensureSchema($pdo);
        $area = strtolower(trim((string) ($input['area_key'] ?? 'blog_sidebar')));
        if (!isset(self::areas()[$area])) {
            throw new InvalidArgumentException('ناحیه ابزارک معتبر نیست.');
        }
        $type = strtolower(trim((string) ($input['widget_type'] ?? 'text_box')));
        if (!isset(self::types()[$type])) {
            throw new InvalidArgumentException('نوع ابزارک معتبر نیست.');
        }
        $locale = strtolower(trim((string) ($input['locale'] ?? 'all')));
        if (!in_array($locale, ['all', 'fa', 'ar', 'en', 'ru', 'tr', 'hy', 'kk', 'tg', 'zh'], true)) {
            $locale = 'all';
        }
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 180);
        $config = is_array($input['config'] ?? null) ? $input['config'] : [
            'text'      => mb_substr(trim((string) ($input['text'] ?? '')), 0, 2000),
            'cta_label' => mb_substr(trim((string) ($input['cta_label'] ?? '')), 0, 100),
            'cta_url'   => mb_substr(trim((string) ($input['cta_url'] ?? '')), 0, 500),
            'limit'     => max(1, min(20, (int) ($input['limit'] ?? 5))),
        ];
        $position = max(0, min(999, (int) ($input['position'] ?? 0)));
        $enabled = isset($input['is_enabled']) ? (!empty($input['is_enabled']) ? 1 : 0) : 1;
        $id = max(0, (int) ($input['id'] ?? 0));
        $configJson = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE cms_widgets SET area_key=:area, widget_type=:type, locale=:locale, title=:title, config_json=:cfg, position=:pos, is_enabled=:en WHERE id=:id AND site_id=:site');
            $stmt->execute([
                'area' => $area,
                'type' => $type,
                'locale' => $locale,
                'title' => $title,
                'cfg' => $configJson,
                'pos' => $position,
                'en' => $enabled,
                'id' => $id,
                'site' => $siteId,
            ]);
            PageCacheService::flushAll();
            return $id;
        }

        $stmt = $pdo->prepare('INSERT INTO cms_widgets(site_id, area_key, widget_type, locale, title, config_json, position, is_enabled, created_at) VALUES(:site, :area, :type, :locale, :title, :cfg, :pos, :en, :now)');
        $stmt->execute([
            'site' => $siteId,
            'area' => $area,
            'type' => $type,
            'locale' => $locale,
            'title' => $title,
            'cfg' => $configJson,
            'pos' => $position,
            'en' => $enabled,
            'now' => gmdate('Y-m-d H:i:s'),
        ]);
        PageCacheService::flushAll();
        return (int) $pdo->lastInsertId();
    }

    public static function delete(PDO $pdo, int $siteId, int $id): void
    {
        self::ensureSchema($pdo);
        $pdo->prepare('DELETE FROM cms_widgets WHERE site_id = :site AND id = :id')->execute(['site' => $siteId, 'id' => $id]);
        PageCacheService::flushAll();
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listAll(PDO $pdo, int $siteId): array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT * FROM cms_widgets WHERE site_id = :site ORDER BY area_key ASC, position ASC, id ASC');
        $stmt->execute(['site' => $siteId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function renderArea(PDO $pdo, int $siteId, string $areaKey, string $locale = 'fa'): string
    {
        try {
            self::ensureSchema($pdo);
            $stmt = $pdo->prepare("SELECT * FROM cms_widgets WHERE site_id = :site AND area_key = :area AND is_enabled = 1 AND (locale = 'all' OR locale = :locale) ORDER BY position ASC, id ASC");
            $stmt->execute(['site' => $siteId, 'area' => $areaKey, 'locale' => $locale]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($rows === []) {
                return '';
            }
            $out = '<div class="vz-widget-area vz-widget-area--' . Security::e($areaKey) . '">';
            foreach ($rows as $w) {
                $out .= self::renderSingle($pdo, $siteId, $w, $locale);
            }
            return $out . '</div>';
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * @param array<string,mixed> $widget
     */
    private static function renderSingle(PDO $pdo, int $siteId, array $widget, string $locale): string
    {
        $type = (string) ($widget['widget_type'] ?? '');
        $title = trim((string) ($widget['title'] ?? ''));
        $cfg = json_decode((string) ($widget['config_json'] ?? '{}'), true);
        if (!is_array($cfg)) {
            $cfg = [];
        }
        $head = $title !== '' ? '<h3 class="vz-widget-title">' . Security::e($title) . '</h3>' : '';

        if (isset(self::$customTypes[$type])) {
            try {
                return '<section class="vz-widget vz-widget--' . Security::e($type) . '">' . $head . (string) (self::$customTypes[$type]['render'])($cfg, $locale) . '</section>';
            } catch (Throwable) {
                return '';
            }
        }

        $limit = max(1, min(20, (int) ($cfg['limit'] ?? 5)));
        $body = match ($type) {
            'search' => '<form class="vz-widget-search" method="get" action="/' . Security::e($locale) . '/search"><input type="search" name="q" placeholder="جست‌وجو در سایت…" required><button type="submit">جست‌وجو</button></form>',
            'recent_posts' => self::renderRecentPosts($pdo, $locale, $limit),
            'categories' => self::renderTaxonomyList($pdo, $siteId, 'category', $locale),
            'tag_cloud' => self::renderTagCloud($pdo, $siteId, $locale),
            'newsletter' => '<form class="vz-widget-newsletter" method="post" action="/newsletter/subscribe"><input type="email" name="email" placeholder="ایمیل شما…" required><button type="submit">عضویت</button></form>',
            'text_box' => '<p>' . nl2br(Security::e((string) ($cfg['text'] ?? ''))) . '</p>'
                . (!empty($cfg['cta_url']) && (str_starts_with((string) $cfg['cta_url'], '/') || str_starts_with((string) $cfg['cta_url'], 'https://'))
                    ? '<a class="vz-widget-cta" href="' . Security::e((string) $cfg['cta_url']) . '">' . Security::e((string) ($cfg['cta_label'] ?: 'ادامه')) . '</a>'
                    : ''),
            default => '',
        };
        if ($body === '') {
            return '';
        }
        return '<section class="vz-widget vz-widget--' . Security::e($type) . '">' . $head . $body . '</section>';
    }

    private static function renderRecentPosts(PDO $pdo, string $locale, int $limit): string
    {
        $stmt = $pdo->prepare("SELECT slug, title, published_at FROM cms_pages WHERE locale = :locale AND content_type = 'post' AND status = 'published' AND trash_status = 'active' ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute(['locale' => $locale]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return '<p class="muted">هنوز نوشته‌ای منتشر نشده است.</p>';
        }
        $out = '<ul class="vz-widget-list">';
        foreach ($rows as $r) {
            $out .= '<li><a href="/' . Security::e($locale) . '/page/' . Security::e((string) $r['slug']) . '">' . Security::e((string) $r['title']) . '</a></li>';
        }
        return $out . '</ul>';
    }

    private static function renderTaxonomyList(PDO $pdo, int $siteId, string $taxonomy, string $locale): string
    {
        $terms = TaxonomyService::listTerms($pdo, $siteId, $taxonomy, $locale);
        if ($terms === []) {
            return '<p class="muted">دسته‌ای ثبت نشده است.</p>';
        }
        $out = '<ul class="vz-widget-list">';
        foreach ($terms as $t) {
            $out .= '<li><a href="/' . Security::e($locale) . '/category/' . Security::e((string) $t['slug']) . '">' . Security::e((string) $t['name']) . ' <small>(' . (int) ($t['item_count'] ?? 0) . ')</small></a></li>';
        }
        return $out . '</ul>';
    }

    private static function renderTagCloud(PDO $pdo, int $siteId, string $locale): string
    {
        $terms = TaxonomyService::listTerms($pdo, $siteId, 'tag', $locale);
        if ($terms === []) {
            return '';
        }
        $out = '<div class="vz-tag-cloud">';
        foreach (array_slice($terms, 0, 30) as $t) {
            $out .= '<a class="vz-tag-chip" href="/' . Security::e($locale) . '/tag/' . Security::e((string) $t['slug']) . '">#' . Security::e((string) $t['name']) . '</a>';
        }
        return $out . '</div>';
    }
}
