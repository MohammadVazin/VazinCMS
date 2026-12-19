<?php
declare(strict_types=1);

use VazinCMS\Deploy\StandaloneUpgrade;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/deploy/StandaloneUpgrade.php';

$usage = 'php scripts/standalone-upgrade.php --site=/absolute/path '
    . '--action=check|backup|upgrade|rollback|restore|recover [--snapshot=ID] [--offline]';
if ($argc === 2 && $argv[1] === '--help') {
    echo $usage . PHP_EOL;
    exit(0);
}
umask(0077);
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});
try {
    $options = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (!preg_match('/^--(?:(offline)|(site|action|snapshot)=(.+))$/D', $arg, $match)) {
            throw new InvalidArgumentException($usage);
        }
        $key = $match[1] ?: $match[2];
        if (isset($options[$key])) {
            throw new InvalidArgumentException($usage);
        }
        $options[$key] = $match[3] ?? true;
    }
    if (!isset($options['site'], $options['action'])) {
        throw new InvalidArgumentException($usage);
    }
    foreach (['DB_DATABASE', 'DB_HOST', 'VAZINCMS_STORAGE_PATH', 'VAZINCMS_UPLOADS_PATH',
              'VAZINCMS_EXTENSIONS_PATH', 'VAZINCMS_CACHE_PATH'] as $name) {
        if ((string) getenv($name) !== '') {
            throw new RuntimeException('Run without external runtime overrides.');
        }
    }
    $task = new StandaloneUpgrade(dirname(__DIR__), $options['site']);
    $result = $task->run($options['action'], isset($options['offline']), $options['snapshot'] ?? null);
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Standalone operation stopped. ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
