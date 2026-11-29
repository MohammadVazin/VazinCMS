<?php
declare(strict_types=1);

namespace VazinCMS\Modules\Campaigns;

use InvalidArgumentException;
use VazinCMS\{ModuleDatabase, PageCacheService};

final class CampaignService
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
        $this->db->ensureTable('campaigns', [
            'campaign_key' => 'string:60',
            'title'        => 'string:200',
            'message'      => 'text',
            'coupon_code'  => 'string:60',
            'ends_at'      => 'string:40',
            'cta_label'    => 'string:80',
            'cta_url'      => 'string:500',
            'status'       => 'string:20:default=active',
        ], [['campaign_key']]);
        $this->ready = true;
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function createCampaign(array $input): array
    {
        $this->ensureSchema();
        $title = trim((string) ($input['title'] ?? ''));
        if (mb_strlen($title) < 2) {
            throw new InvalidArgumentException('عنوان کمپین الزامی است.');
        }
        $key = strtolower(trim((string) ($input['campaign_key'] ?? ('camp-' . substr(md5($title . microtime(true)), 0, 6)))));
        if (preg_match('/^[a-z0-9][a-z0-9_-]{1,58}$/', $key) !== 1) {
            $key = 'camp-' . substr(md5($title), 0, 6);
        }
        $id = $this->db->insert('campaigns', [
            'campaign_key' => $key,
            'title' => mb_substr($title, 0, 200),
            'message' => mb_substr(trim((string) ($input['message'] ?? '')), 0, 1000),
            'coupon_code' => strtoupper(mb_substr(trim((string) ($input['coupon_code'] ?? '')), 0, 40)),
            'ends_at' => mb_substr(trim((string) ($input['ends_at'] ?? gmdate('Y-m-d\TH:i', time() + 86400 * 3))), 0, 40),
            'cta_label' => mb_substr(trim((string) ($input['cta_label'] ?? 'مشاهده پیشنهاد')), 0, 80),
            'cta_url' => mb_substr(trim((string) ($input['cta_url'] ?? '/shop')), 0, 500),
            'status' => 'active',
        ]);
        PageCacheService::invalidateTag('module:vazin-campaigns');
        return $this->db->find('campaigns', $id) ?? ['id' => $id];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listActive(int $limit = 20): array
    {
        $this->ensureSchema();
        return $this->db->where('campaigns', ['status' => 'active'], 'id DESC', $limit);
    }
}
