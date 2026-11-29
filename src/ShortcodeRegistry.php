<?php
declare(strict_types=1);

namespace VazinCMS;

use Throwable;

final class ShortcodeRegistry
{
    /** @var array<string,callable> */
    private static array $handlers = [];

    private static bool $bootedDefaults = false;

    public static function register(string $tag, callable $handler): void
    {
        $tag = strtolower(trim($tag));
        if (preg_match('/^[a-z0-9][a-z0-9_-]{1,48}$/', $tag) === 1) {
            self::$handlers[$tag] = $handler;
        }
    }

    /**
     * @return list<string>
     */
    public static function tags(): array
    {
        self::bootDefaults();
        return array_keys(self::$handlers);
    }

    public static function reset(): void
    {
        self::$handlers = [];
        self::$bootedDefaults = false;
    }

    /**
     * Safely expand registered `[tag attr="value"]content[/tag]` or `[tag attr="value"]` shortcodes.
     * Unknown shortcodes are left untouched as escaped text. Never uses eval().
     */
    public static function process(string $html, string $locale = 'fa', int $depth = 0): string
    {
        if ($depth > 2 || !str_contains($html, '[')) {
            return $html;
        }
        self::bootDefaults();
        if (self::$handlers === []) {
            return $html;
        }

        $pattern = '/\[([a-z0-9][a-z0-9_-]{1,48})([^\]]*)\](?:(.*?)\[\/\1\])?/is';
        return (string) preg_replace_callback($pattern, static function (array $m) use ($locale, $depth): string {
            $tag = strtolower($m[1]);
            if (!isset(self::$handlers[$tag])) {
                return $m[0];
            }
            $attrs = self::parseAttributes($m[2] ?? '');
            $attrs['_locale'] = $locale;
            $inner = isset($m[3]) ? self::process($m[3], $locale, $depth + 1) : '';
            try {
                return (string) (self::$handlers[$tag])($attrs, $inner);
            } catch (Throwable $e) {
                error_log('[VazinCMS shortcode=' . $tag . '] ' . $e->getMessage());
                return '';
            }
        }, $html);
    }

    /**
     * @return array<string,string>
     */
    public static function parseAttributes(string $raw): array
    {
        $attrs = [];
        if (preg_match_all('/([a-zA-Z0-9_-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'\]]+))/u', $raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $key = strtolower($m[1]);
                $val = $m[2] !== '' ? $m[2] : ($m[3] !== '' ? $m[3] : ($m[4] ?? ''));
                $attrs[$key] = html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        return $attrs;
    }

    private static function bootDefaults(): void
    {
        if (self::$bootedDefaults) {
            return;
        }
        self::$bootedDefaults = true;

        self::register('button', static function (array $attrs): string {
            $url = trim((string) ($attrs['url'] ?? '/'));
            if (!str_starts_with($url, '/') && !str_starts_with($url, 'https://')) {
                return '';
            }
            $label = trim((string) ($attrs['label'] ?? 'مشاهده'));
            return '<p class="cms-button"><a href="' . Security::e($url) . '">' . Security::e($label) . '</a></p>';
        });

        self::register('callout', static function (array $attrs, string $inner): string {
            $tone = in_array(($attrs['tone'] ?? 'info'), ['info', 'success', 'warning', 'danger'], true) ? $attrs['tone'] : 'info';
            $title = Security::e((string) ($attrs['title'] ?? 'نکته مهم'));
            return '<aside class="cms-callout cms-callout--' . $tone . '"><strong>' . $title . '</strong><p>' . Security::e(strip_tags($inner)) . '</p></aside>';
        });

        self::register('search_box', static function (array $attrs): string {
            $locale = preg_replace('/[^a-z]/', '', (string) ($attrs['_locale'] ?? 'fa')) ?: 'fa';
            $ph = Security::e((string) ($attrs['placeholder'] ?? 'جست‌وجو در مطالب، محصولات و دوره‌ها…'));
            return '<form class="vz-inline-search" method="get" action="/' . $locale . '/search"><input type="search" name="q" placeholder="' . $ph . '" required><button type="submit">جست‌وجو</button></form>';
        });

        self::register('recent_posts', static function (array $attrs): string {
            if (!class_exists(Database::class)) {
                return '';
            }
            $locale = preg_replace('/[^a-z]/', '', (string) ($attrs['locale'] ?? $attrs['_locale'] ?? 'fa')) ?: 'fa';
            $limit = max(1, min(12, (int) ($attrs['count'] ?? 4)));
            $pdo = Database::connection();
            $stmt = $pdo->prepare("SELECT slug, title, meta_description, published_at FROM cms_pages WHERE locale = :locale AND content_type = 'post' AND status = 'published' AND trash_status = 'active' ORDER BY id DESC LIMIT " . $limit);
            $stmt->execute(['locale' => $locale]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if ($rows === []) {
                return '';
            }
            $out = '<div class="vz-recent-posts-grid">';
            foreach ($rows as $r) {
                $out .= '<article class="vz-post-card"><h3><a href="/' . Security::e($locale) . '/page/' . Security::e((string) $r['slug']) . '">' . Security::e((string) $r['title']) . '</a></h3>';
                if (!empty($r['meta_description'])) {
                    $out .= '<p>' . Security::e((string) $r['meta_description']) . '</p>';
                }
                $out .= '</article>';
            }
            return $out . '</div>';
        });

        self::register('categories', static function (array $attrs): string {
            if (!class_exists(Database::class)) {
                return '';
            }
            $locale = preg_replace('/[^a-z]/', '', (string) ($attrs['locale'] ?? $attrs['_locale'] ?? 'fa')) ?: 'fa';
            $terms = TaxonomyService::listTerms(Database::connection(), SiteContext::id(), 'category', $locale);
            if ($terms === []) {
                return '';
            }
            $out = '<div class="vz-tag-cloud">';
            foreach ($terms as $t) {
                $out .= '<a class="vz-tag-chip" href="/' . Security::e($locale) . '/category/' . Security::e((string) $t['slug']) . '">' . Security::e((string) $t['name']) . ' (' . (int) $t['item_count'] . ')</a>';
            }
            return $out . '</div>';
        });

        // Bridge shortcodes directly to Module Blocks when active!
        $moduleBridges = [
            'product_grid'      => 'vazin-commerce/product-grid',
            'course_grid'       => 'vazin-lms/course-grid',
            'booking_scheduler' => 'vazin-booking/service-scheduler',
            'form'              => 'vazin-forms/form',
            'reviews'           => 'vazin-comments/reviews',
            'paywall'           => 'vazin-memberships/paywall',
            'slider'            => 'vazin-sliders/carousel',
            'countdown'         => 'vazin-campaigns/countdown',
            'kb_articles'       => 'vazin-kb/articles',
        ];
        foreach ($moduleBridges as $sc => $blockKey) {
            self::register($sc, static function (array $attrs) use ($blockKey): string {
                if (!class_exists(BlockRegistry::class) || !BlockRegistry::has($blockKey)) {
                    return '';
                }
                return BlockRegistry::render($blockKey, $attrs);
            });
        }
    }
}
