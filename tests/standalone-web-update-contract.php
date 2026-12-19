<?php
declare(strict_types=1);

namespace VazinCMS\Deploy {
    // Fail once after both directory renames. No test hooks in shipped updater code.
    function unlink(string $path): bool
    {
        if (($GLOBALS['failFinalization'] ?? false) && str_ends_with($path, '/pending.json')) {
            $GLOBALS['failFinalization'] = false;
            throw new \RuntimeException('simulated finalization failure');
        }
        return \unlink($path);
    }
}

namespace {
use VazinCMS\{Database, StandaloneInstallation, StandaloneWebUpdate};

if (PHP_OS_FAMILY !== 'Linux') {
    echo "STANDALONE_WEB_UPDATE=SKIP requires Linux\n";
    exit(0);
}
$checkout = dirname(__DIR__);
$work = sys_get_temp_dir() . '/cms-web-update-' . bin2hex(random_bytes(8));
mkdir($work, 0700);
$work = realpath($work);
$site = $work . '/site';
$release = $work . '/candidate';
$state = $work . '/.vazincms-site';
$check = static function (bool $ok, string $reason): void {
    if (!$ok) {
        throw new RuntimeException('WEB_UPDATE_FAIL: ' . $reason);
    }
};
$refuse = static function (string $why) use ($site, $release, $check): void {
    try {
        StandaloneWebUpdate::apply($release, $site);
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), $why), $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected refusal: ' . $why);
};
try {
    $paths = [];
    foreach (file($checkout . '/MANIFEST.sha256', FILE_IGNORE_NEW_LINES) as $line) {
        $file = substr($line, 66);
        $check(!str_contains($file, '..') && !str_contains($file, '\\') && !str_starts_with($file, '/'), 'path');
        $paths[] = $file;
        foreach ([$site, $release] as $base) {
            if (!is_dir(dirname($base . '/' . $file))) {
                mkdir(dirname($base . '/' . $file), 0700, true);
            }
            $check(copy($checkout . '/' . $file, $base . '/' . $file), 'copy');
        }
    }
    copy($checkout . '/MANIFEST.sha256', $site . '/MANIFEST.sha256');
    chmod($site . '/public', 0755);
    chmod($site . '/public/index.php', 0644);
    chmod($release . '/public/index.php', 0600);
    $rebuild = static function () use ($release, $paths): void {
        $lines = '';
        foreach ($paths as $name) {
            $lines .= hash_file('sha256', $release . '/' . $name) . '  ' . $name . "\n";
        }
        file_put_contents($release . '/MANIFEST.sha256', $lines);
    };
    require $site . '/src/bootstrap.php';
    StandaloneInstallation::install(StandaloneInstallation::origin('https://dashboard.example.test'),
        'Owner test', 'owner@example.test', bin2hex(random_bytes(16)), 'Web update', 'en');
    file_put_contents($site . '/public/uploads/fixture.txt', 'kept');
    $db = new PDO('sqlite:' . $site . '/storage/database.sqlite');
    $db->exec("UPDATE cms_pages SET title='Keep my edit' WHERE slug='home'");
    $hashes = static fn(string $base): array => array_map(static fn(string $path): string =>
        hash_file('sha256', $base . '/' . $path), ['.env', 'storage/database.sqlite', 'public/uploads/fixture.txt']);
    $before = $hashes($site);

    putenv('VAZINCMS_STORAGE_PATH=' . $work);
    $check(StandaloneWebUpdate::enter($site) && !StandaloneWebUpdate::available($site)
        && !file_exists($state), 'managed route should not acquire a lock');
    putenv('VAZINCMS_STORAGE_PATH');
    $check(StandaloneWebUpdate::enter($site) && StandaloneWebUpdate::available($site), 'eligible standalone site');

    $meta = json_decode(file_get_contents($release . '/vazin-package.json'), true, 32, JSON_THROW_ON_ERROR);
    $prepare = static function (array $candidate) use ($release, $rebuild): void {
        file_put_contents($release . '/VERSION', $candidate['version'] . "\n");
        file_put_contents($release . '/vazin-package.json', json_encode($candidate, JSON_THROW_ON_ERROR));
        $rebuild();
    };
    $meta['version'] = '12.0.7';
    $meta['supported_current_manifests']['12.0.6'] = hash_file('sha256', $site . '/MANIFEST.sha256');
    $prepare($meta);
    $refuse('does not support');
    $meta['supported_current_versions'][] = '12.0.6';
    $prepare(array_replace($meta, ['version' => '12.1.0']));
    $refuse('does not support');
    $prepare(array_replace($meta, ['supported_current_manifests' => ['12.0.6' => str_repeat('0', 64)]]));
    $refuse('Unexpected release manifest');
    $schema = $release . '/database/schema-sqlite.sql';
    $original = file_get_contents($schema);
    file_put_contents($schema, "\n-- changed schema\n", FILE_APPEND);
    $prepare($meta);
    $refuse('cannot change database migrations');
    file_put_contents($schema, $original);
    // Candidate PHP must never be executed by the updater.
    file_put_contents($release . '/scripts/standalone-upgrade.php', '<?php throw new Error("untrusted code ran");');
    $prepare($meta);
    file_put_contents($site . '/README.md', 'changed');
    $refuse('differ from the manifest');
    copy($checkout . '/README.md', $site . '/README.md');

    $reader = fopen($state . '/requests.lock', 'r');
    $check(flock($reader, LOCK_SH | LOCK_NB), 'parallel reader');
    $refuse('active requests');
    fclose($reader);
    $db->exec('BEGIN IMMEDIATE');
    $refuse('locked');
    $db->exec('ROLLBACK');
    unset($db);
    $check($hashes($site) === $before && !file_exists($state . '/pending.json'), 'failed check changed site');
    $GLOBALS['failFinalization'] = true;
    $refuse('simulated finalization failure');
    $check(trim(file_get_contents($site . '/VERSION')) === '12.0.6' && $hashes($site) === $before
        && !file_exists($state . '/pending.json'), 'automatic rollback');
    $result = StandaloneWebUpdate::apply($release, $site);
    $backup = $state . '/' . $result['snapshot'];
    $check($result['version'] === '12.0.7' && trim(file_get_contents($site . '/VERSION')) === '12.0.7', 'target');
    $check((fileperms($site . '/public') & 0777) === 0755
        && (fileperms($site . '/public/index.php') & 0777) === 0644
        && (fileperms($site . '/.env') & 0077) === 0, 'public and private access modes');
    $check(trim(file_get_contents($backup . '/VERSION')) === '12.0.6'
        && $hashes($site) === $before && $hashes($backup) === $before, 'runtime snapshot');
    $check(is_file($backup . '.sha256') && !file_exists($state . '/pending.json'), 'journal finalized');
    $check(!StandaloneWebUpdate::enter($site), 'reader entered before the update request finished');
    echo "STANDALONE_WEB_UPDATE=PASS 12.0.6_to_12.0.7,manifest,schema,local,requests,writer,rollback,backup,data\n";
} finally {
    if (is_dir($work) && !is_link($work) && dirname($work) === realpath(sys_get_temp_dir())
        && preg_match('/^cms-web-update-[a-f0-9]{16}$/D', basename($work))) {
        $contents = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($contents as $entry) {
            if ($entry->isLink() || $entry->isFile()) {
                unlink($entry->getPathname());
            } else {
                rmdir($entry->getPathname());
            }
        }
        rmdir($work);
    }
}
}
