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
    require_once dirname(__DIR__) . '/src/bootstrap.php';
    $origin = \VazinCMS\StandaloneInstallation::origin((string) ($seen['url'] ?? ''));
    $password = array_key_exists('password-stdin', $seen)
        ? rtrim((string) fgets(STDIN, 1024), "\r\n")
        : (string) getenv('CMS_OWNER_PASSWORD');
    \VazinCMS\StandaloneInstallation::install(
        $origin,
        (string) ($seen['name'] ?? 'Site Owner'),
        (string) ($seen['email'] ?? ''),
        $password,
        (string) ($seen['site-name'] ?? 'My VazinCMS Site'),
        (string) ($seen['locale'] ?? 'en')
    );
    unset($password);
    echo 'Document root: ' . dirname(__DIR__) . '/public' . PHP_EOL;
    echo 'Site: ' . $origin['url'] . '/   Admin: ' . $origin['url'] . '/login' . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Installation failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
