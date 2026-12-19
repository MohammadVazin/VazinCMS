<?php
declare(strict_types=1);

use VazinCMS\Deploy\StandaloneUpgrade;
use VazinCMS\StandaloneInstallation;

// The optional first argument is an unmodified public 12.0.4, 12.0.5 or 12.0.6 ZIP. CI without
// this artifact still exercises backup and restore on the current release.
$root = dirname(__DIR__);
require $root . '/deploy/StandaloneUpgrade.php';
$tmp = sys_get_temp_dir() . '/cms-update-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
$tmp = realpath($tmp);
$source = $tmp . '/release';
$site = $tmp . '/site';
$check = static function (bool $ok, string $reason): void {
    if (!$ok) {
        throw new RuntimeException('STANDALONE_UPGRADE_FAIL: ' . $reason);
    }
};
$denied = static function (callable $call, string $reason) use ($check): void {
    try {
        $call();
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), $reason), $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected refusal: ' . $reason);
};
$copyRelease = static function (string $to) use ($root, $check): void {
    mkdir($to, 0700);
    $lines = file($root . '/MANIFEST.sha256', FILE_IGNORE_NEW_LINES);
    $check(copy($root . '/MANIFEST.sha256', $to . '/MANIFEST.sha256'), 'manifest');
    foreach ($lines as $line) {
        $file = substr($line, 66);
        $check(!str_contains($file, '..') && !str_contains($file, '\\') && !str_starts_with($file, '/'), 'path');
        if (!is_dir(dirname($to . '/' . $file))) {
            mkdir(dirname($to . '/' . $file), 0700, true);
        }
        $check(copy($root . '/' . $file, $to . '/' . $file), 'release file');
    }
};
try {
    $copyRelease($source);
    if (isset($argv[1])) {
        $previous = match (hash_file('sha256', $argv[1])) {
            'be450ad85f214ee953b34a7ac1e7db1160e39231f075d47d2641b69b26d70880' => '12.0.4',
            '965bc539ec3f7c575492f9ea8573cce45e40449ad8c686fe26b378b34d8e8e93' => '12.0.5',
            '28490ea393671497274ad78ae5a6050c33c1157f26c4009c555c904444603bf5' => '12.0.6',
            default => throw new RuntimeException('Unexpected previous ZIP'),
        };
        $archive = new ZipArchive();
        $check($archive->open($argv[1]) === true && $archive->extractTo($tmp), 'old release');
        $archive->close();
        rename($tmp . '/VazinCMS-' . $previous, $site);
    } else {
        $copyRelease($site);
    }
    require $site . '/src/bootstrap.php';
    StandaloneInstallation::install(StandaloneInstallation::origin('https://upgrade.example.test'),
        'Owner test', 'owner@example.test', bin2hex(random_bytes(16)), 'Upgrade', 'en');
    $upgrade = new StandaloneUpgrade($source, $site);
    $denied(fn() => $upgrade->run('upgrade', false), 'offline');
    $check(!file_exists($tmp . '/.vazincms-site'), 'unapproved write');
    $file = $site . '/public/uploads/fixture.txt';
    file_put_contents($file, 'before');
    $runtimeHash = static fn(): array => array_map(static fn(string $path): string =>
        hash_file('sha256', $site . '/' . $path), ['.env', 'storage/database.sqlite', 'storage/installed.lock']);
    $before = $runtimeHash();
    $preview = $upgrade->run('check', false);
    $check($preview['upgrade_available'] === isset($argv[1]), 'preview');
    $result = $upgrade->run(isset($argv[1]) ? 'upgrade' : 'backup', true);
    $snapshot = $result['snapshot'];
    $check(trim(file_get_contents($site . '/VERSION')) === '12.0.7' && $runtimeHash() === $before
        && file_get_contents($file) === 'before', 'runtime preservation');
    $db = new PDO('sqlite:' . $site . '/storage/database.sqlite');
    $check($db->exec("UPDATE cms_pages SET title='Edited after upgrade' WHERE slug='home'") === 1, 'edit');
    unset($db);
    file_put_contents($file, 'after');
    $after = $runtimeHash();
    if (isset($argv[1])) {
        $upgrade->run('rollback', true, $snapshot);
        $check(trim(file_get_contents($site . '/VERSION')) === $previous && $runtimeHash() === $after
            && file_get_contents($file) === 'after', 'code rollback lost new content');
    }
    $saved = $result['recovery_directory'] . '/' . $snapshot;
    file_put_contents($saved . '/public/uploads/fixture.txt', 'modified');
    $denied(fn() => $upgrade->run('restore', true, $snapshot), 'Snapshot integrity');
    $check($runtimeHash() === $after && file_get_contents($file) === 'after', 'invalid restore touched data');
    file_put_contents($saved . '/public/uploads/fixture.txt', 'before');
    $restored = $upgrade->run('restore', true, $snapshot);
    $check($runtimeHash() === $before && file_get_contents($file) === 'before', 'full restore');
    $check(file_get_contents($result['recovery_directory'] . '/' . $restored['snapshot'] . '/public/uploads/fixture.txt')
        === 'after', 'restore overwrote new data');

    // Simulate process interruption between the two renames. No test hooks
    // in the actual updater and no existing snapshot may be consumed.
    $interrupted = bin2hex(random_bytes(12));
    $state = $result['recovery_directory'];
    file_put_contents($state . '/pending.json', json_encode([
        'id' => $interrupted, 'before' => trim(file_get_contents($saved . '.sha256')), 'after' => 'unused',
    ], JSON_THROW_ON_ERROR));
    rename($site, $state . '/' . $interrupted);
    $recovery = $upgrade->run('recover', true);
    $check($recovery['state'] === 'previous' && $runtimeHash() === $before, 'interrupted switch');
    rename($site, $tmp . '/retained');
    $upgrade->run('restore', true, $snapshot);
    $check($runtimeHash() === $before && file_get_contents($file) === 'before', 'missing site recovery');
    file_put_contents($source . '/README.md', 'modified');
    $denied(fn() => $upgrade->run('check', false), 'differ from the manifest');
    echo 'STANDALONE_UPGRADE=PASS preview,offline,backup,integrity,restore,interruption,missing_site'
        . (isset($previous) ? ',' . $previous . '_to_12.0.7,rollback_preserves_edits' : '') . PHP_EOL;
} finally {
    // Remove only this test's private fixture. Never follow links.
    if (is_dir($tmp) && !is_link($tmp) && dirname($tmp) === realpath(sys_get_temp_dir())
        && preg_match('/^cms-update-[a-f0-9]{16}$/D', basename($tmp))) {
        $contents = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($contents as $entry) {
            if ($entry->isLink() || $entry->isFile()) {
                unlink($entry->getPathname());
            } else {
                rmdir($entry->getPathname());
            }
        }
        rmdir($tmp);
    }
}
