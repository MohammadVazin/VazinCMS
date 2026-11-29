<?php
declare(strict_types=1);

require_once __DIR__ . '/CampaignService.php';

use VazinCMS\{Access, ModuleContext, Security, View};
use VazinCMS\Modules\Campaigns\CampaignService;

return static function (ModuleContext $module): void {
    $service = static fn(): CampaignService => new CampaignService($module->db());
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $module->registerBlock('countdown', [
        'label' => 'جشنواره فروش و شمارش معکوس',
        'category' => 'marketing',
        'schema' => ['campaign_key' => 'string'],
    ], static function (array $data) use ($service, $esc): string {
        $items = $service()->listActive(5);
        if ($items === []) {
            return '';
        }
        $camp = $items[0];
        foreach ($items as $it) {
            if (!empty($data['campaign_key']) && $it['campaign_key'] === $data['campaign_key']) {
                $camp = $it;
                break;
            }
        }
        $cta = (string) ($camp['cta_url'] ?? '/shop');
        $safeCta = (str_starts_with($cta, '/') || str_starts_with($cta, 'https://')) ? $cta : '/shop';
        $couponHtml = !empty($camp['coupon_code']) ? ' <code dir="ltr" style="background:#fff;color:#1e3a8a;padding:3px 10px;border-radius:8px">' . $esc((string) $camp['coupon_code']) . '</code>' : '';
        return '<section class="cms-cta-banner" data-ends-at="' . $esc((string) $camp['ends_at']) . '">'
            . '<h3>🔥 ' . $esc((string) $camp['title']) . '</h3>'
            . '<p>' . $esc((string) $camp['message']) . $couponHtml . '</p>'
            . '<small style="display:block;opacity:.9;margin-bottom:10px">مهلت جشنواره تا: <span dir="ltr">' . $esc((string) $camp['ends_at']) . '</span></small>'
            . '<a class="cms-cta-btn" href="' . $esc($safeCta) . '">' . $esc((string) ($camp['cta_label'] ?: 'مشاهده پیشنهاد')) . '</a>'
            . '</section>';
    });

    $module->api('GET', 'active', static fn(): array => ['items' => $service()->listActive()]);

    $module->any('/admin/campaigns', static function () use ($service): void {
        $user = Access::require('sales');
        $svc = $service();
        $message = '';
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            try {
                $svc->createCampaign($_POST);
                $message = 'کمپین فروش جدید فعال شد.';
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
        View::render('campaigns-admin', [
            'title' => 'کمپین‌ها و جشنواره‌های فروش',
            'user' => $user,
            'campaigns' => $svc->listActive(50),
            'message' => $message,
            'error' => $error,
        ]);
    });
};
