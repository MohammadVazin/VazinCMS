<?php
declare(strict_types=1);

namespace VazinCMS\Modules\Sliders;

use InvalidArgumentException;
use VazinCMS\{ModuleDatabase, PageCacheService};

final class SliderService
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
        $this->db->ensureTable('slides', [
            'slider_key' => 'string:60',
            'badge'      => 'string:80',
            'title'      => 'string:200',
            'subtitle'   => 'text',
            'image_url'  => 'string:500',
            'cta_label'  => 'string:80',
            'cta_url'    => 'string:500',
            'position'   => 'int:default=1',
            'status'     => 'string:20:default=active',
        ]);
        $this->ready = true;
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function addSlide(array $input): array
    {
        $this->ensureSchema();
        $title = trim((string) ($input['title'] ?? ''));
        if (mb_strlen($title) < 2) {
            throw new InvalidArgumentException('عنوان اسلاید الزامی است.');
        }
        $sliderKey = strtolower(trim((string) ($input['slider_key'] ?? 'home-hero')));
        if (preg_match('/^[a-z0-9][a-z0-9_-]{1,58}$/', $sliderKey) !== 1) {
            $sliderKey = 'home-hero';
        }
        $id = $this->db->insert('slides', [
            'slider_key' => $sliderKey,
            'badge' => mb_substr(trim((string) ($input['badge'] ?? '')), 0, 80),
            'title' => mb_substr($title, 0, 200),
            'subtitle' => mb_substr(trim((string) ($input['subtitle'] ?? '')), 0, 1000),
            'image_url' => mb_substr(trim((string) ($input['image_url'] ?? '')), 0, 500),
            'cta_label' => mb_substr(trim((string) ($input['cta_label'] ?? 'مشاهده')), 0, 80),
            'cta_url' => mb_substr(trim((string) ($input['cta_url'] ?? '/')), 0, 500),
            'position' => max(1, (int) ($input['position'] ?? 1)),
            'status' => 'active',
        ]);
        PageCacheService::invalidateTag('module:vazin-sliders');
        return $this->db->find('slides', $id) ?? ['id' => $id];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listSlides(?string $sliderKey = null): array
    {
        $this->ensureSchema();
        $cond = ['status' => 'active'];
        if ($sliderKey !== null && $sliderKey !== '') {
            $cond['slider_key'] = strtolower(trim($sliderKey));
        }
        return $this->db->where('slides', $cond, 'position ASC, id ASC', 30);
    }
}
