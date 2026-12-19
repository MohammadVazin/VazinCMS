<?php
declare(strict_types=1);

namespace VazinCMS;

use PDO;
use RuntimeException;
use Throwable;
use VazinCMS\Deploy\StandaloneUpgrade;

/**
 * Entry-point lock and release switch for a standalone site.
 * The owner-facing controller authenticates the download and the owner.
 * This class never includes PHP from the downloaded directory.
 */
final class StandaloneWebUpdate
{
    /** @var resource|null Request lifetime, including PHP shutdown handlers. */
    private static $request = null;
    private static string $site = '';
    private static bool $exclusive = false;

    private static function state(string $site): string
    {
        return dirname($site) . '/.vazincms-' . basename($site);
    }

    private static function local(string $site): bool
    {
        if (PHP_OS_FAMILY !== 'Linux' || !is_file($site . '/storage/installed.lock')
            || is_link($site . '/storage') || is_link($site . '/.env') || !is_file($site . '/.env')
            || !in_array((string) getenv('DB_CONNECTION'), ['', 'sqlite'], true)) {
            return false;
        }
        foreach (['DB_DATABASE', 'DB_HOST', 'VAZINCMS_STORAGE_PATH', 'VAZINCMS_UPLOADS_PATH',
                  'VAZINCMS_CACHE_PATH', 'VAZINCMS_EXTENSIONS_PATH'] as $name) {
            if ((string) getenv($name) !== '') {
                return false;
            }
        }
        $env = (string) @file_get_contents($site . '/.env');
        return preg_match('/^DB_CONNECTION=sqlite\r?$/m', $env) === 1
            && !preg_match('/^\s*(?:DB_(?:DATABASE|HOST)|VAZINCMS_\w+_PATH)\s*=/m', $env);
    }

    /** Called before the CMS opens SQLite or the PHP session. */
    public static function enter(string $site): bool
    {
        // The two-rename interval must not be mistaken for an uninstalled
        // site by a worker that already opened its front controller.
        if (PHP_OS_FAMILY === 'Linux' && (!is_dir($site) || @file_exists(self::state($site) . '/pending.json'))) {
            return false;
        }
        if (!self::local($site)) {
            return true;
        }
        $state = self::state($site);
        if (function_exists('posix_geteuid') && fileowner($site) !== posix_geteuid()) {
            return true;
        }
        if (!@file_exists($state) && !@mkdir($state, 0700) && !@is_dir($state)) {
            // Hosts with a read-only parent can run the site without web updates.
            return true;
        }
        if (!is_dir($state) || is_link($state) || is_link($state . '/requests.lock')
            || (fileperms($state) & 0077) !== 0 || fileowner($state) !== fileowner($site)) {
            return false;
        }
        $lock = @fopen($state . '/requests.lock', 'c');
        if (!$lock || !flock($lock, LOCK_SH | LOCK_NB) || file_exists($state . '/pending.json')) {
            return false;
        }
        self::$request = $lock;
        self::$site = $site;
        return true;
    }

    /** Fast preflight for the dashboard. The switch verifies the complete trees. */
    public static function available(string $site): bool
    {
        if (self::$site !== $site || !is_resource(self::$request) || self::$exclusive
            || !self::local($site) || !extension_loaded('pdo_sqlite') || !is_writable(dirname($site))
            || !is_writable(self::state($site)) || file_exists(self::state($site) . '/pending.json')
            || !is_dir($site . '/public/uploads') || is_link($site . '/public/uploads')
            || !is_file($site . '/storage/database.sqlite') || is_link($site . '/storage/database.sqlite')
            || file_exists($site . '/storage/database.sqlite-wal')
            || file_exists($site . '/storage/database.sqlite-shm')
            || file_exists($site . '/storage/database.sqlite-journal')
            || !is_file($site . '/MANIFEST.sha256') || is_link($site . '/MANIFEST.sha256')
            || !is_file($site . '/deploy/StandaloneUpgrade.php') || realpath($site) !== $site
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}$/D', basename($site))
            || trim((string) @file_get_contents($site . '/VERSION')) !== '12.0.6') {
            return false;
        }
        try {
            $db = new PDO('sqlite:' . $site . '/storage/database.sqlite', null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
            ]);
            return (int) $db->query('SELECT COUNT(*) FROM cms_sites')->fetchColumn() === 1;
        } catch (Throwable) {
            return false;
        }
    }

    public static function holdsExclusive(string $site): bool
    {
        return self::$exclusive && self::$site === $site && is_resource(self::$request);
    }

    public static function invalidateCode(string $site, array $files): void
    {
        if (!function_exists('opcache_is_script_cached')) {
            return;
        }
        foreach ($files as $file => $hash) {
            if ($hash !== 'dir' && str_ends_with((string) $file, '.php')) {
                $path = $site . '/' . $file;
                if (opcache_is_script_cached($path) && !opcache_invalidate($path, true)) {
                    throw new RuntimeException('Cannot invalidate cached application code.');
                }
            }
        }
    }

    /** The caller must pass a separately extracted and authenticated candidate. */
    public static function apply(string $release, string $site): array
    {
        if (!self::available($site) || $site !== dirname(__DIR__)) {
            throw new RuntimeException('Standalone dashboard updates are unavailable.');
        }
        $mutex = self::state($site) . '/lock';
        $writer = !is_link($mutex) ? @fopen($mutex, 'c') : false;
        if (!$writer || !flock($writer, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another operation is running.');
        }
        // Only one potential writer may upgrade its shared request lock.
        // On Linux a failed flock conversion can release the original lock.
        if (!flock(self::$request, LOCK_EX | LOCK_NB)) {
            flock(self::$request, LOCK_SH);
            throw new RuntimeException('Site still has active requests.');
        }
        self::$exclusive = true;
        $mask = umask(0077);
        try {
            require_once dirname(__DIR__) . '/deploy/StandaloneUpgrade.php';
            if (Database::connection()->inTransaction()) {
                throw new RuntimeException('Close the open site transaction before updating.');
            }
            Database::reset();
            $db = new PDO('sqlite:' . $site . '/storage/database.sqlite', null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READWRITE,
            ]);
            $db->exec('PRAGMA busy_timeout = 0');
            // Block SQLite writers as well as requests. No SQL changes are made.
            $db->exec('BEGIN IMMEDIATE');
            try {
                return StandaloneUpgrade::dashboard($release, $site);
            } finally {
                $db->exec('ROLLBACK');
            }
        } catch (Throwable $e) {
            self::$exclusive = false;
            flock(self::$request, LOCK_SH);
            throw $e;
        } finally {
            umask($mask);
        }
    }
}
