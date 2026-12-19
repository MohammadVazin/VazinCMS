<?php
declare(strict_types=1);
namespace VazinCMS\Controllers;

use InvalidArgumentException;
use PDO;
use Throwable;
use VazinCMS\{Audit, Auth, Database, DatabaseTransaction, DeliveryPolicy, Security, SiteContext,
    SiteScopedAdminSessionBinding, SiteScopedAdminSurfaceGate, UiLocale, View, Webhook};

/** Standalone destinations for explicitly requested synthetic tests only. */
final class OwnerWebhooksController
{
    public function handle(): void
    {
        $actor = Auth::requireUser(['owner']);
        $owner = (int) $actor['id'];
        $site = SiteContext::id();
        $db = Database::connection();
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        header('Cache-Control: no-store');
        if (!in_array($method, ['GET', 'POST'], true)) {
            http_response_code(405);
            header('Allow: GET, POST');
            return;
        }
        try {
            $this->authorize($db, $site, $owner);
        } catch (Throwable) {
            http_response_code(403);
            return;
        }
        $enabled = DeliveryPolicy::externalEnabled();
        $error = null;
        $saved = $_SESSION['webhook_action'] ?? '';
        unset($_SESSION['webhook_action']);
        if ($method === 'POST') {
            try {
                Security::verifyCsrfToken($this->field('_csrf'));
            } catch (Throwable) {
                http_response_code(419);
                return;
            }
        }
        // Existing global endpoints have no trustworthy site identity. Never adopt them.
        $db->exec('CREATE TABLE IF NOT EXISTS cms_owner_webhook_targets (
            endpoint_id INTEGER PRIMARY KEY REFERENCES webhook_endpoints(id) ON DELETE CASCADE,
            site_id INTEGER NOT NULL REFERENCES cms_sites(id) ON DELETE RESTRICT
        )');
        if ($method === 'POST') {
            $action = $this->field('action');
            try {
                DatabaseTransaction::immediate($db, function () use ($db, $site, $owner, $action): void {
                    $this->authorize($db, $site, $owner);
                    $id = $action === 'create' ? $this->create($db, $site, $owner)
                        : $this->change($db, $site, $action);
                    Audit::log('cms.webhook.' . $action, 'Webhook configuration updated', $owner,
                        ['site_id' => $site, 'endpoint_id' => $id]);
                });
                $_SESSION['webhook_action'] = $action;
                header('Location: /admin/webhooks', true, 303);
                return;
            } catch (InvalidArgumentException $exception) {
                http_response_code(422);
                $error = 'invalid';
            } catch (Throwable) {
                http_response_code(409);
                $error = 'failed';
            }
        }
        $list = $db->prepare("SELECT e.id,e.name,e.url,e.is_active,
            (SELECT status FROM webhook_deliveries d WHERE d.endpoint_id=e.id ORDER BY d.id DESC LIMIT 1) AS last_status
            FROM webhook_endpoints e JOIN cms_owner_webhook_targets m ON m.endpoint_id=e.id
            WHERE m.site_id=:site ORDER BY e.id DESC");
        $list->execute(['site' => $site]);
        $endpoints = $list->fetchAll(PDO::FETCH_ASSOC);
        $locale = UiLocale::detect(null, (string) ($actor['identity_locale'] ?? ''));
        $title = ['fa' => 'وب‌هوک‌ها', 'ar' => 'خطافات الويب', 'ru' => 'Вебхуки'][$locale] ?? 'Webhooks';
        View::render('owner-webhooks', compact('title', 'enabled', 'error', 'saved', 'endpoints'));
    }

    private function authorize(PDO $db, int $site, int $owner): void
    {
        if (!SiteScopedAdminSurfaceGate::standaloneOwner($db, $site, $owner)) {
            throw new \RuntimeException('Standalone owner required.');
        }
        SiteScopedAdminSessionBinding::assertActive(
            $db, $site, $owner, session_id(), (string) ($_SERVER['HTTP_HOST'] ?? ''),
            (string) ($_SESSION['auth_provider'] ?? ''), (int) ($_SESSION['session_version'] ?? 0)
        );
    }

    private function field(string $key): string
    {
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    }

    private function validateTarget(string $url): void
    {
        if (strlen(trim((string) getenv('APP_KEY'))) < 32) {
            throw new \RuntimeException('Encryption key unavailable.');
        }
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || strlen($url) > 1024 || !$parts
            || ($parts['port'] ?? 443) !== 443 || isset($parts['query']) || isset($parts['fragment'])
            || str_contains($url, '\\')) {
            throw new InvalidArgumentException('Invalid URL.');
        }
        try {
            Webhook::validateUrl($url);
        } catch (\RuntimeException) {
            throw new InvalidArgumentException('Invalid destination.');
        }
    }

