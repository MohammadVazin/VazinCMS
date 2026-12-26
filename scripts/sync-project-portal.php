<?php
declare(strict_types=1);

use VazinCMS\OfficialUpdateSource;
use VazinCMS\ProjectPortalSync;

if (PHP_SAPI !== 'cli') exit(1);
if ($argc !== 2 || PHP_OS_FAMILY !== 'Linux') {
    fwrite(STDERR, "Usage on Linux: php scripts/sync-project-portal.php <dedicated-state-directory>\n");
    exit(2);
}

require_once dirname(__DIR__) . '/src/OfficialUpdateSource.php';
require_once __DIR__ . '/ProjectPortalSync.php';

umask(0022);
try {
    echo ProjectPortalSync::run($argv[1], OfficialUpdateSource::latest(...),
        OfficialUpdateSource::verifiedArchive(...)) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Portal sync failed: " . $e->getMessage() . "\n");
    exit(1);
}
