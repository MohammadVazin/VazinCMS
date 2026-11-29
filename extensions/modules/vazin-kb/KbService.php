<?php
declare(strict_types=1);

namespace VazinCMS\Modules\Kb;

use InvalidArgumentException;
use VazinCMS\{ModuleDatabase, PageCacheService};

final class KbService
{
    private bool $ready = false;

    public function __construct(private ModuleDatabase $db)
    {
    }

    public function ensureSchema(): void
    {
        if ($this->ready) {
            return;
        }
        $this->db->ensureTable('articles', [
            'slug'          => 'string:180',
            'category_name' => 'string:120',
            'title'         => 'string:255',
            'body'          => 'text',
            'helpful_yes'   => 'int:default=0',
            'helpful_no'    => 'int:default=0',
            'views'         => 'int:default=0',
            'status'        => 'string:20:default=published',
        ], [['slug']]);
        $this->ready = true;
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function createArticle(array $input): array
    {
        $this->ensureSchema();
        $title = trim((string) ($input['title'] ?? ''));
        $body = trim((string) ($input['body'] ?? ''));
        if (mb_strlen($title) < 2 || mb_strlen($body) < 5) {
            throw new InvalidArgumentException('عنوان و متن مقاله راهنما الزامی است.');
        }
        $rawSlug = strtolower(trim((string) ($input['slug'] ?? '')));
        $slug = preg_replace('/[^a-z0-9-]+/', '-', $rawSlug) ?: ('kb-' . substr(md5($title . microtime(true)), 0, 8));
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'kb-' . substr(md5($title), 0, 8);
        }
        $id = $this->db->insert('articles', [
            'slug' => substr($slug, 0, 170),
            'category_name' => mb_substr(trim((string) ($input['category_name'] ?? 'عمومی')), 0, 120) ?: 'عمومی',
            'title' => mb_substr($title, 0, 250),
            'body' => $body,
            'helpful_yes' => 0,
            'helpful_no' => 0,
            'views' => 0,
            'status' => ($input['status'] ?? 'published') === 'draft' ? 'draft' : 'published',
        ]);
        PageCacheService::invalidateTag('module:vazin-kb');
        return $this->db->find('articles', $id) ?? ['id' => $id];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listArticles(bool $publishedOnly = true, string $query = '', int $limit = 60): array
    {
        $this->ensureSchema();
        $rows = $this->db->where('articles', $publishedOnly ? ['status' => 'published'] : [], 'id DESC', $limit);
        if (trim($query) === '') {
            return $rows;
        }
        $q = mb_strtolower(trim($query));
        return array_values(array_filter($rows, static fn(array $r): bool => str_contains(mb_strtolower($r['title'] . ' ' . $r['body'] . ' ' . $r['category_name']), $q)));
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        $this->ensureSchema();
        return $this->db->findOneBy('articles', ['slug' => strtolower(trim($slug)), 'status' => 'published']);
    }

    public function voteHelpful(int $id, bool $helpful): void
    {
        $this->ensureSchema();
        $row = $this->db->find('articles', $id);
        if ($row === null) {
            return;
        }
        $field = $helpful ? 'helpful_yes' : 'helpful_no';
        $this->db->update('articles', $id, [$field => ((int) ($row[$field] ?? 0)) + 1]);
    }
}