    private function create(PDO $db, int $site, int $owner): int
    {
        $name = trim($this->field('name'));
        $url = trim($this->field('url'));
        $secret = $this->field('secret');
        if (mb_strlen($name) < 3 || mb_strlen($name) > 100 || !mb_check_encoding($name, 'UTF-8')
            || !preg_match('/^[A-Za-z0-9._~-]{32,128}$/D', $secret)) {
            throw new InvalidArgumentException('Invalid input.');
        }
        $this->validateTarget($url);
        $db->prepare('INSERT INTO webhook_endpoints(name,url,secret_hash,secret_encrypted,events,is_active,created_by)
                      VALUES(:name,:url,:hash,:sealed,:events,0,:owner)')->execute([
            'name' => $name, 'url' => $url, 'hash' => hash('sha256', $secret),
            'sealed' => Webhook::protect($secret), 'events' => '["webhook.test"]', 'owner' => $owner,
        ]);
        $id = (int) $db->lastInsertId();
        $db->prepare('INSERT INTO cms_owner_webhook_targets(endpoint_id,site_id) VALUES(:id,:site)')
            ->execute(compact('id', 'site'));
        return $id;
    }

    private function change(PDO $db, int $site, string $action): int
    {
        $id = filter_var($this->field('id'), FILTER_VALIDATE_INT);
        if (!$id || $id < 1 || !in_array($action, ['enable', 'disable', 'delete', 'test'], true)) {
            throw new InvalidArgumentException('Invalid action.');
        }
        $query = $db->prepare('SELECT e.url,e.is_active,e.secret_encrypted,e.secret_hash,e.events
            FROM webhook_endpoints e JOIN cms_owner_webhook_targets m ON m.endpoint_id=e.id
            WHERE m.site_id=:site AND e.id=:id');
        $query->execute(compact('site', 'id'));
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new InvalidArgumentException('Unknown endpoint.');
        }
        $active = (int) $row['is_active'] === 1;
        if ($action === 'delete') {
            if ($active || $this->field('confirm') !== '1') {
                throw new InvalidArgumentException('Disable and confirm before deleting.');
            }
            $db->prepare('DELETE FROM webhook_endpoints WHERE id=:id AND is_active=0')->execute(['id' => $id]);
            return $id;
        }
        if ($action === 'disable') {
            $db->prepare("UPDATE webhook_deliveries SET status='cancelled',updated_at=CURRENT_TIMESTAMP
                          WHERE endpoint_id=:id AND status IN ('pending','failed')")->execute(['id' => $id]);
        } else {
            DeliveryPolicy::assertExternalEnabled();
            $this->validateTarget($row['url']);
            if (json_decode($row['events'], true) !== ['webhook.test']
                || !hash_equals($row['secret_hash'], hash('sha256', Webhook::reveal($row['secret_encrypted'])))) {
                throw new \RuntimeException('Invalid endpoint configuration.');
            }
            if ($action === 'test') {
                if (!$active || $this->field('consent') !== '1') {
                    throw new InvalidArgumentException('Confirm test before queueing.');
                }
                if (Webhook::enqueue('webhook.test', ['message' => 'VazinCMS test'], $id) !== 1) {
                    throw new \RuntimeException('No test queued.');
                }
                return $id;
            }
        }
        $db->prepare('UPDATE webhook_endpoints SET is_active=:active,updated_at=CURRENT_TIMESTAMP WHERE id=:id')
            ->execute(['active' => (int) ($action === 'enable'), 'id' => $id]);
        return $id;
    }
}
