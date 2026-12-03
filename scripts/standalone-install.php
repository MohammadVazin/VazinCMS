<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$usage = 'Usage: bash deploy/install.sh --standalone --url=https://example.com --email=owner@example.com '
    . '[--name="Site Owner"] [--site-name="My Site"] [--locale=en] [--password-stdin]';
$seen = getopt('', ['url:', 'email:', 'name:', 'site-name:', 'locale:', 'password-stdin', 'help'], $argIndex);
if (array_key_exists('help', $seen)) {
    echo $usage . PHP_EOL;
    exit(0);
}
if ($argIndex !== count($argv) || array_filter($seen, 'is_array') !== []) {
    fwrite(STDERR, $usage . PHP_EOL);
    exit(2);
}

try {
    if (PHP_VERSION_ID < 80200) {
        throw new RuntimeException('PHP 8.2 or newer is required.');
    }
    foreach (['pdo_sqlite', 'mbstring', 'openssl', 'curl', 'simplexml'] as $required) {
        if (!extension_loaded($required)) {
            throw new RuntimeException('Missing PHP extension: ' . $required);
        }
    }

    $url = rtrim((string) ($seen['url'] ?? ''), '/');
    $parts = parse_url($url);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $loopback = in_array($host, ['127.0.0.1', 'localhost'], true);
    if (filter_var($url, FILTER_VALIDATE_URL) === false ||
        preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/D', $host) !== 1 || str_contains($host, '..') ||
        array_diff(array_keys($parts ?: []), ['scheme', 'host', 'port']) !== [] ||
        ($scheme !== 'https' && !($scheme === 'http' && $loopback))) {
        throw new InvalidArgumentException('Use an HTTPS site origin without a path. HTTP is allowed for localhost only.');
    }
    $name = trim((string) ($seen['name'] ?? 'Site Owner'));
    $siteName = trim((string) ($seen['site-name'] ?? 'My VazinCMS Site'));
    $email = strtolower(trim((string) ($seen['email'] ?? '')));
    $locale = (string) ($seen['locale'] ?? 'en');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 160 || mb_strlen($siteName) < 2 || mb_strlen($siteName) > 160 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 ||
        !in_array($locale, ['en', 'fa', 'ar', 'ru'], true)) {
        throw new InvalidArgumentException('Provide a valid owner email, site name and language.');
    }
    $password = array_key_exists('password-stdin', $seen)
        ? rtrim((string) fgets(STDIN, 1024), "\r\n")
        : (string) getenv('CMS_OWNER_PASSWORD');
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new InvalidArgumentException('Supply a 12 to 72 byte password via --password-stdin or CMS_OWNER_PASSWORD.');
    }

    $root = dirname(__DIR__);
    umask(0077);
    foreach ([$root . '/storage', $root . '/public/uploads'] as $directory) {
        if (is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0700))) {
            throw new RuntimeException('Cannot create private site storage or uploads.');
        }
    }
    $mutex = fopen($root . '/storage/standalone-provision.lock', 'c');
    if ($mutex === false || !flock($mutex, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Another standalone installation is already running.');
    }
    $envFile = $root . '/.env';
    $databaseFile = $root . '/storage/database.sqlite';
    foreach ([$envFile, $databaseFile, $root . '/storage/installed.lock'] as $existing) {
        if (file_exists($existing) || is_link($existing)) {
            throw new RuntimeException('This directory already has site data or configuration. Extract into a fresh directory.');
        }
    }

    $config = [
        'APP_ENV' => 'production',
        'APP_DEBUG' => 'false',
        'APP_URL' => $url,
        'APP_KEY' => bin2hex(random_bytes(32)),
        'DB_CONNECTION' => 'sqlite',
        'SESSION_SECURE' => $scheme === 'https' ? 'true' : 'false',
        'EXTERNAL_DELIVERY_ENABLED' => 'false',
        'VAZIN_ID_REQUIRED' => 'false',
    ];
    $env = fopen($envFile, 'xb');
    if ($env === false) {
        throw new RuntimeException('Cannot create the site configuration.');
    }
    foreach ($config as $key => $value) {
        $line = $key . '=' . $value . "\n";
        if (fwrite($env, $line) !== strlen($line)) {
            throw new RuntimeException('Cannot write the site configuration.');
        }
        putenv($key . '=' . $value);
    }
    fclose($env);
    putenv('DB_DATABASE=' . $databaseFile);
    putenv('VAZINCMS_STORAGE_PATH=' . $root . '/storage');
    putenv('VAZINCMS_UPLOADS_PATH=' . $root . '/public/uploads');
    putenv('VAZINCMS_EXTENSIONS_PATH');
    putenv('VAZINCMS_CACHE_PATH');
    putenv('CMS_OWNER_NAME=' . $name);
    putenv('CMS_OWNER_EMAIL=' . $email);
    putenv('CMS_OWNER_PASSWORD=' . $password);
    putenv('CMS_STANDALONE_SITE_URL=' . $url);
    putenv('CMS_STANDALONE_SITE_NAME=' . $siteName);
    putenv('CMS_STANDALONE_LOCALE=' . $locale);
    unset($password);

    require __DIR__ . '/automated-install.php';
    echo 'Document root: ' . $root . '/public' . PHP_EOL;
    echo 'Site: ' . $url . '/   Admin: ' . $url . '/login' . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Installation failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
