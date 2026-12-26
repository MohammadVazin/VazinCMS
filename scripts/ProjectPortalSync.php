<?php
declare(strict_types=1);
namespace VazinCMS;

use RuntimeException;

require_once __DIR__ . '/ProjectPortal.php';

/** Single writer for a dedicated, local state directory outside the web root. */
final class ProjectPortalSync
{
    private const SNAPSHOT = '/\Aportal-([0-9]+\.[0-9]+\.[0-9]+)-([a-f0-9]{64})-[a-f0-9]{16}\z/';
    private const ZIP = 'download/VazinCMS.zip';

    /** The CLI binds both callbacks to OfficialUpdateSource. Tests use offline fixtures. */
    public static function run(string $state, callable $latest, callable $download): string
    {
        $state = realpath($state);
        if (!$state || $state === '/' || !is_dir($state) || (fileperms($state) & 0022)) {
            throw new RuntimeException('Use a dedicated state directory writable only by its owner.');
        }
        $lock = fopen("$state/.sync.lock", 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another portal sync is active or the lock is unavailable.');
        }
        try {
            return self::publish($state, $latest, $download);
        } finally {
            fclose($lock);
        }
    }

    private static function publish(string $state, callable $latest, callable $download): string
    {
        clearstatcache(true);
        $current = "$state/current";
        $previous = is_link($current) ? readlink($current) : null;
        if (($previous === null && file_exists($current)) || ($previous !== null
            && (!$previous || !preg_match(self::SNAPSHOT, $previous, $old)
                || is_link("$state/$previous") || !is_dir("$state/$previous")))) {
            throw new RuntimeException('Unknown portal pointer. Check the state directory.');
        }
        // The lock excludes live writers. Recover only our own abandoned scratch names.
        foreach (scandir($state) as $entry) {
            if (preg_match('/\A\.work-[a-f0-9]{16}\z/', $entry)
                && !is_link("$state/$entry") && is_dir("$state/$entry")) {
                self::remove("$state/$entry");
            }
            if (preg_match('/\A\.next-[a-f0-9]{16}\z/', $entry) && is_link("$state/$entry")) {
                unlink("$state/$entry");
            }
        }

        $release = $latest();
        $version = $release['version'];
        $digest = $release['sha256'];
        $id = bin2hex(random_bytes(8));
        $name = "portal-$version-$digest-$id";
        if (!preg_match(self::SNAPSHOT, $name) || !is_int($release['size']) || $release['size'] < 1) {
            throw new RuntimeException('Invalid portal release.');
        }
        $files = ProjectPortal::files($version, true);
        $files[self::ZIP . '.sha256'] = $digest . "  VazinCMS.zip\n";
        $repair = $reuse = false;
        if ($previous !== null) {
            $order = version_compare($version, $old[1]);
            if ($order < 0 || ($order === 0 && $old[2] !== $digest)) {
                throw new RuntimeException('Refusing an older or replaced release.');
            }
            $repair = $order === 0;
            $existing = "$state/$previous/" . self::ZIP;
            $reuse = $repair && self::matches($existing, $release);
            if ($reuse && self::intact($current, $files)) return "Unchanged v$version";
        }

        $work = "$state/.work-$id";
        $snapshot = "$state/$name";
        $pending = "$state/.next-$id";
        if (!mkdir($work, 0700)) throw new RuntimeException('Cannot create private workspace.');
        try {
            if ($reuse) {
                $archive = "$work/reuse.zip";
                if (!copy($existing, $archive)) throw new RuntimeException('Cannot copy the verified ZIP.');
            } else {
                $archive = $download($release, $work);
            }
            if (!self::matches($archive, $release)) throw new RuntimeException('Invalid portal ZIP.');

            ProjectPortal::write("$work/site", $files);
            $zip = "$work/site/" . self::ZIP;
            if (!rename($archive, $zip) || !chmod($zip, 0644)) {
                throw new RuntimeException('Cannot prepare portal downloads.');
            }
            if ($latest() !== $release) throw new RuntimeException('Latest release changed during sync.');
            // Both languages and both downloads move together on the same filesystem.
            if (!symlink($name, $pending) || !rename("$work/site", $snapshot) || !rename($pending, $current)) {
                throw new RuntimeException('Cannot activate portal snapshot.');
            }
        } finally {
            if (is_link($pending)) unlink($pending);
            self::remove($work);
            if ((!is_link($current) || readlink($current) !== $name) && is_dir($snapshot)) {
                self::remove($snapshot);
            }
        }
        if ($repair) {
            // Preserve the prior release for rollback, not the damaged same-version copy.
            self::remove("$state/$previous");
            return "Repaired v$version";
        }
        // Keep the prior snapshot for rollback alongside the active one.
        foreach (scandir($state) as $entry) {
            if ($entry !== $name && $entry !== $previous && preg_match(self::SNAPSHOT, $entry)
                && is_dir("$state/$entry") && !is_link("$state/$entry")) {
                self::remove("$state/$entry");
            }
        }
        return "Published v$version";
    }

    private static function intact(string $current, array $files): bool
    {
        foreach ($files as $file => $contents) {
            $path = "$current/$file";
            if (!is_file($path) || is_link($path) || filesize($path) !== strlen($contents)
                || file_get_contents($path) !== $contents) return false;
        }
        return true;
    }

    private static function matches(string $path, array $release): bool
    {
        return !is_link($path) && is_file($path) && filesize($path) === $release['size']
            && hash_file('sha256', $path) === $release['sha256'];
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || !is_dir($path)) {
            unlink($path);
            return;
        }
        foreach (scandir($path) as $file) {
            if ($file !== '.' && $file !== '..') self::remove("$path/$file");
        }
        rmdir($path);
    }
}
