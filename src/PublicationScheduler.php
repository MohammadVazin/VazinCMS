<?php
declare(strict_types=1);

namespace VazinCMS;

use PDO;
use Throwable;

final class PublicationScheduler
{
    /**
     * Opportunistically publish scheduled posts whose `published_at <= UTC now` (throttled to at most once every 45s).
     */
    public static function tickIfNeeded(PDO $pdo): int
    {
        try {
            $stampFile = RuntimePaths::cache() . '/scheduler-last-tick.txt';
            if (is_file($stampFile) && (time() - (int) @filemtime($stampFile)) < 45) {
                return 0;
            }
            @file_put_contents($stampFile, (string) time());
            return self::publishDue($pdo);
        } catch (Throwable) {
            return 0;
        }
    }

    public static function publishDue(PDO $pdo): int
    {
        PostMetaService::ensureSchema($pdo);
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $pdo->prepare("SELECT m.site_id, m.page_id FROM cms_post_meta m INNER JOIN cms_pages p ON p.id = m.page_id WHERE m.editorial_state = 'scheduled' AND p.status = 'draft' AND p.trash_status = 'active' AND p.published_at IS NOT NULL AND p.published_at <= :now LIMIT 50");
        $stmt->execute(['now' => $now]);
        $due = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($due === []) {
            return 0;
        }
        $publishedCount = 0;
        foreach ($due as $row) {
            $pageId = (int) $row['page_id'];
            $siteId = (int) $row['site_id'];
            $pdo->prepare("UPDATE cms_pages SET status = 'published', updated_at = CURRENT_TIMESTAMP WHERE id = :id")->execute(['id' => $pageId]);
            $pdo->prepare("UPDATE cms_post_meta SET editorial_state = 'published', updated_at = :now WHERE site_id = :site AND page_id = :id")->execute([
                'now' => $now,
                'site' => $siteId,
                'id' => $pageId,
            ]);
            SearchIndex::refreshPage($pdo, $pageId);
            CacheStore::invalidateTag('content');
            PageCacheService::flushAll();
            ExtensionRuntime::emit('content.published_scheduled', ['page_id' => $pageId, 'site_id' => $siteId]);
            $publishedCount++;
        }
        return $publishedCount;
    }
}
