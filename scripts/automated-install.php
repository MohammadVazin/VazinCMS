<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

use VazinCMS\InstallationDatabase;
use VazinCMS\RuntimePaths;

$name = (string) getenv('CMS_OWNER_NAME');
$email = strtolower((string) getenv('CMS_OWNER_EMAIL'));
$password = (string) getenv('CMS_OWNER_PASSWORD');

if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
    throw new RuntimeException('Invalid CMS owner credentials');
}

$lock = RuntimePaths::storage() . '/installed.lock';
if (is_file($lock)) {
    echo "Already installed\n";
    exit(0);
}

$driver = InstallationDatabase::initialize($name, $email, $password);
if (file_put_contents($lock, date(DATE_ATOM) . PHP_EOL, LOCK_EX) === false) {
    throw new RuntimeException('Unable to write the installation marker.');
}
chmod($lock, 0640);
echo "VazinCMS automated installation completed using {$driver}.\n";
