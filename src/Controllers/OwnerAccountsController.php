<?php
declare(strict_types=1);
namespace VazinCMS\Controllers;

use InvalidArgumentException;
use PDO;
use Throwable;
use VazinCMS\{Audit, Auth, Database, DatabaseTransaction, RoleManager, Security, SiteContext,
    SiteScopeMode, SiteScopedAdminSessionBinding, UiLocale, VazinIdSettings, View};

/** Global logins are manageable here only on a verified standalone site. */
final class OwnerAccountsController
{
    private const PAGE_SIZE = 25;

    public function users(): void { $this->handle('users', 'create'); }
    public function roles(): void { $this->handle('roles', 'access'); }
    public function profile(): void { $this->handle('profile', 'profile'); }

    private function handle(string $section, string $action): void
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

        $page = max(1, min(1000000, (int) ($_GET['p'] ?? 1)));
        $error = null;
        $saved = ($_SESSION['owner_saved'] ?? '') === $section;
        unset($_SESSION['owner_saved']);
        $local = !VazinIdSettings::required();
        if ($method === 'POST') {
            try {
                Security::verifyCsrfToken($this->field('_csrf'));
            } catch (Throwable) {
                http_response_code(419);
                return;
            }
            try {
                if ($this->field('action') !== $action) {
                    throw new InvalidArgumentException('invalid');
                }
                DatabaseTransaction::immediate($db, function () use ($db, $site, $owner, $action): void {
                    $this->authorize($db, $site, $owner);
                    $target = match ($action) {
                        'create' => $this->create($db, $site),
                        'access' => $this->access($db, $site, $owner),
                        'profile' => $this->editProfile($db, $owner),
                    };
                    Audit::log('cms.owner.' . $action, 'Site account updated', $owner,
                        ['site_id' => $site, 'target_user_id' => $target]);
                });
                $_SESSION['owner_saved'] = $section;
                header('Location: /admin/' . $section . ($page > 1 && $section === 'roles' ? '?p=' . $page : ''), true, 303);
                return;
            } catch (InvalidArgumentException $exception) {
                http_response_code(422);
                $error = $exception->getMessage() === 'duplicate' ? 'duplicate' : 'invalid';
            } catch (Throwable) {
                http_response_code(409);
                $error = 'failed';
            }
        }

