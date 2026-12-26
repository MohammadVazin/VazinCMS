<?php
declare(strict_types=1);

// Render the official introduction separately from installed CMS applications.
if ($argc !== 3 || !preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $argv[2])) {
    fwrite(STDERR, "Usage: php scripts/build-project-portal.php <new-output-directory> <published-install-version>\n");
    exit(2);
}

require_once __DIR__ . '/ProjectPortal.php';
VazinCMS\ProjectPortal::write($argv[1], VazinCMS\ProjectPortal::files($argv[2]));
