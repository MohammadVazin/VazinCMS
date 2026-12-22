<?php
declare(strict_types=1);

namespace VazinCMS\Deploy;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Standalone SQLite release switch. Candidate code never runs in this process.
 * There is deliberately no in-place file update or schema change.
 */
final class StandaloneUpgrade
{
    public const VERSION = '12.0.7';
    public const SOURCES = [
        '12.0.4' => 'e7653a45f9133cedca865f6f3a4962527164c92e8bcbe8ebd70cbc5649c87f72',
        '12.0.5' => 'ff0c4d17fed6509579040a9c1b1fa8ed5f90a205ce21c44bc2e0fea4fb5433cc',
        '12.0.6' => '91101bbcc8a5e6c10b126735c957f2b041fb792751ab88d287b894798716333f',
    ];
    private string $target = self::VERSION;
    private array $sources = self::SOURCES;
    private bool $dashboard = false;

    private string $site;
    private string $state;
    private string $release;
    private string $manifest;

    public function __construct(string $release, string $site)
    {
        $site = rtrim($site, '/\\');
        $parent = realpath(dirname($site));
        self::need($parent !== false && preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~', $site) === 1
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}$/D', basename($site)) === 1
            && !str_ends_with($site, '.'), 'Use the absolute path of a standalone site directory.');
        $this->site = $parent . DIRECTORY_SEPARATOR . basename($site);
        $this->state = $parent . DIRECTORY_SEPARATOR . '.vazincms-' . basename($site);
        $this->release = (string) realpath($release);
        self::need($this->release !== '' && !is_link($release) && !is_link($site) && !is_link($this->state), 'Invalid release or site path.');
        foreach ([$this->site, $this->state] as $path) {
            self::need(!file_exists($path) || realpath($path) === $path, 'Use a physical directory.');
            $a = strtolower($path . DIRECTORY_SEPARATOR);
            $b = strtolower($this->release . DIRECTORY_SEPARATOR);
            self::need(!str_starts_with($a, $b) && !str_starts_with($b, $a), 'Extract the new ZIP separately.');
        }
    }

    private static function need(bool $ok, string $message): void
    {
        if (!$ok) {
            throw new RuntimeException($message);
        }
    }

    private static function runtime(string $path): bool
    {
        return $path === '.env' || $path === 'storage' || str_starts_with($path, 'storage/')
            || $path === 'public/uploads' || str_starts_with($path, 'public/uploads/');
    }

    /** @return array<string,string> Paths and content digests. Empty directories are significant. */
    private static function inventory(string $root): array
    {
        clearstatcache(true);
        self::need(is_dir($root) && !is_link($root), 'Directory is missing or linked.');
        $root = (string) realpath($root);
        self::need($root !== '', 'Cannot resolve directory.');
        $items = [];
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($entries as $entry) {
            $path = $entry->getPathname();
            $name = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
            self::need(!$entry->isLink() && $entry->getRealPath() === $path
                && !preg_match('/[\\\\:\x00-\x1f]/', $name), 'Linked or ambiguous path in site tree.');
            if ($entry->isDir()) {
                $items[$name] = 'dir';
                continue;
            }
            self::need($entry->isFile() && stat($path)['nlink'] === 1, 'Expected a regular, unlinked file.');
            $items[$name] = hash_file('sha256', $path);
            self::need(is_string($items[$name]), 'Cannot hash a site file.');
        }
        ksort($items, SORT_STRING);
        return $items;
    }

    private static function digest(array $files): string
    {
        return hash('sha256', serialize($files));
    }

    /** Compare every shipped file, including filenames, to the verified release manifest. */
    private function verify(string $root, array $files, bool $installed, bool $checkDatabase = true): string
    {
        self::need(isset($files['VERSION'], $files['MANIFEST.sha256'], $files['vazin-package.json']),
            'Release metadata missing.');
        $version = trim((string) file_get_contents($root . '/VERSION'));
        $expected = $version === $this->target ? $this->manifest : ($this->sources[$version] ?? null);
        self::need(is_string($expected), 'Unsupported standalone version.');
        self::need(hash_equals($expected, $files['MANIFEST.sha256']), 'Unexpected release manifest.');
        $lines = '';
        foreach ($files as $name => $hash) {
            if (self::runtime((string) $name)) {
                self::need($installed, 'Run the command from a clean extracted release directory.');
            } elseif ($hash !== 'dir' && $name !== 'MANIFEST.sha256') {
                $lines .= $hash . '  ' . $name . "\n";
            }
        }
        self::need(hash_equals($expected, hash('sha256', $lines)), 'Release contents differ from the manifest.');
        $meta = json_decode((string) file_get_contents($root . '/vazin-package.json'), true, 32, JSON_THROW_ON_ERROR);
        self::need($meta['product'] === 'VazinCMS' && $meta['version'] === $version, 'Package version mismatch.');
        if (!$installed) {
            self::need($version === $this->target, 'Use the matching updater.');
            return $version;
        }
        self::need(isset($files['.env'], $files['storage/installed.lock'], $files['storage/database.sqlite'])
            && ($files['public/uploads'] ?? null) === 'dir', 'Standalone site data missing.');
        $env = (string) file_get_contents($root . '/.env');
        self::need(preg_match_all('/^\s*DB_CONNECTION\s*=/m', $env) === 1
            && preg_match('/^DB_CONNECTION=sqlite\r?$/m', $env) === 1
            && preg_match('/^APP_KEY=[a-f0-9]{64}\r?$/m', $env) === 1
            && !preg_match('/^\s*(?:DB_(?:DATABASE|HOST)|VAZINCMS_\w+_PATH)\s*=/m', $env),
            'Only the default local SQLite runtime is supported.');
        foreach (['-journal', '-wal', '-shm'] as $suffix) {
            self::need(!isset($files['storage/database.sqlite' . $suffix]), 'SQLite sidecars present. Stop all writers first.');
        }
        if ($checkDatabase) {
            // The CLI treats deprecations as errors. Keep the driver's numeric option key intact.
            $readOnly = PHP_VERSION_ID >= 80400
                ? [\Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY]
                : [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY];
            $db = new PDO('sqlite:' . $root . '/storage/database.sqlite', null, null, $readOnly + [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            self::need($db->query('PRAGMA integrity_check')->fetchColumn() === 'ok'
                && $db->query('PRAGMA foreign_key_check')->fetch() === false
                && (int) $db->query('SELECT COUNT(*) FROM cms_sites')->fetchColumn() === 1
                && (bool) $db->query("SELECT 1 FROM users u JOIN cms_site_memberships m ON m.user_id=u.id
                    JOIN cms_sites s ON s.id=m.site_id WHERE u.status='active' AND m.site_role='owner' LIMIT 1")->fetchColumn(),
                'The database must be healthy and belong to one standalone site with an owner.');
        }
        return $version;
    }

    private static function write(string $path, string $value): void
    {
        $out = fopen($path, 'xb');
        self::need(is_resource($out), 'Cannot create private recovery record.');
        try {
            self::need(fwrite($out, $value) === strlen($value) && fflush($out) && fsync($out),
                'Cannot save recovery record.');
        } finally {
            fclose($out);
        }
    }

    private static function copyAccess(string $model, string $target, int $mask = 0777, int $ownerBits = 0): void
    {
        $source = stat($model);
        self::need($source !== false, 'Cannot read site permissions.');
        $mode = ($source['mode'] & $mask) | $ownerBits;
        // A new copy inherits the staging group. If the group has different rights
        // from everyone else, copying mode bits alone can grant access to the wrong users.
        if ((($mode >> 3) & 7) !== ($mode & 7) && filegroup($target) !== $source['gid']) {
            self::need(function_exists('chgrp') && chgrp($target, $source['gid']),
                'Cannot preserve site group access.');
        }
        self::need(chmod($target, $mode), 'Cannot preserve site permissions.');
    }

    private function stage(string $code, string $data, string $stage, array $files): void
    {
        self::need(mkdir($stage, 0700), 'Cannot create private staging directory.');
        foreach ($files as $path => $hash) {
            $from = (self::runtime((string) $path) ? $data : $code) . '/' . $path;
            $to = $stage . '/' . $path;
            if ($hash === 'dir') {
                self::need(mkdir($to, 0700), 'Cannot create staged directory.');
            } else {
                self::need(copy($from, $to), 'Cannot stage site file. Check available disk space.');
            }
            if (PHP_OS_FAMILY !== 'Windows') {
                if ($this->dashboard && ($path === 'public' || str_starts_with((string) $path, 'public/'))
                    && !self::runtime((string) $path)) {
                    // Private extraction permissions would otherwise prevent a
                    // separate web server user from reading CSS, fonts and JS.
                    $directory = $hash === 'dir';
                    $model = $data . '/' . $path;
                    if ($directory ? !is_dir($model) : !is_file($model)) {
                        $model = $data . ($directory ? '/public' : '/public/index.php');
                    }
                    self::copyAccess($model, $to, $directory ? 0055 : 0044, $directory ? 0700 : 0600);
                } else {
                    self::copyAccess($from, $to);
                }
            }
        }
        self::need($files === self::inventory($stage), 'Staged copy verification failed.');
    }

    private static function swap(string $from, string $to): void
    {
        clearstatcache(true);
        self::need(!file_exists($to) && !is_link($to) && rename($from, $to), 'Directory switch failed.');
    }

    /** Check retained bytes against their receipt and, during recovery, this exact switch. */
    private static function snapshotInventory(string $path, ?string $expected = null): array
    {
        $receipt = $path . '.sha256';
        self::need(is_file($receipt) && !is_link($receipt), 'Snapshot integrity check failed.');
        $hash = trim((string) file_get_contents($receipt));
        self::need($expected === null || hash_equals($expected, $hash), 'Snapshot integrity check failed.');
        $files = self::inventory($path);
        self::need(hash_equals($hash, self::digest($files)), 'Snapshot integrity check failed.');
        return $files;
    }

    private function recover(): array
    {
        $journal = $this->state . '/pending.json';
        self::need(is_file($journal) && !is_link($journal), 'No pending switch.');
        $record = json_decode((string) file_get_contents($journal), true, 8, JSON_THROW_ON_ERROR);
        $id = $record['id'] ?? null;
        self::need(is_string($id) && preg_match('/^[a-f0-9]{24}$/D', $id)
            && is_string($record['before'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $record['before'])
            && is_string($record['after'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $record['after']),
            'Invalid recovery record.');

        $before = $this->state . '/' . $id;
        $stage = $before . '.next';
        $missing = !file_exists($this->site);
        $switched = !$missing && (file_exists($before) || is_link($before));
        if ($missing || $switched) {
            // The displaced site may be the only copy of edits newer than a restored backup.
            self::snapshotInventory($before, $record['before']);
            if ($missing) {
                self::swap($before, $this->site);
            }
        }

        $digest = self::digest(self::inventory($this->site));
        self::need($digest === $record[$switched ? 'after' : 'before'], 'Ambiguous state. Keep site offline.');
        // An identical restore has equal digests. Only a staged directory distinguishes
        // a switch that never started from a completed switch that lost its snapshot.
        if (!$missing && $record['before'] === $record['after']) {
            self::need(!is_link($stage) && ($switched ? !file_exists($stage) : is_dir($stage)),
                'Ambiguous state. Keep site offline.');
        }
        self::need(unlink($journal), 'Could not clear recovery record.');
        return ['action' => 'recover', 'state' => $switched ? 'switched' : 'previous',
            'snapshot' => $switched ? $id : null];
    }

    /** @return array<string,mixed> */
    public function run(string $action, bool $offline, ?string $snapshot = null): array
    {
        self::need(PHP_SAPI === 'cli', 'Offline operation requires PHP CLI.');
        return $this->execute($action, $offline, $snapshot);
    }

    /** The caller has authenticated the candidate and fenced the installed site. */
    public static function dashboard(string $release, string $site): array
    {
        self::need(\VazinCMS\StandaloneWebUpdate::holdsExclusive($site), 'Exclusive request lock required.');
        $task = new self($release, $site);
        $task->dashboard = true;
        return $task->execute('upgrade', true, null);
    }

    private function selectDashboardTarget(): void
    {
        $meta = json_decode((string) file_get_contents($this->release . '/vazin-package.json'), true, 32, JSON_THROW_ON_ERROR);
        $target = $meta['version'] ?? '';
        $pin = $meta['supported_current_manifests'][self::VERSION] ?? null;
        self::need(is_string($target) && preg_match('/^12\.0\.[1-9][0-9]{0,5}$/D', $target) === 1
            && version_compare($target, self::VERSION, '>')
            && ($meta['schema'] ?? null) === 2 && ($meta['product'] ?? '') === 'VazinCMS'
            && ($meta['type'] ?? '') === 'vazincms' && ($meta['release_channel'] ?? '') === 'stable'
            && version_compare(PHP_VERSION, (string) ($meta['minimum_php'] ?? '999'), '>=')
            && in_array('standalone', $meta['compatible_targets'] ?? [], true)
            && in_array(self::VERSION, $meta['supported_current_versions'] ?? [], true)
            && is_string($pin) && preg_match('/^[a-f0-9]{64}$/D', $pin) === 1,
            'Candidate does not support this standalone release.');
        $this->target = $target;
        $this->sources = [self::VERSION => $pin];
    }

    private function execute(string $action, bool $offline, ?string $snapshot): array
    {
        self::need(in_array($action, ['check','backup','upgrade','rollback','restore','recover'], true), 'Invalid action.');
        self::need($action === 'check' || $offline, 'Take the site and all writers offline, then supply --offline.');
        self::need(($snapshot !== null) === in_array($action, ['rollback','restore'], true)
            && ($snapshot === null || preg_match('/^[a-f0-9]{24}$/D', $snapshot)), 'Supply --snapshot=ID only for rollback or restore.');
        $release = self::inventory($this->release);
        $this->manifest = $release['MANIFEST.sha256'] ?? '';
        if ($this->dashboard) {
            $this->selectDashboardTarget();
        }
        $this->verify($this->release, $release, false);
        $pending = $this->state . '/pending.json';
        if ($action !== 'check') {
            if (PHP_OS_FAMILY !== 'Windows' && file_exists($this->site)) {
                self::need(fileowner($this->site) === fileowner($this->release)
                    && fileowner($this->site . '/.env') === fileowner($this->site),
                    'Run as the standalone site owner using a release extracted by that owner.');
            }
            if (!file_exists($this->state)) {
                self::need(mkdir($this->state, 0700), 'Cannot create private recovery directory.');
            }
            self::need(is_dir($this->state) && !is_link($this->state) && !is_link($this->state . '/lock')
                && (PHP_OS_FAMILY === 'Windows' || ((fileperms($this->state) & 0077) === 0
                    && fileowner($this->state) === fileowner($this->release))), 'Protect the recovery directory first.');
            if (!$this->dashboard) {
                $lock = fopen($this->state . '/lock', 'c');
                self::need(is_resource($lock) && flock($lock, LOCK_EX | LOCK_NB), 'Another operation is running.');
                self::need(!is_link($this->state . '/requests.lock'), 'Invalid traffic lock.');
                $requests = fopen($this->state . '/requests.lock', 'c');
                self::need(is_resource($requests) && flock($requests, LOCK_EX | LOCK_NB), 'Site still has active requests.');
            }
        }
        if ($action === 'recover') {
            return $this->recover();
        }
        self::need(!file_exists($pending) && !is_link($pending), 'Pending release switch. Use --action=recover first.');
        $missing = $action === 'restore' && !file_exists($this->site);
        $current = $missing ? [] : self::inventory($this->site);
        $version = $missing ? null : $this->verify($this->site, $current, true, $action !== 'restore');
        $runtime = array_filter($current, [self::class, 'runtime'], ARRAY_FILTER_USE_KEY);
        $database = static fn(array $files): array => array_filter(
            $files, static fn($key): bool => str_starts_with((string) $key, 'database/'), ARRAY_FILTER_USE_KEY
        );
        self::need($missing || $database($current) === $database($release), 'This upgrade cannot change database migrations.');
        if ($this->dashboard) {
            $bundled = static fn(array $files): array => array_filter(
                $files, static fn($key): bool => str_starts_with((string) $key, 'extensions/'), ARRAY_FILTER_USE_KEY
            );
            self::need($bundled($current) === $bundled($release), 'Bundled extension changes need a registry migration.');
        }
        if ($action === 'check') {
            return ['action' => $action, 'installed' => $version, 'target' => $this->target,
                'upgrade_available' => isset($this->sources[$version]), 'sqlite' => 'ok'];
        }
        $code = $data = $this->site;
        $next = $current;
        if ($action === 'upgrade') {
            self::need(isset($this->sources[$version]), 'Upgrade requires a supported earlier standalone release.');
            $code = $this->release;
            $next = $release + $runtime;
        } elseif ($snapshot !== null) {
            $code = $this->state . '/' . $snapshot;
            $saved = self::snapshotInventory($code);
            $old = $this->verify($code, $saved, true);
            if ($action === 'rollback') {
                self::need($version === $this->target && isset($this->sources[$old]), 'Rollback needs a supported earlier snapshot.');
                $next = array_filter($saved, static fn($path): bool => !self::runtime((string) $path), ARRAY_FILTER_USE_KEY) + $runtime;
            } else {
                $next = $saved;
                $data = $code;
            }
        }
        ksort($next, SORT_STRING);
        $id = bin2hex(random_bytes(12));
        $backup = $this->state . '/' . $id;
        $stage = $backup . '.next';
        $this->stage($code, $data, $stage, $next);
        $target = $this->verify($stage, $next, true);
        if (PHP_OS_FAMILY !== 'Windows') {
            // The private parent stays 0700. Record traversal on independent backups,
            // then use the snapshot root only when there is no live root to preserve.
            $mask = ($missing || $action === 'backup') ? 0755 : 0777;
            self::copyAccess($missing ? $code : $this->site, $stage, $mask);
        }
        if ($missing) {
            self::swap($stage, $this->site);
            return ['action' => 'restore', 'version' => $target, 'restored_from' => $snapshot,
                'recovery_directory' => $this->state];
        }
        self::need(self::inventory($this->site) === $current, 'Site changed during staging. Keep all writers offline.');
        self::write($backup . '.sha256', self::digest($current) . "\n");
        if ($action === 'backup') {
            self::swap($stage, $backup);
        } else {
            self::write($pending . '.' . $id, json_encode([
                'id' => $id, 'before' => self::digest($current), 'after' => self::digest($next),
            ], JSON_THROW_ON_ERROR));
            self::swap($pending . '.' . $id, $pending);
            $switched = false;
            try {
                self::swap($this->site, $backup);
                self::swap($stage, $this->site);
                $switched = true;
                self::need($next === self::inventory($this->site), 'Installed copy failed verification.');
                if ($this->dashboard) {
                    \VazinCMS\StandaloneWebUpdate::invalidateCode($this->site, $next);
                }
                self::need(unlink($pending), 'Cannot finalize switch.');
            } catch (Throwable $e) {
                if ($switched) {
                    self::swap($this->site, $stage);
                }
                $this->recover();
                throw $e;
            }
        }
        return ['action' => $action, 'version' => $target, 'snapshot' => $id, 'recovery_directory' => $this->state];
    }
}
