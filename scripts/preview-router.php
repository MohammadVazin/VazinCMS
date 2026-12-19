<?php
declare(strict_types=1);

// For php -S with -t public only. The development server normally treats
// dotted virtual URLs as missing static files without consulting index.php.
if (PHP_SAPI !== 'cli-server') {
    exit(1);
}
$path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (str_starts_with($path, '/theme-assets/') || str_starts_with($path, '/module-assets/')) {
    require dirname(__DIR__).'/public/index.php';
    return true;
}
return false;
