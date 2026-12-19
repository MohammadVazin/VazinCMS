<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use Throwable;
use VazinCMS\{Audit, Auth, CacheStore, Database, PageCacheService, Security, SiteContext, SiteDesign, SiteScopedContentRepository, SiteScopedContentWriter, View};

final class SiteCustomizerController
{
    public function handle(): void
    {
        $user = Auth::requireUser(['owner']);
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        $actor = (int) $user['id'];
        header('Cache-Control: no-store');
        $settings = (new SiteScopedContentRepository($pdo, $siteId))->settingsMap();
        $fields = ['site_name' => 160, 'site_tagline' => 240, 'primary_color' => 7, 'footer_text' => 500];
        $defaults = ['site_name' => 'VazinCMS', 'primary_color' => '#3156d3'];
        $values = [];
        foreach ($fields as $field => $limit) {
            $values[$field] = $settings[$field] ?? $defaults[$field] ?? '';
        }
        $error = false;
        $saved = isset($_GET['saved']);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                Security::verifyCsrf();
            } catch (Throwable) {
                http_response_code(419);
                View::render('error', ['title' => 'درخواست نامعتبر', 'message' => 'فرم را دوباره باز کنید.']);
                return;
            }
            $saved = false;
            try {
                foreach ($fields as $field => $limit) {
                    if (!is_string($_POST[$field] ?? null) || mb_strlen($_POST[$field]) > $limit) {
                        throw new \InvalidArgumentException('invalid_customizer_field');
                    }
                    $values[$field] = trim($_POST[$field]);
                }
                if ($values['site_name'] === '') {
                    throw new \InvalidArgumentException('invalid_site_name');
                }
                SiteDesign::validate(['primary' => $values['primary_color']] + SiteDesign::defaults());
                (new SiteScopedContentWriter($pdo, $siteId))->saveSettings($actor, $values);
                try {
                    PageCacheService::flushAll();
                    CacheStore::invalidateTag('settings');
                    Audit::log('cms.customizer_saved', 'هویت سایت ذخیره شد', $actor, ['site_id' => $siteId]);
                } catch (Throwable) {
                    error_log('[VazinCMS customizer] post-save cache or audit unavailable');
                }
                header('Location: /admin/customizer?saved=1', true, 303);
                return;
            } catch (Throwable) {
                http_response_code(422);
                $error = true;
            }
        }
        View::render('site-customizer', compact('user', 'values', 'error', 'saved'));
    }
}
