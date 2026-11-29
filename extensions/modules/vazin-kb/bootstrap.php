<?php
declare(strict_types=1);

require_once __DIR__ . '/KbService.php';

use VazinCMS\{Access, ModuleContext, Security, UiLocale, View};
use VazinCMS\Modules\Kb\KbService;

return static function (ModuleContext $module): void {
    $service = static fn(): KbService => new KbService($module->db());
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $module->registerBlock('articles', [
        'label' => 'مقالات پایگاه دانش',
        'category' => 'content',
        'schema' => ['limit' => 'int', 'heading' => 'string'],
    ], static function (array $data) use ($service, $esc): string {
        $items = $service()->listArticles(true, '', max(1, min(20, (int) ($data['limit'] ?? 6))));
        $heading = trim((string) ($data['heading'] ?? 'مرکز راهنما و پایگاه دانش'));
        $html = '<section class="cms-features"><h3>' . $esc($heading) . '</h3>';
        foreach ($items as $art) {
            $html .= '<article class="cms-feature-card"><span class="vz-badge">' . $esc((string) $art['category_name']) . '</span><h4><a href="/kb?slug=' . $esc((string) $art['slug']) . '">' . $esc((string) $art['title']) . '</a></h4></article>';
        }
        return $html . '</section>';
    });

    $module->api('GET', 'articles', static fn(array $in, array $q): array => [
        'items' => $service()->listArticles(true, (string) ($q['q'] ?? '')),
    ]);

    $module->any('/kb', static function () use ($service): void {
        $svc = $service();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['article_id'], $_POST['helpful'])) {
            Security::verifyCsrf();
            $svc->voteHelpful((int) $_POST['article_id'], $_POST['helpful'] === 'yes');
        }
        $slug = trim((string) ($_GET['slug'] ?? ''));
        $activeArticle = $slug !== '' ? $svc->findBySlug($slug) : null;
        $query = trim((string) ($_GET['q'] ?? ''));
        View::renderPublic('kb', [
            'locale' => UiLocale::detect(),
            'meta' => ['title' => $activeArticle ? $activeArticle['title'] . ' | پایگاه دانش' : 'پایگاه دانش و راهنما', 'description' => 'مرکز آموزش و پشتیبانی'],
            'articles' => $svc->listArticles(true, $query),
            'activeArticle' => $activeArticle,
            'query' => $query,
        ]);
    });

    $module->any('/admin/kb', static function () use ($service): void {
        $user = Access::require('content');
        $svc = $service();
        $message = '';
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            try {
                $svc->createArticle($_POST);
                $message = 'مقاله راهنما منتشر شد.';
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
        View::render('kb-admin', [
            'title' => 'پایگاه دانش (KB)',
            'user' => $user,
            'articles' => $svc->listArticles(false),
            'message' => $message,
            'error' => $error,
        ]);
    });
};
