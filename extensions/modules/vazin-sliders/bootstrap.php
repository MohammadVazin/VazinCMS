<?php
declare(strict_types=1);

require_once __DIR__ . '/SliderService.php';

use VazinCMS\{Access, ModuleContext, Security, View};
use VazinCMS\Modules\Sliders\SliderService;

return static function (ModuleContext $module): void {
    $service = static fn(): SliderService => new SliderService($module->db());
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $module->registerBlock('carousel', [
        'label' => 'کاروسل و اسلایدر قهرمان',
        'category' => 'design',
        'schema' => ['slider_key' => 'string'],
    ], static function (array $data) use ($service, $esc): string {
        $key = (string) ($data['slider_key'] ?? 'home-hero');
        $slides = $service()->listSlides($key);
        if ($slides === []) {
            return '';
        }
        $out = '<section class="vz-carousel" style="display:grid;grid-auto-flow:column;grid-auto-columns:100%;overflow-x:auto;scroll-snap-type:x mandatory;gap:16px;margin-block:24px" aria-label="اسلایدر">';
        foreach ($slides as $s) {
            $cta = (string) ($s['cta_url'] ?? '');
            $safeCta = (str_starts_with($cta, '/') || str_starts_with($cta, 'https://')) ? $cta : '';
            $out .= '<article class="cms-hero" style="scroll-snap-align:start;margin:0">';
            if (!empty($s['badge'])) {
                $out .= '<span class="cms-hero-badge">' . $esc((string) $s['badge']) . '</span>';
            }
            $out .= '<h2>' . $esc((string) $s['title']) . '</h2>';
            if (!empty($s['subtitle'])) {
                $out .= '<p>' . $esc((string) $s['subtitle']) . '</p>';
            }
            if ($safeCta !== '') {
                $out .= '<a class="cms-hero-cta" href="' . $esc($safeCta) . '">' . $esc((string) ($s['cta_label'] ?: 'مشاهده')) . '</a>';
            }
            $out .= '</article>';
        }
        return $out . '</section>';
    });

    $module->api('GET', 'sliders', static fn(array $in, array $q): array => [
        'items' => $service()->listSlides((string) ($q['key'] ?? '')),
    ]);

    $module->any('/admin/sliders', static function () use ($service): void {
        $user = Access::require('content');
        $svc = $service();
        $message = '';
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            try {
                $svc->addSlide($_POST);
                $message = 'اسلاید جدید به کاروسل اضافه شد.';
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
        View::render('sliders-admin', [
            'title' => 'مدیریت اسلایدرها و بنرها',
            'user' => $user,
            'slides' => $svc->listSlides(),
            'message' => $message,
            'error' => $error,
        ]);
    });
};
