<?php
declare(strict_types=1);

// Render the official introduction separately from installed CMS applications.
if ($argc !== 3 || !preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $argv[2])) {
    fwrite(STDERR, "Usage: php scripts/build-project-portal.php <new-output-directory> <published-install-version>\n");
    exit(2);
}

$output = $argv[1];
$version = $argv[2];
$root = dirname(__DIR__);
if (file_exists($output) || !mkdir($output, 0755, true)) {
    throw new RuntimeException('Use a new output directory.');
}

foreach (['about/fa', 'project-assets', 'assets'] as $directory) {
    if (!mkdir($output . '/' . $directory, 0755, true)) {
        throw new RuntimeException('Cannot create ' . $directory);
    }
}

foreach (['index.html' => false, 'about/fa/index.html' => true] as $file => $fa) {
    ob_start();
    require $root . '/docs/portal/page.php';
    $html = ob_get_clean();
    if (file_put_contents($output . '/' . $file, $html) !== strlen($html)) {
        throw new RuntimeException('Cannot write ' . $file);
    }
}

foreach ([
    'project-assets/vazin-ui.css' => 'docs/portal/vazin-ui.css',
    'project-assets/portal.css' => 'docs/portal/portal.css',
    'assets/Vazirmatn.woff2' => 'public/assets/Vazirmatn.woff2',
    'assets/OFL-Vazirmatn.txt' => 'public/assets/OFL-Vazirmatn.txt',
] as $file => $source) {
    if (!copy($root . '/' . $source, $output . '/' . $file)) {
        throw new RuntimeException('Cannot copy ' . $file);
    }
}
