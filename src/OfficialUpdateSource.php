<?php
declare(strict_types=1);
namespace VazinCMS;

use RuntimeException;
use ZipArchive;

/** Downloads data only. This class never loads PHP from a staged release. */
final class OfficialUpdateSource
{
    private const API = 'https://api.github.com/repos/MohammadVazin/VazinCMS/releases/latest';
    private const REPO = 'https://github.com/MohammadVazin/VazinCMS/releases/';
    private const MAX_ARCHIVE = 24_000_000;
    private const MAX_EXPANDED = 80_000_000;
    private const MAX_FILE = 8_000_000;
    private const MAX_ENTRIES = 6000;

    /** @return array{version:string,sha256:string,size:int} */
    public static function latest(): array
    {
        $deadline = microtime(true) + 15;
        $data = self::download(self::API, 524288, $deadline);
        [$release, $checksum] = self::metadata(json_decode($data, true, 32, JSON_THROW_ON_ERROR));
        $text = self::download($checksum['browser_download_url'], $checksum['size'], $deadline);
        self::checkChecksum($release, $checksum, $text);
        return $release;
    }

    /** The caller owns cleanup of the private, disposable staging directory. */
    public static function stage(array $release, string $emptyPrivateDirectory): string
    {
        return self::fetch($release, $emptyPrivateDirectory, false);
    }

    /** Return the original ZIP only after validating the full package. Caller removes the private tree. */
    public static function verifiedArchive(array $release, string $emptyPrivateDirectory): string
    {
        return self::fetch($release, $emptyPrivateDirectory, true);
    }

    private static function fetch(array $release, string $emptyPrivateDirectory, bool $keepArchive): string
    {
        self::need(class_exists(ZipArchive::class), 'The PHP zip extension is required.');
        $directory = self::privateDirectory($emptyPrivateDirectory);
        // Never trust a cached or browser-supplied digest, version, path or URL.
        $current = self::latest();
        foreach ($current as $key => $value) {
            self::need(($release[$key] ?? null) === $value, 'The official release changed. Check for updates again.');
        }
        $version = $current['version'];
        $archive = $directory . DIRECTORY_SEPARATOR . 'update.zip';
        $stream = @fopen($archive, 'xb');
        self::need(is_resource($stream), 'Cannot create private download.');
        try {
            try {
                self::download(self::REPO . "download/v$version/VazinCMS-$version.zip",
                    $current['size'], microtime(true) + 35, $stream);
            } finally {
                fclose($stream);
            }
            $root = self::extract($archive, $directory, $current);
            return $keepArchive ? $archive : $root;
        } finally {
            if (!$keepArchive || !isset($root)) @unlink($archive);
        }
    }

    private static function need(bool $ok, string $message = 'Invalid official release.'): void
    {
        if (!$ok) throw new RuntimeException($message);
    }

    private static function metadata(mixed $data): array
    {
        self::need(is_array($data) && ($data['draft'] ?? null) === false
            && ($data['prerelease'] ?? null) === false && is_array($data['assets'] ?? null)
            && is_string($data['tag_name'] ?? null)
            && preg_match('/^v([1-9][0-9]{0,4}(?:\.(?:0|[1-9][0-9]{0,4})){2})$/D', $data['tag_name'], $match)
            && ($data['html_url'] ?? null) === self::REPO . 'tag/' . $data['tag_name']);
        $version = $match[1];
        $zip = "VazinCMS-$version.zip";
        $limits = [$zip => self::MAX_ARCHIVE, $zip . '.sha256' => 256];
        $assets = [];
        foreach ($data['assets'] as $asset) {
            $name = $asset['name'] ?? null;
            if (!is_string($name) || !isset($limits[$name])) continue;
            self::need(!isset($assets[$name]) && ($asset['state'] ?? null) === 'uploaded'
                && ($asset['browser_download_url'] ?? null) === self::REPO . "download/v$version/$name"
                && is_int($asset['size'] ?? null) && $asset['size'] >= 1 && $asset['size'] <= $limits[$name]
                && is_string($asset['digest'] ?? null) && preg_match('/^sha256:[a-f0-9]{64}$/D', $asset['digest']));
            $assets[$name] = $asset;
        }
        self::need(count($assets) === 2, 'The official ZIP and its checksum are required.');
        return [[
            'version' => $version, 'sha256' => substr($assets[$zip]['digest'], 7), 'size' => $assets[$zip]['size'],
        ], $assets[$zip . '.sha256']];
    }

