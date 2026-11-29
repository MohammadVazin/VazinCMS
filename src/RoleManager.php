<?php
declare(strict_types=1);

namespace VazinCMS;

use InvalidArgumentException;
use PDO;

final class RoleManager
{
    /** @var array<int,bool> */
    private static array $initialized = [];

    /**
     * WordPress-grade + Enterprise role hierarchy.
     *
     * @return array<string,array{label:string,base_db_role:string,description:string,capabilities:list<string>}>
     */
    public static function roles(): array
    {
        return [
            'owner' => [
                'label' => 'مدیر ارشد کل (Super Admin / Owner)',
                'base_db_role' => 'owner',
                'description' => 'دسترسی کامل به هسته، افزونه‌ها، قالب‌ها، بکاپ، امنیت و کاربران.',
                'capabilities' => ['*'],
            ],
            'admin' => [
                'label' => 'مدیر سایت (Administrator)',
                'base_db_role' => 'admin',
                'description' => 'مدیریت کامل محتوا، فروشگاه، آموزشگاه، منوها، سئو، کاربران و تنظیمات.',
                'capabilities' => ['manage_options', 'manage_users', 'edit_others_posts', 'publish_posts', 'edit_pages', 'manage_categories', 'moderate_comments', 'upload_files', 'manage_commerce', 'manage_lms'],
            ],
            'editor' => [
                'label' => 'سردبیر (Editor)',
                'base_db_role' => 'support',
                'description' => 'ویرایش، زمان‌بندی و انتشار تمام نوشته‌ها و برگه‌های همه نویسندگان + مدیریت دسته‌بندی‌ها و دیدگاه‌ها.',
                'capabilities' => ['edit_others_posts', 'publish_posts', 'edit_pages', 'manage_categories', 'moderate_comments', 'upload_files'],
            ],
            'author' => [
                'label' => 'نویسنده (Author)',
                'base_db_role' => 'support',
                'description' => 'نگارش، ویرایش و انتشار نوشته‌های خود و بارگذاری فایل در کتابخانه رسانه.',
                'capabilities' => ['publish_posts', 'edit_own_posts', 'upload_files'],
            ],
            'contributor' => [
                'label' => 'مشارکت‌کننده (Contributor)',
                'base_db_role' => 'support',
                'description' => 'نگارش پیش‌نویس نوشته و ارسال برای بازبینی سردبیر (بدون مجوز انتشار مستقیم).',
                'capabilities' => ['edit_own_posts'],
            ],
            'support' => [
                'label' => 'کارشناس پشتیبانی و عملیات (Support)',
                'base_db_role' => 'support',
                'description' => 'پاسخ‌گویی به فرم‌ها، تیکت‌ها، نوبت‌ها و بررسی دیدگاه‌ها.',
                'capabilities' => ['moderate_comments', 'manage_support'],
            ],
            'subscriber' => [
                'label' => 'مشترک / مشتری سایت (Subscriber / Customer)',
                'base_db_role' => 'client',
                'description' => 'حساب کاربری عمومی برای خرید از فروشگاه، ثبت‌نام در دوره‌ها و اشتراک ویژه.',
                'capabilities' => ['read'],
            ],
        ];
    }

    public static function ensureSchema(PDO $pdo): void
    {
        $hash = spl_object_id($pdo);
        if (isset(self::$initialized[$hash])) {
            return;
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS cms_user_profiles (
            user_id INTEGER PRIMARY KEY,
            editorial_role VARCHAR(30) NOT NULL DEFAULT 'subscriber',
            bio TEXT NOT NULL DEFAULT '',
            avatar_url VARCHAR(500) NOT NULL DEFAULT '',
            website_url VARCHAR(500) NOT NULL DEFAULT '',
            updated_at VARCHAR(40) NOT NULL DEFAULT ''
        )");
        self::$initialized[$hash] = true;
    }

    /**
     * @param array<string,mixed> $user
     */
    public static function effectiveRole(PDO $pdo, array $user): string
    {
        $baseRole = (string) ($user['role'] ?? 'client');
        if ($baseRole === 'owner' || $baseRole === 'admin') {
            return $baseRole;
        }
        self::ensureSchema($pdo);
        $uid = (int) ($user['id'] ?? 0);
        if ($uid > 0) {
            $stmt = $pdo->prepare('SELECT editorial_role FROM cms_user_profiles WHERE user_id = :uid LIMIT 1');
            $stmt->execute(['uid' => $uid]);
            $ed = (string) ($stmt->fetchColumn() ?: '');
            if ($ed !== '' && isset(self::roles()[$ed])) {
                return $ed;
            }
        }
        return $baseRole === 'support' ? 'support' : 'subscriber';
    }

    /**
     * @param array<string,mixed> $user
     */
    public static function can(PDO $pdo, array $user, string $capability): bool
    {
        $role = self::effectiveRole($pdo, $user);
        $defs = self::roles();
        if (!isset($defs[$role])) {
            return false;
        }
        $caps = $defs[$role]['capabilities'];
        return in_array('*', $caps, true) || in_array($capability, $caps, true);
    }

    /**
     * @return array{editorial_role:string,bio:string,avatar_url:string,website_url:string}
     */
    public static function profile(PDO $pdo, int $userId): array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT * FROM cms_user_profiles WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['editorial_role' => '', 'bio' => '', 'avatar_url' => '', 'website_url' => ''];
        }
        return [
            'editorial_role' => (string) ($row['editorial_role'] ?? ''),
            'bio' => (string) ($row['bio'] ?? ''),
            'avatar_url' => (string) ($row['avatar_url'] ?? ''),
            'website_url' => (string) ($row['website_url'] ?? ''),
        ];
    }

    public static function saveProfile(PDO $pdo, int $userId, string $editorialRole, string $bio = '', string $avatarUrl = '', string $websiteUrl = ''): void
    {
        self::ensureSchema($pdo);
        if (!isset(self::roles()[$editorialRole])) {
            throw new InvalidArgumentException('نقش انتخاب‌شده معتبر نیست.');
        }
        $chk = $pdo->prepare('SELECT user_id FROM cms_user_profiles WHERE user_id = :uid');
        $chk->execute(['uid' => $userId]);
        if ($chk->fetchColumn()) {
            $pdo->prepare('UPDATE cms_user_profiles SET editorial_role=:r, bio=:b, avatar_url=:a, website_url=:w, updated_at=:now WHERE user_id=:uid')->execute([
                'r' => $editorialRole,
                'b' => mb_substr(trim($bio), 0, 1000),
                'a' => mb_substr(trim($avatarUrl), 0, 500),
                'w' => mb_substr(trim($websiteUrl), 0, 500),
                'now' => gmdate('Y-m-d H:i:s'),
                'uid' => $userId,
            ]);
            return;
        }
        $pdo->prepare('INSERT INTO cms_user_profiles(user_id, editorial_role, bio, avatar_url, website_url, updated_at) VALUES(:uid, :r, :b, :a, :w, :now)')->execute([
            'uid' => $userId,
            'r' => $editorialRole,
            'b' => mb_substr(trim($bio), 0, 1000),
            'a' => mb_substr(trim($avatarUrl), 0, 500),
            'w' => mb_substr(trim($websiteUrl), 0, 500),
            'now' => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
