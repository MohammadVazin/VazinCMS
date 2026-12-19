<?php
declare(strict_types=1);

use VazinCMS\OfficialUpdateSource;

require dirname(__DIR__) . '/src/OfficialUpdateSource.php';
if (PHP_SAPI !== 'cli' || !class_exists(ZipArchive::class)) {
    throw new RuntimeException('Run this contract with CLI PHP and the zip extension.');
}

$check = static function (bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException('Official source contract failed at ' . $test);
};
$reject = static function (callable $call, string $test): void {
    try {
        $call();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException('Unexpected acceptance of ' . $test);
};
// Test internal validation independently of network availability. No alternate source in production.
$call = static fn(string $name, mixed ...$args): mixed =>
    (new ReflectionMethod(OfficialUpdateSource::class, $name))->invoke(null, ...$args);
$base = 'VazinCMS-12.0.5';
$repo = 'https://github.com/MohammadVazin/VazinCMS/releases/';
$name = $base . '.zip';
$sum = hash('sha256', 'fixture') . '  ' . $name . "\n";
$asset = static fn(string $file, string $bytes): array => [
    'name' => $file, 'state' => 'uploaded', 'size' => strlen($bytes),
    'browser_download_url' => $repo . 'download/v12.0.5/' . $file,
    'digest' => 'sha256:' . hash('sha256', $bytes),
];
$metadata = [
    'tag_name' => 'v12.0.5', 'draft' => false, 'prerelease' => false,
    'html_url' => $repo . 'tag/v12.0.5',
    'assets' => [$asset($name, 'fixture'), $asset($name . '.sha256', $sum)],
];
[$release, $checksum] = $call('metadata', $metadata);
$check($release === ['version' => '12.0.5', 'sha256' => hash('sha256', 'fixture'), 'size' => 7], 'metadata');
$call('checkChecksum', $release, $checksum, $sum);
foreach ([
    ['draft' => true], ['prerelease' => true], ['tag_name' => 'v12.0.5-rc1'],
    ['assets' => [$metadata['assets'][0]]], ['assets' => [...$metadata['assets'], $metadata['assets'][0]]],
    ['assets' => [['size' => 30000000] + $metadata['assets'][0], $checksum]],
    ['assets' => [['digest' => null] + $metadata['assets'][0], $checksum]],
    ['assets' => [['browser_download_url' => 'https://example.test/not-official.zip'] + $metadata['assets'][0], $checksum]],
] as $index => $wrong) {
    $reject(fn() => $call('metadata', $wrong + $metadata), 'metadata ' . $index);
}
$reject(fn() => $call('checkChecksum', $release, $checksum, $sum . ' '), 'checksum length');
$wrongSum = str_replace($name, 'VazinCMS-12.0.6.zip', $sum);
$reject(fn() => $call('checkChecksum', $release, $asset($name . '.sha256', $wrongSum), $wrongSum), 'wrong checksum name');
$reject(fn() => $call('checkChecksum', $release, $checksum, strtoupper($sum)), 'checksum digest');
$cdn = 'https://release-assets.githubusercontent.com/github-production-release-asset/1377412684/'
     . 'c64e4381-604c-42e9-92e8-9a3371912db6?signature=test';
$check($call('assetRedirect', $cdn), 'canonical asset');
foreach (['http://example.test/', str_replace('1377412684', '123', $cdn),
    str_replace('.com/', '.com.example.test/', $cdn), str_replace('.com/', '.com@bad.example/', $cdn),
    str_replace('https:', 'http:', $cdn), $cdn . '#fragment'] as $redirect) {
    $check(!$call('assetRedirect', $redirect), 'untrusted redirect');
}

$parent = realpath(sys_get_temp_dir());
$check(is_string($parent), 'temporary parent');
$root = $parent . DIRECTORY_SEPARATOR . 'vazincms-update-' . bin2hex(random_bytes(12));
$check(mkdir($root, 0700) && realpath($root) === $root, 'private temporary directory');
$folder = static function () use ($root): string {
    $path = $root . DIRECTORY_SEPARATOR . bin2hex(random_bytes(8));
    if (!mkdir($path, 0700)) throw new RuntimeException('Cannot create disposable fixture.');
    return $path;
};
try {
    $valid = [
        'VERSION' => "12.0.5\n",
        'public/index.php' => '<?php throw new RuntimeException("Never execute a release fixture");',
        'src/bootstrap.php' => 'fixture',
        'vazin-package.json' => json_encode(['product' => 'VazinCMS', 'type' => 'vazincms',
            'version' => '12.0.5', 'release_channel' => 'stable'], JSON_THROW_ON_ERROR),
    ];
    $zipFixture = static function (array $files, string $variant = '') use ($base, $root): array {
        ksort($files, SORT_STRING);
        $manifest = '';
        foreach ($files as $key => $contents) {
            $manifest .= hash('sha256', $contents) . '  ' . $key . "\n";
        }
        $files['MANIFEST.sha256'] = $manifest;
        if ($variant === 'changed') $files['public/index.php'] .= ' changed';
        if ($variant === 'extra') $files['extra.txt'] = 'unlisted';
        if ($variant === 'missing') unset($files['src/bootstrap.php']);
        $path = $root . DIRECTORY_SEPARATOR . bin2hex(random_bytes(8)) . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException('ZIP unavailable.');
        foreach ([$base, $base . '/public', $base . '/src'] as $dir) {
            $zip->addEmptyDir($dir);
            $zip->setExternalAttributesName($dir . '/', ZipArchive::OPSYS_UNIX, 0040755 << 16);
        }
        foreach ($files as $file => $contents) {
            $entry = "$base/$file";
            $mode = $variant === 'link' && $file === 'src/bootstrap.php' ? 0120777 : 0100644;
            $zip->addFromString($entry, $contents);
            $zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, $mode << 16);
        }
        if (!$zip->close()) throw new RuntimeException('Cannot close fixture.');
        return [$path, ['version' => '12.0.5', 'sha256' => hash_file('sha256', $path), 'size' => filesize($path)]];
    };
    [$path, $spec] = $zipFixture($valid);
    $reject(fn() => $call('privateDirectory', $root), 'nonempty directory');
    $stage = $folder();
    $check($call('privateDirectory', $stage) === $stage, 'private staging');
    $oldRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $_SERVER['DOCUMENT_ROOT'] = $root;
    $reject(fn() => $call('privateDirectory', $stage), 'public staging');
    $_SERVER['DOCUMENT_ROOT'] = $oldRoot;
    $site = $call('extract', $path, $stage, $spec);
    $check($site === $stage . DIRECTORY_SEPARATOR . $base
        && file_get_contents($site . '/public/index.php') === $valid['public/index.php'], 'valid inert ZIP');
    $reject(fn() => $call('extract', $path, $folder(), ['sha256' => str_repeat('0', 64)] + $spec), 'ZIP digest');
    foreach (['changed', 'missing', 'link', 'extra'] as $variant) {
        [$path, $spec] = $zipFixture($valid, $variant);
        $reject(fn() => $call('extract', $path, $folder(), $spec), $variant);
    }
    foreach (['../outside', 'public/../outside', 'public/alias.', 'public/INDEX.php', 'con.txt',
              'wrong\\path', 'storage/runtime', '.env', 'public/uploads/example.txt'] as $bad) {
        [$path, $spec] = $zipFixture([$bad => 'unexpected'] + $valid);
        $reject(fn() => $call('extract', $path, $folder(), $spec), 'entry ' . $bad);
    }
    foreach ([
        ['VERSION' => "12.0.6\n"], ['vazin-package.json' => str_replace('VazinCMS', 'OtherCMS', $valid['vazin-package.json'])],
    ] as $wrong) {
        [$path, $spec] = $zipFixture($wrong + $valid);
        $reject(fn() => $call('extract', $path, $folder(), $spec), 'package identity');
    }
    echo "OFFICIAL_UPDATE_SOURCE=PASS metadata,checksum,redirects,paths,links,duplicates,manifest,product,version\n";
    if (in_array('--live', $argv, true)) {
        $spec = OfficialUpdateSource::latest();
        $target = OfficialUpdateSource::stage($spec, $folder());
        $check(is_file($target . '/MANIFEST.sha256'), 'official archive');
        echo 'OFFICIAL_UPDATE_LIVE=PASS ' . json_encode($spec, JSON_THROW_ON_ERROR) . "\n";
    }
} finally {
    // Only the fresh physical child created by this invocation can be removed.
    $check(realpath($root) === $root && dirname($root) === $parent && !is_link($root), 'cleanup root');
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($entries as $entry) {
        $check(!$entry->isLink() && str_starts_with((string) $entry->getRealPath(), $root . DIRECTORY_SEPARATOR), 'cleanup boundary');
        if ($entry->isDir()) rmdir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($root);
}
