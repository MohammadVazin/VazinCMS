<?php
declare(strict_types=1);
namespace VazinCMS;

use RuntimeException;

/** Always render with the local, reviewed template. Never execute files from a download. */
final class ProjectPortal
{
    /** @return array<string,string> Relative public paths and their exact contents. */
    public static function files(string $version, bool $mirror = false): array
    {
        if (!preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $version)) {
            throw new RuntimeException('Invalid portal version.');
        }
        $root = dirname(__DIR__);
        $files = [];
        foreach (['index.html' => false, 'about/fa/index.html' => true] as $file => $fa) {
            ob_start();
            try {
                require $root . '/docs/portal/page.php';
                $files[$file] = ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
        foreach ([
            'project-assets/vazin-ui.css' => 'docs/portal/vazin-ui.css',
            'project-assets/portal.css' => 'docs/portal/portal.css',
            'assets/Vazirmatn.woff2' => 'public/assets/Vazirmatn.woff2',
            'assets/OFL-Vazirmatn.txt' => 'public/assets/OFL-Vazirmatn.txt',
        ] as $file => $source) {
            $files[$file] = file_get_contents($root . '/' . $source);
            if (!$files[$file]) throw new RuntimeException('Cannot read ' . $source);
        }
        return $files;
    }

    public static function write(string $output, array $files): void
    {
        if (file_exists($output) || !mkdir($output, 0755, true)) {
            throw new RuntimeException('Use a new output directory.');
        }
        foreach ($files as $file => $contents) {
            $path = $output . '/' . $file;
            $parent = dirname($path);
            if ((!is_dir($parent) && !mkdir($parent, 0755, true))
                || file_put_contents($path, $contents) !== strlen($contents)) {
                throw new RuntimeException('Cannot write ' . $file);
            }
        }
    }
}
