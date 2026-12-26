<?php
declare(strict_types=1);

use VazinCMS\ProjectPortal;
use VazinCMS\ProjectPortalSync;

require dirname(__DIR__) . '/scripts/ProjectPortalSync.php';

if (PHP_SAPI !== 'cli' || PHP_OS_FAMILY !== 'Linux') {
    throw new RuntimeException('Run the portal sync contract on Linux CLI.');
}

$check = static function (bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException("Portal sync contract failed at $test.");
};
$state = sys_get_temp_dir() . '/portal-contract-' . bin2hex(random_bytes(8));
if (!mkdir($state, 0700)) throw new RuntimeException('Cannot create test directory.');
$current = "$state/current";
$zip = "$current/download/VazinCMS.zip";
$bytes = static fn(string $version): string => "fixture ZIP v$version";
$spec = static fn(string $version): array => [
    'version' => $version, 'sha256' => hash('sha256', $bytes($version)), 'size' => strlen($bytes($version)),
];
$downloads = 0;
$download = static function (array $release, string $work) use (&$downloads, $bytes): string {
    $downloads++;
    file_put_contents("$work/update.zip", $bytes($release['version']));
    mkdir("$work/extracted");
    file_put_contents("$work/extracted/index.php", 'never serve this');
    return "$work/update.zip";
};
$sync = static fn(string $version): string =>
    ProjectPortalSync::run($state, fn() => $spec($version), $download);
$verify = static function (string $version) use ($current, $zip, $bytes, $spec, $check): void {
    clearstatcache(true);
    $check(file_get_contents($zip) === $bytes($version), 'served ZIP');
    $check(file_get_contents("$zip.sha256") === $spec($version)['sha256'] . "  VazinCMS.zip\n", 'checksum');
    $check(!is_dir("$current/extracted") && !file_exists("$current/update.zip"), 'no staging files');
    foreach (['navigation.js', 'hero.webp', 'services.webp', 'vazin.svg', 'portal.css', 'vazin-ui.css'] as $asset) {
        $check(hash_file('sha256', "$current/project-assets/$asset") ===
            hash_file('sha256', dirname(__DIR__) . "/public/assets/portal-v1/$asset"), "asset $asset");
    }
    foreach (['docs', 'themes', 'extensions', 'developers', 'changelog'] as $section) {
        foreach (['' => 'en', 'about/fa/' => 'fa'] as $prefix => $language) {
            $body = file_get_contents("$current/$prefix$section.html");
            $other = $language === 'en' ? '/about/fa/' : '/';
            $check(str_contains($body, "VazinCMS $version</bdi>") && str_contains($body, "lang=\"$language\"")
                && str_contains($body, "href=\"$other$section\"") && !str_contains($body, 'class="local-source"')
                && !str_contains($body, '?lang='), "public guide $prefix$section");
        }
    }
    foreach (['index.html' => 'INSTALL.md', 'about/fa/index.html' => 'INSTALL-FA.md'] as $path => $guide) {
        $html = file_get_contents("$current/$path");
        if ($guide === 'INSTALL-FA.md') {
            $check(substr_count($html, '<bdi dir="ltr">ZIP</bdi>') === 2
                && str_contains($html, '<bdi dir="ltr">SHA-256</bdi>'), 'isolated download labels');
        }
        $check(str_contains($html, ">$version</bdi>") && str_contains($html, "/releases/tag/v$version\"")
            && str_contains($html, "/blob/v$version/docs/$guide\"")
            && str_contains($html, "/blob/v$version/SECURITY.md\"")
            && substr_count($html, 'href="/download/VazinCMS.zip"') === 2
            && str_contains($html, 'href="/download/VazinCMS.zip.sha256"'), "links in $path");
    }
};
$reject = static function (callable $call, string $test) use ($state, $current, $check): void {
    $before = readlink($current);
    $files = scandir($state);
    try {
        $call();
    } catch (RuntimeException) {
        $check(readlink($current) === $before && scandir($state) === $files, "unchanged after $test");
        return;
    }
    throw new RuntimeException("Unexpected acceptance of $test.");
};

