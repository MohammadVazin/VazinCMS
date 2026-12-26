<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use VazinCMS\Version;

final class DocumentationController
{
    /** Local documentation stays attached to the installed release, including offline. */
    public function page(string $section = 'docs'): void
    {
        $fa = ($_GET['lang'] ?? 'en') === 'fa';
        $documents = [
            'docs' => $fa ? 'docs/INSTALL-FA.md' : 'docs/INSTALL.md',
            'download' => $fa ? 'docs/INSTALL-FA.md' : 'docs/INSTALL.md',
            'developers' => $fa ? 'docs/UPGRADE-ROLLBACK-FA.md' : 'docs/UPGRADE-ROLLBACK.md',
            'extensions' => $fa ? 'docs/EXTENSIONS-FA.md' : 'docs/OWNER-TOOLS.md',
            'themes' => $fa ? 'docs/EXTENSIONS-FA.md' : 'docs/OWNER-TOOLS.md',
            'changelog' => 'CHANGELOG.md',
        ];
        if (!isset($documents[$section])) {
            http_response_code(404);
            return;
        }
        $installed = true;
        $version = Version::current();
        $root = dirname(__DIR__, 2);
        $localDocument = $root . '/' . $documents[$section];
        $document = is_file($localDocument) ? (string) file_get_contents($localDocument) : '';
        $documentFa = $fa && $section !== 'changelog';
        require $root . '/docs/portal/page.php';
    }

    public function openApi(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        readfile(dirname(__DIR__, 2) . '/public/openapi-v3.json');
    }
}