        $members = [];
        $more = false;
        $profile = [];
        if ($section === 'profile') {
            $profile = RoleManager::profile($db, $owner);
        } else {
            $sql = "SELECT u.id, u.name, u.email, u.role, u.status, u.session_version, m.site_role,
                    CASE WHEN u.role=m.site_role AND u.role IN ('admin','support')
                         AND u.status IN ('active','suspended') AND m.permissions_json='[]'
                         AND NOT EXISTS (SELECT 1 FROM cms_sites WHERE owner_user_id=u.id)
                         AND NOT EXISTS (SELECT 1 FROM staff_permissions WHERE user_id=u.id)
                         THEN 1 ELSE 0 END AS editable
                    FROM cms_site_memberships m JOIN users u ON u.id=m.user_id
                    WHERE m.site_id=:site ORDER BY u.id DESC LIMIT :limit OFFSET :offset";
            $query = $db->prepare($sql);
            $query->bindValue('site', $site, PDO::PARAM_INT);
            $query->bindValue('limit', self::PAGE_SIZE + 1, PDO::PARAM_INT);
            $query->bindValue('offset', ($page - 1) * self::PAGE_SIZE, PDO::PARAM_INT);
            $query->execute();
            $members = $query->fetchAll(PDO::FETCH_ASSOC);
            $more = count($members) > self::PAGE_SIZE;
            if ($more) {
                array_pop($members);
            }
        }
        $locale = UiLocale::detect(null, (string) ($actor['identity_locale'] ?? ''));
        $title = match ($section) {
            'users' => ['fa' => 'کاربران سایت', 'ru' => 'Пользователи', 'ar' => 'مستخدمو الموقع'][$locale] ?? 'Site users',
            'roles' => ['fa' => 'نقش‌ها و دسترسی', 'ru' => 'Роли и доступ', 'ar' => 'الأدوار والوصول'][$locale] ?? 'Roles and access',
            'profile' => ['fa' => 'نمایه من', 'ru' => 'Мой профиль', 'ar' => 'ملفي الشخصي'][$locale] ?? 'My profile',
        };
        View::render('owner-accounts', compact('title', 'section', 'members', 'more', 'page', 'profile', 'actor', 'local', 'saved', 'error'));
    }

    private function authorize(PDO $db, int $site, int $owner): void
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite' || !SiteScopeMode::active($db)) {
            throw new \RuntimeException('Standalone site required.');
        }
        $check = $db->prepare("SELECT 1 FROM cms_site_memberships m JOIN users u ON u.id=m.user_id
            WHERE m.site_id=:site AND u.id=:owner AND u.role='owner' AND m.site_role='owner'
              AND u.status='active' AND (SELECT COUNT(*) FROM cms_sites)=1");
        $check->execute(['site' => $site, 'owner' => $owner]);
        if (!$check->fetchColumn()) {
            throw new \RuntimeException('Owner membership required.');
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

    private function name(): string
    {
        $name = trim($this->field('name'));
        if (!mb_check_encoding($name, 'UTF-8') || mb_strlen($name) < 2 || mb_strlen($name) > 120
            || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            throw new InvalidArgumentException('invalid');
        }
        return $name;
    }

    private function role(): string
    {
        // The site session guard currently admits these two staff roles and the owner.
        $role = $this->field('role');
        if (!in_array($role, ['admin', 'support'], true)) {
            throw new InvalidArgumentException('invalid');
        }
        return $role;
    }

    private function create(PDO $db, int $site): int
    {
        $name = $this->name();
        $role = $this->role();
        $email = strtolower(trim($this->field('email')));
        $password = $this->field('password');
        if (VazinIdSettings::required() || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
            || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new InvalidArgumentException('invalid');
        }
        $check = $db->prepare('SELECT 1 FROM users WHERE lower(email)=:email');
        $check->execute(['email' => $email]);
        if ($check->fetchColumn()) {
            throw new InvalidArgumentException('duplicate');
        }
        $db->prepare("INSERT INTO users(name,email,password_hash,role,status)
                      VALUES(:name,:email,:hash,:role,'active')")
            ->execute(compact('name', 'email', 'role') + ['hash' => password_hash($password, PASSWORD_DEFAULT)]);
        $id = (int) $db->lastInsertId();
        $db->prepare('INSERT INTO cms_site_memberships(site_id,user_id,site_role) VALUES(:site,:id,:role)')
            ->execute(compact('site', 'id', 'role'));
        return $id;
    }

    private function access(PDO $db, int $site, int $owner): int
    {
        $id = filter_var($this->field('user_id'), FILTER_VALIDATE_INT);
        $role = $this->role();
        $status = $this->field('status');
        if (!$id || $id < 1 || $id === $owner || !in_array($status, ['active', 'suspended'], true)) {
            throw new InvalidArgumentException('invalid');
        }
        $query = $db->prepare("SELECT u.role,u.status,u.session_version FROM users u
            JOIN cms_site_memberships m ON m.user_id=u.id AND m.site_id=:site
            WHERE u.id=:id AND u.role=m.site_role AND u.role IN ('admin','support')
              AND u.status IN ('active','suspended') AND m.permissions_json='[]'
              AND NOT EXISTS (SELECT 1 FROM cms_sites WHERE owner_user_id=u.id)
              AND NOT EXISTS (SELECT 1 FROM staff_permissions WHERE user_id=u.id)");
        $query->execute(compact('site', 'id'));
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row || $this->field('version') !== (string) $row['session_version']) {
            throw new InvalidArgumentException('invalid');
        }
        if ($role === $row['role'] && $status === $row['status']) {
            return $id;
        }
        $db->prepare('UPDATE users SET role=:role,status=:status,session_version=session_version+1,
                      updated_at=CURRENT_TIMESTAMP WHERE id=:id')->execute(compact('role', 'status', 'id'));
        $db->prepare('UPDATE cms_site_memberships SET site_role=:role WHERE site_id=:site AND user_id=:id')
            ->execute(compact('role', 'site', 'id'));
        $profile = RoleManager::profile($db, $id);
        RoleManager::saveProfile($db, $id, $role, $profile['bio'], $profile['avatar_url'], $profile['website_url']);
        $db->prepare('UPDATE cms_site_admin_sessions SET revoked_at=CURRENT_TIMESTAMP
                      WHERE user_id=:id AND site_id=:site AND revoked_at IS NULL')->execute(compact('id', 'site'));
        $db->prepare('UPDATE active_sessions SET revoked_at=CURRENT_TIMESTAMP
                      WHERE user_id=:id AND revoked_at IS NULL')->execute(compact('id'));
        return $id;
    }

    private function editProfile(PDO $db, int $owner): int
    {
        $name = $this->name();
        $bio = trim($this->field('bio'));
        if (!mb_check_encoding($bio, 'UTF-8') || mb_strlen($bio) > 1000) {
            throw new InvalidArgumentException('invalid');
        }
        $db->prepare('UPDATE users SET name=:name,updated_at=CURRENT_TIMESTAMP WHERE id=:owner')
            ->execute(compact('name', 'owner'));
        $profile = RoleManager::profile($db, $owner);
        RoleManager::saveProfile($db, $owner, $profile['editorial_role'] ?: 'subscriber', $bio,
            $profile['avatar_url'], $profile['website_url']);
        return $owner;
    }
}
