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
    $unix = PHP_OS_FAMILY !== 'Windows';
    $mode = static function (string $path): int {
        clearstatcache(true, $path);
        return fileperms($path) & 0777;
    };
    if ($unix) {
        // Hosts can allow a separate static server to traverse the root without listing it.
        $rootMode = isset($argv[1]) ? 0750 : 0711;
        chmod($site, $rootMode);
        chmod($site . '/public', 0755);
        chmod($site . '/public/uploads', 0755);
        chmod($file, 0644);
    }
    $runtimeHash = static fn(): array => array_map(static fn(string $path): string =>
        hash_file('sha256', $site . '/' . $path), ['.env', 'storage/database.sqlite', 'storage/installed.lock']);
    $before = $runtimeHash();
    // Match the CLI error policy for the SQLite probe, including PHP 8.5 driver deprecations.
    set_error_handler(static function (int $severity, string $message): never {
        throw new ErrorException($message, 0, $severity);
    });
    try {
        $preview = $upgrade->run('check', false);
    } finally {
        restore_error_handler();
    }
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
    if ($unix) chmod($site, 0700);
    $restored = $upgrade->run('restore', true, $snapshot);
    $check(!$unix || $mode($site) === 0700, 'restore widened the existing site root');
    $check($runtimeHash() === $before && file_get_contents($file) === 'before', 'full restore');
    $check(file_get_contents($result['recovery_directory'] . '/' . $restored['snapshot'] . '/public/uploads/fixture.txt')
        === 'after', 'restore overwrote new data');

    // A restore can displace the only copy of more recent edits. Simulate a
    // crash after both renames but before the recovery record is cleared.
    $state = $result['recovery_directory'];
    $pending = $state . '/pending.json';
    $retained = $state . '/' . $restored['snapshot'];
    $receipt = $retained . '.sha256';
    $original = file_get_contents($receipt);
    $priorHash = trim($original);
    $liveHash = trim(file_get_contents($saved . '.sha256'));
    $journal = static function (string $id, string $from, string $to) use ($pending): void {
        file_put_contents($pending, json_encode(['id' => $id, 'before' => $from, 'after' => $to], JSON_THROW_ON_ERROR));
    };
    $recover = static fn(): array => $upgrade->run('recover', true);
    $refuseRecovery = static function (string $reason) use ($pending, $denied, $recover, $check): void {
        $record = file_get_contents($pending);
        $denied($recover, $reason);
        $check(is_file($pending) && file_get_contents($pending) === $record, 'recovery cleared or changed journal');
    };
    $journal($restored['snapshot'], $priorHash, $liveHash);
    file_put_contents($file, 'unexpected edit');
    $refuseRecovery('Ambiguous state');
    $check(file_get_contents($file) === 'unexpected edit', 'recovery overwrote an unexpected edit');
    file_put_contents($file, 'before');
    $media = $retained . '/public/uploads/fixture.txt';
    file_put_contents($media, 'changed');
    $refuseRecovery('Snapshot integrity');
    $check(file_get_contents($media) === 'changed', 'recovery changed retained files');
    file_put_contents($media, 'after');
    rename($retained, $tmp . '/aside');
    $refuseRecovery('Ambiguous state');
    rename($tmp . '/aside', $retained);
    rename($receipt, $tmp . '/receipt');
    $refuseRecovery('Snapshot integrity');
    if (PHP_OS_FAMILY === 'Linux') {
        symlink($tmp . '/receipt', $receipt);
        $refuseRecovery('Snapshot integrity');
        unlink($receipt);
    }
    file_put_contents($receipt, $liveHash . "\n");
    $refuseRecovery('Snapshot integrity');
    unlink($receipt);
    rename($tmp . '/receipt', $receipt);
    // A valid directory and checksum for another operation must not suffice.
    $journal($restored['snapshot'], $liveHash, $liveHash);
    $refuseRecovery('Snapshot integrity');
    $check($runtimeHash() === $before && file_get_contents($file) === 'before', 'failed recovery changed live data');
    $journal($restored['snapshot'], $priorHash, $liveHash);
    $recovery = $recover();
    $check($recovery['state'] === 'switched' && $recovery['snapshot'] === $restored['snapshot']
        && !file_exists($pending) && file_get_contents($receipt) === $original
        && hash_file('sha256', $retained . '/storage/database.sqlite') === $after[1]
        && file_get_contents($media) === 'after', 'switched recovery lost displaced edits');

    // An identical restore still creates a snapshot. Equal hashes alone
    // cannot distinguish the state before the first rename from the last.
    $same = $upgrade->run('restore', true, $snapshot);
    $journal($same['snapshot'], $liveHash, $liveHash);
    $samePath = $state . '/' . $same['snapshot'];
    rename($samePath, $tmp . '/aside');
    $refuseRecovery('Ambiguous state');
    rename($tmp . '/aside', $samePath);
    $recovery = $recover();
    $check($recovery['state'] === 'switched' && $recovery['snapshot'] === $same['snapshot'], 'identical switch');

    // Before the first rename there is no displaced snapshot yet.
    $interrupted = bin2hex(random_bytes(12));
    $path = $state . '/' . $interrupted;
    mkdir($path . '.next', 0700);
    file_put_contents($path . '.sha256', $liveHash . "\n");
    foreach ([$priorHash, $liveHash] as $targetHash) {
        $journal($interrupted, $liveHash, $targetHash);
        $recovery = $recover();
        $check($recovery['state'] === 'previous' && $recovery['snapshot'] === null && !file_exists($pending),
            'recovery before first rename');
    }

    // Between renames, validate the entire record and displaced data before moving anything.
    rename($site, $path);
    $journal($interrupted, $liveHash, 'incomplete');
    $refuseRecovery('Invalid recovery record');
    $journal($interrupted, $liveHash, $priorHash);
    file_put_contents($path . '.sha256', $priorHash . "\n");
    $refuseRecovery('Snapshot integrity');
    $check(!file_exists($site) && is_dir($path), 'invalid recovery moved the previous site');
    file_put_contents($path . '.sha256', $liveHash . "\n");
    $recovery = $recover();
    $check($recovery['state'] === 'previous' && $recovery['snapshot'] === null && $runtimeHash() === $before
        && !file_exists($pending) && is_dir($saved) && is_dir($retained), 'interrupted switch');
    rename($site, $tmp . '/retained');
    $upgrade->run('restore', true, $snapshot);
    $check($runtimeHash() === $before && file_get_contents($file) === 'before', 'missing site recovery');
    if ($unix) {
        $check($mode($site) === $rootMode && $mode($site . '/public') === 0755
            && $mode($site . '/public/uploads') === 0755 && $mode($file) === 0644,
            'missing-site restore lost static file access');
        $check($mode($state) === 0700 && ($mode($site . '/.env') & 0077) === 0
            && ($mode($site . '/storage') & 0077) === 0, 'restore exposed private files');

        // Old independent backups retained only 0700. Never infer wider access from public/.
        chmod($saved, 0700);
        rename($site, $tmp . '/retained-public');
        $upgrade->run('restore', true, $snapshot);
        $check($mode($site) === 0700 && $runtimeHash() === $before && file_get_contents($file) === 'before',
            'private or legacy snapshot gained access');
    }
    file_put_contents($source . '/README.md', 'modified');
    $denied(fn() => $upgrade->run('check', false), 'differ from the manifest');
    echo 'STANDALONE_UPGRADE=PASS preview,offline,backup,integrity,restore,interruption,retained_snapshot,identical_restore,missing_site'
        . ($unix ? ',root_mode,private_recovery' : '')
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