try {
    ProjectPortal::write("$state/manual", ProjectPortal::files('19.9.9'));
    $check(str_contains(file_get_contents("$state/manual/index.html"),
        '/releases/download/v19.9.9/VazinCMS-19.9.9.zip"'), 'manual renderer');
    $check($sync('19.9.9') === 'Published v19.9.9', 'initial publication');
    $first = readlink($current);
    $verify('19.9.9');
    $check($sync('19.9.9') === 'Unchanged v19.9.9' && $downloads === 1 && readlink($current) === $first,
        'no repeated archive download or pointer change');

    $lock = fopen("$state/.sync.lock", 'c');
    $check(flock($lock, LOCK_EX | LOCK_NB), 'test lock');
    $reject(fn() => $sync('19.10.0'), 'overlapping invocation');
    fclose($lock);
    $reject(fn() => $sync('19.9.8'), 'downgrade');
    $reject(fn() => $sync('19.10.0-rc1'), 'prerelease');
    $reject(fn() => ProjectPortalSync::run($state, fn() => throw new RuntimeException('offline'), $download),
        'unavailable or incomplete release');
    $reject(fn() => ProjectPortalSync::run($state, fn() =>
        ['sha256' => str_repeat('0', 64)] + $spec('19.9.9'), $download), 'replaced release');
    $check($downloads === 1, 'rejection before download');
    $reject(fn() => ProjectPortalSync::run($state, fn() =>
        ['sha256' => str_repeat('0', 64)] + $spec('19.10.0'), $download), 'bad ZIP digest');
    $reject(fn() => ProjectPortalSync::run($state, fn() => $spec('19.10.0'),
        static function (array $release, string $work): never {
            file_put_contents("$work/update.zip", 'incomplete');
            throw new RuntimeException('interrupted download');
        }), 'interrupted staging');
    $race = static function () use ($spec): array {
        static $calls = 0;
        return $spec(++$calls === 1 ? '19.10.0' : '19.10.1');
    };
    $reject(fn() => ProjectPortalSync::run($state, $race, $download), 'release changed during staging');
    $verify('19.9.9');

    $sync('19.10.0');
    $second = readlink($current);
    $verify('19.10.0');
    $check(is_dir("$state/$first") && $second !== $first, 'rollback copy');
    $sync('19.10.1');
    $verify('19.10.1');
    $check(is_dir("$state/$second") && !is_dir("$state/$first") && is_dir("$state/manual"), 'bounded retention');
    mkdir("$state/.work-0123456789abcdef");
    file_put_contents("$state/.work-0123456789abcdef/update.zip", 'partial');
    symlink('manual', "$state/.next-0123456789abcdef");
    symlink('manual', "$state/.work-fedcba9876543210");
    $check($sync('19.10.1') === 'Unchanged v19.10.1' && !file_exists("$state/.work-0123456789abcdef")
        && !is_link("$state/.next-0123456789abcdef") && is_link("$state/.work-fedcba9876543210")
        && is_file("$state/manual/index.html"), 'safe recovery after unexpected termination');
    $count = $downloads;
    file_put_contents("$current/about/fa/index.html", 'partial');
    unlink("$current/assets/Vazirmatn.woff2");
    unlink("$current/project-assets/services.webp");
    file_put_contents("$current/about/fa/themes.html", "partial");
    $check($sync('19.10.1') === 'Repaired v19.10.1' && $downloads === $count
        && is_file("$current/assets/Vazirmatn.woff2"), 'repair portal without fetching the ZIP again');
    $verify('19.10.1');
    file_put_contents($zip, 'corrupt');
    $check($sync('19.10.1') === 'Repaired v19.10.1' && is_dir("$state/$second"), 'repair damaged local ZIP');
    $verify('19.10.1');
    echo "VZ_PORTAL_SYNC=PASS en,fa,download,checksum,idempotence,failure,lock,rollback,repair\n";
} finally {
    $iterator = new RecursiveDirectoryIterator($state, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($iterator, RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        if ($entry->isLink() || $entry->isFile()) unlink($entry->getPathname());
        else rmdir($entry->getPathname());
    }
    rmdir($state);
}
