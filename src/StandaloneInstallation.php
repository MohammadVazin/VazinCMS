<?php
declare(strict_types=1);

namespace VazinCMS;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class StandaloneInstallation
{
    public const SETUP_FILE = 'vazincms-setup.ini';

    public static function origin(string $value): array
    {
        $url = rtrim($value, '/');
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $loopback = in_array($host, ['127.0.0.1', 'localhost'], true);
        if (strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false
            || preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/D', $host) !== 1
            || str_contains($host, '..')
            || array_diff(array_keys($parts ?: []), ['scheme', 'host', 'port']) !== []
            || ($scheme !== 'https' && !($scheme === 'http' && $loopback))) {
            throw new InvalidArgumentException('Use an HTTPS site origin without a path. HTTP is allowed for localhost only.');
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $authority = $host . ($port === ($scheme === 'https' ? 443 : 80) ? '' : ':' . $port);
        return ['url' => $scheme . '://' . $authority, 'host' => $host, 'authority' => $authority, 'secure' => $scheme === 'https'];
    }

    public static function ready(): bool
    {
        return is_file(RuntimePaths::storage() . '/installed.lock');
    }

    public static function webSetupPending(): bool
    {
        if (self::ready() || (string) getenv('DB_DATABASE') !== '' || (string) getenv('DB_HOST') !== '') {
            return false;
        }
        $root = dirname(__DIR__);
        return is_file($root . '/' . self::SETUP_FILE)
            || (!file_exists($root . '/.env') && !file_exists($root . '/storage/database.sqlite'));
    }

    public static function webSetup(): ?array
    {
        $root = dirname(__DIR__);
        $docroot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        $path = $root . '/' . self::SETUP_FILE;
        if ($docroot !== realpath($root . '/public') || !is_file($path) || is_link($path) || filesize($path) > 4096) {
            return null;
        }
        $options = @parse_ini_file($path, false, INI_SCANNER_RAW);
        $key = is_array($options) ? ($options['setup_key'] ?? null) : null;
        $url = is_array($options) ? ($options['site_url'] ?? null) : null;
        if (!is_string($key) || !is_string($url) || preg_match('/^[a-zA-Z0-9._~-]{32,128}$/D', $key) !== 1) {
            return null;
        }
        try {
            $origin = self::origin($url);
        } catch (InvalidArgumentException) {
            return null;
        }
        $tls = in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true);
        $isLocal = in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true);
        $requestHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($requestHost !== $origin['authority'] || $tls !== $origin['secure'] || (!$tls && !$isLocal)) {
            return null;
        }
        return ['key' => $key, 'origin' => $origin, 'path' => $path];
    }

    /** Provision an independent SQLite site from either the shell or the web form. */
    public static function install(array $origin, string $owner, string $email, string $password, string $name, string $locale): void
    {
        foreach (['pdo_sqlite', 'mbstring', 'openssl', 'curl', 'simplexml'] as $required) {
            if (!extension_loaded($required)) {
                throw new RuntimeException('Missing PHP extension: ' . $required);
            }
        }
        $owner = trim($owner);
        $name = trim($name);
        $email = strtolower(trim($email));
        if (mb_strlen($owner) < 2 || mb_strlen($owner) > 160 || mb_strlen($name) < 2 || mb_strlen($name) > 160
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
            || !in_array($locale, ['en', 'fa', 'ar', 'ru'], true)) {
            throw new InvalidArgumentException('Provide a valid owner email, site name and language.');
        }
        if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new InvalidArgumentException('Use a password of 12 to 72 bytes.');
        }

        $root = dirname(__DIR__);
        $oldUmask = umask(0077);
        $mutex = null;
        $pending = [];
        $published = [];
        $environment = [];
        try {
            foreach ([$root . '/storage', $root . '/public/uploads'] as $directory) {
                if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory))) {
                    throw new RuntimeException('Cannot create private site storage or uploads.');
                }
            }
            $mutexPath = $root . '/storage/standalone-provision.lock';
            if (is_link($mutexPath)) {
                throw new RuntimeException('Unsafe installation lock path.');
            }
            $mutex = @fopen($mutexPath, 'c');
            if ($mutex === false || !flock($mutex, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another standalone installation is already running.');
            }
            $envPath = $root . '/.env';
            $databasePath = $root . '/storage/database.sqlite';
            $markerPath = $root . '/storage/installed.lock';
            foreach ([$envPath, $databasePath, $markerPath] as $path) {
                clearstatcache(true, $path);
                if (file_exists($path) || is_link($path)) {
                    throw new RuntimeException('This directory already has site data or configuration. Extract into a fresh directory.');
                }
            }

            $suffix = '.provision-' . bin2hex(random_bytes(12));
            $envStage = $envPath . $suffix;
            $databaseStage = $databasePath . $suffix;
            $markerStage = $markerPath . $suffix;
            $pending = [$envStage, $databaseStage, $databaseStage . '-journal', $databaseStage . '-wal', $databaseStage . '-shm', $markerStage];
            $config = [
                'APP_ENV' => 'production',
                'APP_DEBUG' => 'false',
                'APP_URL' => $origin['url'],
                'APP_KEY' => bin2hex(random_bytes(32)),
                'DB_CONNECTION' => 'sqlite',
                'DEFAULT_LOCALE' => $locale,
                'SESSION_SECURE' => $origin['secure'] ? 'true' : 'false',
                'EXTERNAL_DELIVERY_ENABLED' => 'false',
                'VAZIN_ID_REQUIRED' => 'false',
            ];
            $contents = '';
            foreach ($config as $key => $value) {
                $contents .= $key . '=' . $value . "\n";
            }
            self::write($envStage, $contents);
            self::write($markerStage, date(DATE_ATOM) . "\n");

            $overrides = [
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => $databaseStage,
                'VAZINCMS_STORAGE_PATH' => $root . '/storage',
                'VAZINCMS_UPLOADS_PATH' => $root . '/public/uploads',
                'VAZINCMS_EXTENSIONS_PATH' => false,
                'VAZINCMS_CACHE_PATH' => false,
            ];
            foreach ($overrides as $key => $value) {
                $environment[$key] = getenv($key);
                putenv($value === false ? $key : $key . '=' . $value);
            }
            Database::reset();
            InstallationDatabase::initialize($owner, $email, $password, [
                'host' => $origin['host'], 'name' => $name, 'locale' => $locale,
            ]);
            Database::reset();
            foreach ([$databaseStage => $databasePath, $envStage => $envPath, $markerStage => $markerPath] as $from => $to) {
                if (file_exists($to) || is_link($to) || !@rename($from, $to)) {
                    throw new RuntimeException('Could not finish the installation on disk.');
                }
                $published[] = $to;
            }
        } catch (Throwable $error) {
            Database::reset();
            foreach (array_reverse($published) as $path) {
                @unlink($path);
            }
            throw $error;
        } finally {
            foreach ($environment as $key => $value) {
                putenv($value === false ? $key : $key . '=' . $value);
            }
            foreach ($pending as $path) {
                @unlink($path);
            }
            if (is_resource($mutex)) {
                fclose($mutex);
            }
            umask($oldUmask);
        }
    }

    private static function write(string $path, string $contents): void
    {
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Cannot create site setup files.');
        }
        try {
            if (fwrite($handle, $contents) !== strlen($contents) || !fflush($handle)) {
                throw new RuntimeException('Cannot write site setup files.');
            }
        } finally {
            fclose($handle);
        }
    }
}
