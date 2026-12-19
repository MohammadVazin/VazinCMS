<?php
declare(strict_types=1);

namespace VazinCMS;

use PDO;
use RuntimeException;

/** Project this import's accepted WordPress terms into the editor and portable backup. */
final class WordPressTaxonomyBridge
{
    /** @param array<string,array<string|int,string>> $terms Taxonomy, then slug, then label. */
    public static function attach(PDO $pdo, int $siteId, int $pageId, int $jobId, array $terms): void
    {
        if ($terms === []) {
            return;
        }
        if (!$pdo->inTransaction()) {
            throw new RuntimeException('tenant_wxr_terms_require_transaction');
        }

        // Only the just-created draft can receive links. A replay or a historical
        // job must never replace taxonomies that an editor may have changed.
        $draft = $pdo->prepare(
            "SELECT p.locale FROM cms_pages p
             JOIN cms_site_import_items i ON i.site_id = p.site_id AND i.target_page_id = p.id
                AND i.source_post_id = p.source_ref
             JOIN cms_site_import_jobs j ON j.site_id = i.site_id AND j.id = i.job_id
             WHERE p.site_id = :site AND p.id = :page AND p.status = 'draft'
                AND p.source_provider = 'wordpress' AND j.id = :job
                AND j.source_type = 'wordpress_wxr' AND j.status = 'processing'"
        );
        $draft->execute(['site' => $siteId, 'page' => $pageId, 'job' => $jobId]);
        $locale = $draft->fetchColumn();
        $draft->closeCursor();
        if (!is_string($locale) || $locale === '') {
            throw new RuntimeException('tenant_wxr_draft_mismatch');
        }

        foreach ($terms as $taxonomy => $labels) {
            if (!in_array($taxonomy, ['category', 'tag'], true)) {
                throw new RuntimeException('tenant_wxr_invalid_taxonomy');
            }
            $ids = [];
            foreach ($labels as $slug => $name) {
                $slug = (string) $slug;
                // TaxonomyService caps slugs at 150. Keep long, distinct WXR
                // slugs distinct even when their first 150 bytes are identical.
                if (strlen($slug) > 150) {
                    $slug = substr($slug, 0, 125) . '-' . substr(hash('sha256', $slug), 0, 24);
                }
                $term = TaxonomyService::saveTerm($pdo, $siteId, [
                    'taxonomy_key' => $taxonomy, 'locale' => $locale, 'slug' => $slug, 'name' => $name,
                ]);
                $ids[] = (int) $term['id'];
            }
            TaxonomyService::syncObjectTerms($pdo, $siteId, 'page', $pageId, $taxonomy, $ids);
        }
    }
}
