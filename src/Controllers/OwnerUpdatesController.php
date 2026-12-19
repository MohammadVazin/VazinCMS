<?php
declare(strict_types=1);
namespace VazinCMS\Controllers;

use PDO;
use RuntimeException;
use Throwable;
use VazinCMS\{Auth, CoreUpdateBridge, Database, OfficialUpdateSource, Security, SiteContext,
    SiteScopeMode, SiteScopedAdminSurfaceGate, StandaloneWebUpdate, UiLocale, Version, View};

final class OwnerUpdatesController
{
    public function handle(): void
    {
        header('Cache-Control: no-store, private');
        $owner = Auth::requireUser(['owner']);
        $db = Database::connection();
        $managed = CoreUpdateBridge::configured();
        // App has already verified the bound session on site-scoped installations.
        // On historical dedicated hosts require the provisioned local service and canonical URL.
        if (SiteScopeMode::active($db)
            ? !SiteScopedAdminSurfaceGate::standaloneOwner($db, SiteContext::id(), (int)$owner['id'])
            : (!$managed || $db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite'
                || (int)$db->query('SELECT COUNT(*) FROM cms_sites')->fetchColumn() !== 1
                || (int)$db->query("SELECT COUNT(*) FROM cms_sites WHERE status='active'")->fetchColumn() !== 1)) {
            http_response_code(403);
            return;
        }
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET','POST'], true)) {
            header('Allow: GET, POST');
            http_response_code(405);
            return;
        }
        $site = dirname(__DIR__, 2);
        $current = Version::current();
        $ready = $managed ? CoreUpdateBridge::available()
            : (extension_loaded('zip') && extension_loaded('curl') && StandaloneWebUpdate::available($site));
        $state = CoreUpdateBridge::status();
        $pending = ($state['state'] ?? '') === 'pending';
        $notice = '';
        if ($method === 'POST') {
            try {
                Security::verifyCsrfToken(is_string($_POST['_csrf'] ?? null) ? $_POST['_csrf'] : '');
            } catch (Throwable) {
                http_response_code(419);
                return;
            }
            $offer = $_SESSION['core_offer'] ?? [];
            unset($_SESSION['core_offer']);
            if (($_POST['action'] ?? '') === 'install') {
                if (!$ready || $pending || !is_string($_POST['offer'] ?? null)
                    || !isset($offer['token'], $offer['until'], $offer['release'], $offer['from'])
                    || $offer['until'] < time() || $offer['from'] !== $current
                    || !hash_equals($offer['token'], $_POST['offer'])
                    || !self::newer($offer['release']['version'], $current)) {
                    http_response_code(409);
                    $notice = 'expired';
                } else {
                    try {
                        $target = $offer['release'];
                        if ($managed) {
                            // The local service independently checks the latest release and digest.
                            $id = CoreUpdateBridge::request($target);
                            $_SESSION['update_pending'] = ['id'=>$id, 'started'=>time()];
                        } else {
                            $this->apply($target, $site);
                            $_SESSION['updated_to'] = $target['version'];
                        }
                        unset($_SESSION['update_check']);
                        header('Location: /admin/updates', true, 303);
                        return;
                    } catch (Throwable $e) {
                        error_log('[VazinCMS] Core update stopped: ' . get_class($e));
                        http_response_code(409);
                        $notice = 'failed';
                    }
                }
            } elseif (($_POST['action'] ?? '') === 'check') {
                unset($_SESSION['update_check']);
                header('Location: /admin/updates', true, 303);
                return;
            } else {
                http_response_code(422);
                return;
            }
        }
        $job = $_SESSION['update_pending'] ?? null;
        if ($pending && ($job['started'] ?? time()) + 240 >= time()) {
            $notice = 'pending';
        } elseif (is_array($job)) {
            $notice = ($state['id'] ?? null) === $job['id'] && $state['state'] === 'applied'
                && $current === $state['version'] ? 'applied' : 'failed';
            unset($_SESSION['update_pending']);
        } elseif (isset($_SESSION['updated_to'])) {
            $notice = $current === $_SESSION['updated_to'] ? 'applied' : 'failed';
            unset($_SESSION['updated_to']);
        } elseif (($state['state'] ?? '') === 'failed' && $notice === '') {
            $notice = 'failed';
        }
        $release = null;
        $offerToken = null;
        if (!$pending) {
            $cached = $_SESSION['update_check'] ?? null;
            try {
                if (!is_array($cached) || ($cached['until'] ?? 0) <= time()) {
                    $cached = ['release'=>OfficialUpdateSource::latest(), 'until'=>time()+300];
                    $_SESSION['update_check'] = $cached;
                }
                $release = $cached['release'];
                if ($ready && self::newer($release['version'], $current)) {
                    // A second tab must not invalidate an identical, unexpired offer.
                    // POST consumes it under the session lock, even on a failed install.
                    $offer = $_SESSION['core_offer'] ?? null;
                    if (!is_array($offer) || !is_string($offer['token'] ?? null)
                        || ($offer['until'] ?? 0) <= time() || ($offer['from'] ?? null) !== $current
                        || ($offer['release'] ?? null) !== $release) {
                        $offer = ['token'=>bin2hex(random_bytes(24)), 'release'=>$release,
                            'until'=>time()+900, 'from'=>$current];
                        $_SESSION['core_offer'] = $offer;
                    }
                    $offerToken = $offer['token'];
                } else {
                    unset($_SESSION['core_offer']);
                }
            } catch (Throwable) {
                unset($_SESSION['core_offer'], $_SESSION['update_check']);
            }
        }
        $title = UiLocale::detect(null, (string)($owner['identity_locale'] ?? '')) === 'fa'
            ? 'به‌روزرسانی هسته' : 'Core updates';
        View::render('owner-updates', compact('title','current','release','notice','ready','managed','offerToken'));
    }

    private static function newer(string $version, string $current): bool
    {
        return preg_match('/^12\.0\.[1-9][0-9]{0,3}$/D', $version) === 1
            && version_compare($version, $current, '>');
    }

    private function apply(array $target, string $site): void
    {
        $staging = dirname($site) . '/.vazincms-stage-' . bin2hex(random_bytes(16));
        if (!mkdir($staging, 0700)) throw new RuntimeException('Staging unavailable');
        try {
            $release = OfficialUpdateSource::stage($target, $staging);
            ignore_user_abort(true);
            $receipt = StandaloneWebUpdate::apply($release, $site);
            $_SESSION['core_snapshot'] = (string) $receipt['snapshot'];
        } finally {
            // Only our random staging tree. Never traverse a symlink or remove a snapshot.
            try {
                if (is_dir($staging) && !is_link($staging)) {
                    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
                        $staging, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                    foreach ($files as $item) {
                        if ($item->isLink() || !$item->isDir()) @unlink($item->getPathname());
                        else @rmdir($item->getPathname());
                    }
                    @rmdir($staging);
                }
            } catch (Throwable) {
                error_log('[VazinCMS] Private staging cleanup incomplete');
            }
        }
    }
}
