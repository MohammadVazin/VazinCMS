<?php
declare(strict_types=1);

namespace VazinCMS\Controllers;

use InvalidArgumentException;
use Throwable;
use VazinCMS\{Access, Audit, Auth, Database, RoleManager, Security, SiteScopedRuntimePolicy, View};

final class UserManagementController
{
    public function index(): void
    {
        $pdo = Database::connection();
        if (SiteScopedRuntimePolicy::scopedMode($pdo)) {
            http_response_code(409);
            View::render('error', ['title' => 'مدیریت کاربران', 'message' => 'در حالت چندسایتی، عضویت کاربران از کنترل‌پلین مدیریت می‌شود.']);
            return;
        }
        $currentUser = Access::require('customers');
        RoleManager::ensureSchema($pdo);
        $roles = RoleManager::roles();
        $error = null;
        $message = isset($_GET['saved']) ? 'اطلاعات کاربر و نقش با موفقیت ذخیره شد.' : null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $action = (string) ($_POST['action'] ?? 'create');
            try {
                if ($action === 'create') {
                    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
                    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
                    $password = (string) ($_POST['password'] ?? '');
                    $edRole = strtolower(trim((string) ($_POST['editorial_role'] ?? 'subscriber')));
                    if ($edRole === 'owner') {
                        throw new InvalidArgumentException('ایجاد مالک دوم مجاز نیست.');
                    }
                    if (!isset($roles[$edRole])) {
                        throw new InvalidArgumentException('نقش کاربر معتبر نیست.');
                    }
                    if (($currentUser['role'] ?? '') !== 'owner' && $edRole === 'admin') {
                        throw new InvalidArgumentException('فقط مدیر ارشد اجازه تعریف مدیر سایت جدید را دارد.');
                    }
                    if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new InvalidArgumentException('نام و ایمیل معتبر الزامی است.');
                    }
                    if (strlen($password) < 12) {
                        throw new InvalidArgumentException('رمز عبور باید حداقل ۱۲ کاراکتر باشد.');
                    }
                    $baseDbRole = $roles[$edRole]['base_db_role'];
                    $stmt = $pdo->prepare("INSERT INTO users(name, email, password_hash, role, status) VALUES(:name, :email, :hash, :role, 'active')");
                    $stmt->execute([
                        'name' => $name,
                        'email' => $email,
                        'hash' => password_hash($password, PASSWORD_DEFAULT),
                        'role' => $baseDbRole,
                    ]);
                    $newId = (int) $pdo->lastInsertId();
                    RoleManager::saveProfile(
                        $pdo,
                        $newId,
                        $edRole,
                        (string) ($_POST['bio'] ?? ''),
                        (string) ($_POST['avatar_url'] ?? ''),
                        (string) ($_POST['website_url'] ?? '')
                    );
                    Audit::log('cms.user_created', 'کاربر جدید ایجاد شد', (int) $currentUser['id'], ['target_user_id' => $newId, 'role' => $edRole]);
                } elseif ($action === 'update_role') {
                    $targetId = (int) ($_POST['user_id'] ?? 0);
                    $edRole = strtolower(trim((string) ($_POST['editorial_role'] ?? 'subscriber')));
                    $newStatus = in_array(($_POST['status'] ?? 'active'), ['active', 'suspended'], true) ? (string) $_POST['status'] : 'active';
                    if ($targetId < 1 || !isset($roles[$edRole]) || $edRole === 'owner') {
                        throw new InvalidArgumentException('تغییر نقش درخواستی مجاز نیست.');
                    }
                    $chk = $pdo->prepare('SELECT role FROM users WHERE id = :id');
                    $chk->execute(['id' => $targetId]);
                    $existingBase = (string) ($chk->fetchColumn() ?: '');
                    if ($existingBase === 'owner') {
                        throw new InvalidArgumentException('نقش مدیر ارشد کل قابل تغییر نیست.');
                    }
                    if (($currentUser['role'] ?? '') !== 'owner' && ($existingBase === 'admin' || $edRole === 'admin')) {
                        throw new InvalidArgumentException('تغییر سطح دسترسی مدیران فقط توسط مالک اصلی مجاز است.');
                    }
                    $baseDbRole = $roles[$edRole]['base_db_role'];
                    $pdo->prepare('UPDATE users SET role = :role, status = :status, session_version = session_version + 1, updated_at = CURRENT_TIMESTAMP WHERE id = :id')->execute([
                        'role' => $baseDbRole,
                        'status' => $newStatus,
                        'id' => $targetId,
                    ]);
                    RoleManager::saveProfile($pdo, $targetId, $edRole, (string) ($_POST['bio'] ?? ''));
                    Audit::log('cms.user_role_updated', 'نقش یا وضعیت کاربر تغییر کرد', (int) $currentUser['id'], ['target_user_id' => $targetId, 'role' => $edRole, 'status' => $newStatus]);
                }
                header('Location: /admin/users?saved=1');
                return;
            } catch (Throwable $e) {
                $error = $e instanceof InvalidArgumentException ? $e->getMessage() : 'عملیات کاربر انجام نشد (ممکن است ایمیل تکراری باشد).';
            }
        }

        $q = trim((string) ($_GET['q'] ?? ''));
        $roleFilter = trim((string) ($_GET['role'] ?? ''));
        $rows = $pdo->query('SELECT u.id, u.name, u.email, u.role, u.status, u.created_at, p.editorial_role, p.bio FROM users u LEFT JOIN cms_user_profiles p ON p.user_id = u.id ORDER BY u.id DESC LIMIT 200')->fetchAll(\PDO::FETCH_ASSOC);
        $users = [];
        foreach ($rows as $r) {
            $eff = ($r['role'] === 'owner' || $r['role'] === 'admin')
                ? (string) $r['role']
                : ((string) ($r['editorial_role'] ?: ($r['role'] === 'support' ? 'support' : 'subscriber')));
            $r['effective_role'] = $eff;
            $r['role_label'] = $roles[$eff]['label'] ?? $eff;
            if ($q !== '' && !str_contains(mb_strtolower($r['name'] . ' ' . $r['email']), mb_strtolower($q))) {
                continue;
            }
            if ($roleFilter !== '' && $eff !== $roleFilter) {
                continue;
            }
            $users[] = $r;
        }

        $title = 'کاربران، نویسندگان و نقش‌ها';
        View::render('users', compact('currentUser', 'users', 'roles', 'q', 'roleFilter', 'error', 'message', 'title'));
    }
}