    private static function checkChecksum(array $release, array $asset, string $text): void
    {
        $expected = $release['sha256'] . '  VazinCMS-' . $release['version'] . '.zip';
        self::need(strlen($text) === $asset['size']
            && hash_equals($asset['digest'], 'sha256:' . hash('sha256', $text))
            && in_array($text, [$expected, $expected . "\n", $expected . "\r\n"], true),
            'The official checksum is inconsistent.');
    }

    private static function assetRedirect(string $url): bool
    {
        // Repository ID from the GitHub release asset path. No other redirect is allowed.
        return strlen($url) <= 8192
            && preg_match('~^https://(?:release-assets|objects)\.githubusercontent\.com/'
                . 'github-production-release-asset/1377412684/[0-9a-f-]{36}\?[^\x00-\x20#\\\\]+$~D', $url) === 1;
    }

    /** Each request starts with a new TLS handle without cookies or authorization. */
    private static function download(string $url, int $limit, float $deadline, $stream = null): string
    {
        self::need(function_exists('curl_init'), 'The PHP curl extension is required.');
        $canRedirect = $url !== self::API;
        for ($hop = 0; $hop < 2; $hop++) {
            $timeout = (int) (($deadline - microtime(true)) * 1000);
            self::need($timeout > 0, 'Release download timed out.');
            $handle = curl_init($url);
            self::need($handle !== false, 'Cannot initialize update request.');
            $buffer = '';
            $received = 0;
            $headers = 0;
            $options = [
                CURLOPT_USERAGENT => 'VazinCMS-Updater',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT_MS => min($timeout, 5000),
                CURLOPT_TIMEOUT_MS => $timeout,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
                    $headers += strlen($line);
                    return $headers <= 65536 ? strlen($line) : 0;
                },
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$buffer, &$received, $limit, $stream): int {
                    $bytes = strlen($chunk);
                    $received += $bytes;
                    if (curl_getinfo($handle, CURLINFO_RESPONSE_CODE) !== 200) {
                        return $received <= 8192 ? $bytes : 0;
                    }
                    if ($received > $limit) return 0;
                    if ($stream !== null) return (int) fwrite($stream, $chunk);
                    $buffer .= $chunk;
                    return $bytes;
                },
            ];
            if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
                $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
            }
            self::need(curl_setopt_array($handle, $options) && curl_exec($handle) === true,
                'Cannot fetch the official release within the download limits.');
            $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            if ($status === 200) return $buffer;
            $next = (string) curl_getinfo($handle, CURLINFO_REDIRECT_URL);
            self::need($canRedirect && $hop === 0 && in_array($status, [301, 302, 303, 307, 308], true)
                && self::assetRedirect($next), 'The official release is unavailable.');
            $url = $next;
        }
        throw new RuntimeException('Unexpected redirect.');
    }

    private static function privateDirectory(string $path): string
    {
        $dir = realpath($path);
        self::need($dir !== false && is_dir($dir) && !is_link(rtrim($path, '/\\'))
            && (PHP_OS_FAMILY === 'Windows' || (fileperms($dir) & 0077) === 0)
            && scandir($dir) === ['.', '..'], 'Expected an empty private directory.');
        foreach ([dirname(__DIR__) . '/public', $_SERVER['DOCUMENT_ROOT'] ?? ''] as $public) {
            if ($public === '' || ($root = realpath($public)) === false) continue;
            self::need(!str_starts_with(strtolower($dir . DIRECTORY_SEPARATOR), strtolower($root . DIRECTORY_SEPARATOR)),
                'Staging must be outside the web root.');
        }
        return $dir;
    }

    private static function extract(string $archive, string $directory, array $release): string
    {
        self::need(filesize($archive) === $release['size'] && $release['size'] <= self::MAX_ARCHIVE
            && hash_equals($release['sha256'], (string) hash_file('sha256', $archive)), 'Release ZIP checksum mismatch.');
        $zip = new ZipArchive();
        self::need($zip->open($archive, ZipArchive::CHECKCONS | ZipArchive::RDONLY) === true, 'Invalid release ZIP.');
        try {
            $version = $release['version'];
            $base = 'VazinCMS-' . $version;
            $root = $directory . DIRECTORY_SEPARATOR . $base;
            [$folders, $files] = self::inventory($zip, $base);
            foreach ($folders as $name) {
                $path = $directory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name);
                self::need(@mkdir($path, 0700), 'Cannot create release directory.');
            }
            $manifest = '';
            foreach ($files as $name => [$index, $size]) {
                $bytes = $zip->getFromIndex($index, $size + 1);
                self::need(is_string($bytes) && strlen($bytes) === $size, 'Incomplete compressed entry.');
                $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name);
                $out = @fopen($path, 'xb');
                self::need(is_resource($out), 'Cannot create staged file.');
                try {
                    self::need(fwrite($out, $bytes) === $size && fflush($out), 'Cannot write staged file.');
                } finally {
                    fclose($out);
                }
                if ($name !== 'MANIFEST.sha256') {
                    $manifest .= hash('sha256', $bytes) . '  ' . $name . "\n";
                }
            }
            self::need(hash_equals($manifest, (string) file_get_contents($root . '/MANIFEST.sha256'))
                && trim((string) file_get_contents($root . '/VERSION')) === $version, 'Release manifest or version mismatch.');
            $meta = json_decode((string) file_get_contents($root . '/vazin-package.json'), true, 32, JSON_THROW_ON_ERROR);
            self::need(($meta['product'] ?? '') === 'VazinCMS' && ($meta['type'] ?? '') === 'vazincms'
                && ($meta['version'] ?? '') === $version && ($meta['release_channel'] ?? '') === 'stable',
                'Unexpected release package metadata.');
            return $root;
        } finally {
            $zip->close();
        }
    }

    /** Check the full directory tree before writing any entry. */
    private static function inventory(ZipArchive $zip, string $base): array
    {
        self::need($zip->numFiles > 0 && $zip->numFiles <= self::MAX_ENTRIES);
        $seen = $files = $folders = $parents = [];
        $expanded = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            self::need(is_array($entry) && $zip->getExternalAttributesIndex($i, $system, $attrs));
            $raw = $entry['name'];
            $dir = str_ends_with($raw, '/');
            $name = $dir ? substr($raw, 0, -1) : $raw;
            $key = strtolower($name);
            self::need(str_starts_with($raw, $base . '/') && strlen($raw) <= 240
                && !isset($seen[$key]) && ($entry['encryption_method'] ?? -1) === ZipArchive::EM_NONE
                && in_array($entry['comp_method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)
                && $entry['size'] >= 0 && $entry['size'] <= self::MAX_FILE);
            $seen[$key] = true;
            $expanded += $entry['size'];
            self::need($expanded <= self::MAX_EXPANDED);
            foreach (explode('/', $name) as $component) {
                self::need(preg_match('/^[a-zA-Z0-9._-]+$/D', $component) && !str_ends_with($component, '.')
                    && !preg_match('/^(?:con|prn|aux|nul|com[0-9]|lpt[0-9])(?:\.|$)/i', $component));
            }
            self::need(($system === ZipArchive::OPSYS_UNIX && (($attrs >> 16) & 0170000) === ($dir ? 0040000 : 0100000))
                || ($system === ZipArchive::OPSYS_DOS && $attrs === ($dir ? 0x10 : 0)));
            $relative = strtolower(substr($name, strlen($base) + 1));
            self::need(!preg_match('~^(?:\.git|storage|public/uploads|vazincms-setup\.ini)(?:/|$)~', $relative)
                && (!str_starts_with($relative, '.env') || $relative === '.env.example'));
            if ($dir) {
                self::need($entry['size'] === 0);
                $folders[] = $name;
            } else {
                $files[substr($name, strlen($base) + 1)] = [$i, $entry['size']];
                for ($parent = dirname($name); $parent !== '.'; $parent = dirname($parent)) {
                    $parents[$parent] = true;
                }
            }
        }
        sort($folders, SORT_STRING);
        ksort($parents, SORT_STRING);
        ksort($files, SORT_STRING);
        self::need($folders === array_keys($parents) && isset($files['VERSION'], $files['MANIFEST.sha256'],
            $files['vazin-package.json'], $files['public/index.php'], $files['src/bootstrap.php']),
            'Release directory structure is incomplete.');
        return [$folders, $files];
    }
}
