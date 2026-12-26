<?php
declare(strict_types=1);

namespace VazinCMS;

use PDO;

final class PostMetaService
{
    /** @var array<int,bool> */
    private static array $initialized = [];

    /**
     * Apply before ordering or pagination to avoid short pages and inflated counts.
     * The calling query must use cms_pages p and bind the site even in legacy mode.
     */
    public static function publicListing(PDO $pdo, int $siteId, array &$params): string
    {
        self::ensureSchema($pdo);
        $params['visibility_site'] = $siteId;
        $params['visibility_now'] = gmdate('Y-m-d H:i:s');
        return "(p.published_at IS NULL OR p.published_at <= :visibility_now)
            AND NOT EXISTS (SELECT 1 FROM cms_post_meta m
                WHERE m.site_id = :visibility_site AND m.page_id = p.id
                AND (m.post_password <> '' OR m.editorial_state <> 'published'))";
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
        $pdo->exec("CREATE TABLE IF NOT EXISTS cms_post_meta (
            id {$pk},
            site_id INTEGER NOT NULL DEFAULT 1,
            page_id INTEGER NOT NULL,
            editorial_state VARCHAR(30) NOT NULL DEFAULT 'draft',
            excerpt TEXT NOT NULL DEFAULT '',
            post_password VARCHAR(255) NOT NULL DEFAULT '',
            is_sticky INTEGER NOT NULL DEFAULT 0,
            author_id INTEGER NOT NULL DEFAULT 0,
            allow_comments INTEGER NOT NULL DEFAULT 1,
            updated_at VARCHAR(40) NOT NULL DEFAULT ''
        )");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_cms_post_meta_site_page ON cms_post_meta(site_id, page_id)");
        self::$initialized[$hash] = true;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function save(PDO $pdo, int $siteId, int $pageId, array $data): void
    {
        if ($pageId < 1) {
            return;
        }
        self::ensureSchema($pdo);
        $state = in_array(($data['editorial_state'] ?? ''), ['draft', 'pending_review', 'scheduled', 'published', 'private'], true)
            ? (string) $data['editorial_state']
            : 'draft';
        $excerpt = mb_substr(trim((string) ($data['excerpt'] ?? '')), 0, 500);
        $rawPassword = trim((string) ($data['post_password'] ?? ''));
        $sticky = !empty($data['is_sticky']) ? 1 : 0;
        $authorId = max(0, (int) ($data['author_id'] ?? 0));
        $allowComments = isset($data['allow_comments']) ? (!empty($data['allow_comments']) ? 1 : 0) : 1;

        $existing = self::get($pdo, $siteId, $pageId);
        $passwordToStore = $rawPassword;
        if ($rawPassword !== '' && !str_starts_with($rawPassword, '$2y$') && !str_starts_with($rawPassword, '$argon2')) {
            $passwordToStore = password_hash($rawPassword, PASSWORD_DEFAULT);
        } elseif ($rawPassword === '••••••••') {
            $passwordToStore = (string) ($existing['raw_hash'] ?? '');
        }

        $chk = $pdo->prepare('SELECT id FROM cms_post_meta WHERE site_id = :site AND page_id = :pid');
        $chk->execute(['site' => $siteId, 'pid' => $pageId]);
        if ($chk->fetchColumn()) {
            $pdo->prepare('UPDATE cms_post_meta SET editorial_state=:st, excerpt=:ex, post_password=:pw, is_sticky=:sk, author_id=CASE WHEN :au > 0 THEN :au2 ELSE author_id END, allow_comments=:ac, updated_at=:now WHERE site_id=:site AND page_id=:pid')->execute([
                'st' => $state,
                'ex' => $excerpt,
                'pw' => $passwordToStore,
                'sk' => $sticky,
                'au' => $authorId,
                'au2' => $authorId,
                'ac' => $allowComments,
                'now' => gmdate('Y-m-d H:i:s'),
                'site' => $siteId,
                'pid' => $pageId,
            ]);
            return;
        }
        $pdo->prepare('INSERT INTO cms_post_meta(site_id, page_id, editorial_state, excerpt, post_password, is_sticky, author_id, allow_comments, updated_at) VALUES(:site, :pid, :st, :ex, :pw, :sk, :au, :ac, :now)')->execute([
            'site' => $siteId,
            'pid' => $pageId,
            'st' => $state,
            'ex' => $excerpt,
            'pw' => $passwordToStore,
            'sk' => $sticky,
            'au' => $authorId,
            'ac' => $allowComments,
            'now' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    public static function get(PDO $pdo, int $siteId, int $pageId): array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT * FROM cms_post_meta WHERE site_id = :site AND page_id = :pid LIMIT 1');
        $stmt->execute(['site' => $siteId, 'pid' => $pageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return [
                'editorial_state' => '',
                'excerpt' => '',
                'has_password' => false,
                'post_password' => '',
                'raw_hash' => '',
                'is_sticky' => false,
                'author_id' => 0,
                'allow_comments' => true,
            ];
        }
        $hash = (string) ($row['post_password'] ?? '');
        return [
            'editorial_state' => (string) ($row['editorial_state'] ?? ''),
            'excerpt' => (string) ($row['excerpt'] ?? ''),
            'has_password' => $hash !== '',
            'post_password' => $hash !== '' ? '••••••••' : '',
            'raw_hash' => $hash,
            'is_sticky' => (int) ($row['is_sticky'] ?? 0) === 1,
            'author_id' => (int) ($row['author_id'] ?? 0),
            'allow_comments' => (int) ($row['allow_comments'] ?? 1) === 1,
        ];
    }

    public static function verifyPassword(PDO $pdo, int $siteId, int $pageId, string $candidate): bool
    {
        $meta = self::get($pdo, $siteId, $pageId);
        if (empty($meta['has_password'])) {
            return true;
        }
        return password_verify($candidate, (string) $meta['raw_hash']);
    }
}
