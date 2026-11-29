<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use Throwable;
use VazinCMS\{Access, Audit, Database, Security, SiteContext, SiteScopeMode, SiteScopedContentRepository, TaxonomyService, View};

final class TaxonomyAdminController
{
    public function admin(): void
    {
        $user = Access::require('content');
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        $error = null;
        $message = isset($_GET['saved']) ? 'تغییرات طبقه‌بندی با موفقیت ذخیره شد.' : null;
        $taxonomies = TaxonomyService::allTaxonomies($pdo, $siteId);
        $activeTax = strtolower(trim((string) ($_GET['taxonomy'] ?? $_POST['taxonomy_key'] ?? 'category')));
        if (!isset($taxonomies[$activeTax])) {
            $activeTax = 'category';
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $action = (string) ($_POST['action'] ?? 'save_term');
            try {
                if ($action === 'save_taxonomy') {
                    $types = array_filter(array_map('trim', explode(',', (string) ($_POST['object_types'] ?? 'post'))));
                    TaxonomyService::saveCustomTaxonomy(
                        $pdo,
                        $siteId,
                        (string) ($_POST['new_taxonomy_key'] ?? ''),
                        (string) ($_POST['new_taxonomy_label'] ?? ''),
                        !empty($_POST['is_hierarchical']),
                        $types ?: ['post']
                    );
                    $newKey = strtolower(trim((string) ($_POST['new_taxonomy_key'] ?? 'category')));
                    Audit::log('cms.taxonomy_saved', 'طبقه‌بندی سفارشی ذخیره شد', (int) $user['id'], ['taxonomy' => $newKey]);
                    header('Location: /admin/taxonomies?taxonomy=' . rawurlencode($newKey) . '&saved=1');
                    return;
                }
                if ($action === 'delete_term') {
                    $termId = (int) ($_POST['term_id'] ?? 0);
                    TaxonomyService::deleteTerm($pdo, $siteId, $termId);
                    Audit::log('cms.term_deleted', 'جمله طبقه‌بندی حذف شد', (int) $user['id'], ['term_id' => $termId]);
                    header('Location: /admin/taxonomies?taxonomy=' . rawurlencode($activeTax) . '&saved=1');
                    return;
                }
                $term = TaxonomyService::saveTerm($pdo, $siteId, $_POST);
                Audit::log('cms.term_saved', 'دسته یا برچسب ذخیره شد', (int) $user['id'], ['term_id' => $term['id'] ?? 0, 'taxonomy' => $activeTax]);
                header('Location: /admin/taxonomies?taxonomy=' . rawurlencode($activeTax) . '&saved=1');
                return;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $taxonomies = TaxonomyService::allTaxonomies($pdo, $siteId);
        $terms = TaxonomyService::listTerms($pdo, $siteId, $activeTax);
        $editId = (int) ($_GET['edit'] ?? 0);
        $editTerm = $editId > 0 ? TaxonomyService::findTerm($pdo, $siteId, $editId) : null;
        $title = 'دسته‌بندی‌ها و برچسب‌ها';
        View::render('taxonomies', compact('user', 'taxonomies', 'activeTax', 'terms', 'editTerm', 'error', 'message', 'title'));
    }

    public function publicTerm(string $locale, string $taxonomy, string $slug): void
    {
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        $term = TaxonomyService::findTermBySlug($pdo, $siteId, $taxonomy, $locale, $slug);
        $siteName = $this->siteName($pdo);
        $menu = $this->menu($pdo, $locale);
        if ($term === null) {
            http_response_code(404);
            View::renderPublic('not-found', compact('locale', 'siteName', 'menu'));
            return;
        }
        $items = TaxonomyService::publishedPagesForTerm($pdo, $siteId, (int) $term['id'], $locale, 36);
        $meta = [
            'title' => $term['name'] . ' | ' . $siteName,
            'description' => (string) ($term['description'] ?: ('آرشیو مطالب «' . $term['name'] . '» در ' . $siteName)),
        ];
        View::renderPublic('taxonomy-archive', compact('locale', 'taxonomy', 'term', 'items', 'siteName', 'menu', 'meta'));
    }

    private function siteName(\PDO $pdo): string
    {
        if (SiteScopeMode::active($pdo)) {
            $map = (new SiteScopedContentRepository($pdo, SiteContext::id()))->settingsMap();
            return (string) ($map['site_name'] ?? 'VazinCMS');
        }
        $stmt = $pdo->prepare("SELECT setting_value FROM cms_settings WHERE setting_key = 'site_name' LIMIT 1");
        $stmt->execute();
        return (string) ($stmt->fetchColumn() ?: 'VazinCMS');
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function menu(\PDO $pdo, string $locale): array
    {
        if (SiteScopeMode::active($pdo)) {
            return (new SiteScopedContentRepository($pdo, SiteContext::id()))->menuItems($locale);
        }
        $stmt = $pdo->prepare('SELECT label, url FROM cms_menu_items WHERE locale = :locale AND is_enabled = 1 ORDER BY position, id');
        $stmt->execute(['locale' => $locale]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
