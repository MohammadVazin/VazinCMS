<?php
declare(strict_types=1);

namespace VazinCMS;

use PDO;
use RuntimeException;
use Throwable;

final class InstallationDatabase
{
    /** Initialize the schema and the first owner as one database transaction. */
    public static function initialize(string $name, string $email, string $password, ?array $site = null): string
    {
        $pdo = Database::connection();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Unsupported database driver: ' . $driver);
        }

        $schema = dirname(__DIR__) . '/database/' . ($driver === 'sqlite' ? 'schema-sqlite.sql' : 'schema.sql');
        $migrationSuffix = $driver === 'sqlite' ? 'sqlite' : 'pgsql';
        $initialVersionSql = $driver === 'sqlite'
            ? "INSERT OR IGNORE INTO schema_migrations(version) VALUES('0.1.0')"
            : "INSERT INTO schema_migrations(version) VALUES('0.1.0') ON CONFLICT(version) DO NOTHING";

        $pdo->beginTransaction();
        try {
            $pdo->exec((string) file_get_contents($schema));

            $owner = $pdo->prepare(
                "INSERT INTO users(name,email,password_hash,role,status) VALUES(:name,:email,:password,'owner','active')"
                . ($driver === 'pgsql' ? ' RETURNING id' : '')
            );
            $owner->execute([
                'name' => $name,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $ownerId = (int) ($driver === 'pgsql' ? $owner->fetchColumn() : $pdo->lastInsertId());
            $owner->closeCursor();

            $pdo->exec($initialVersionSql);

            $files = glob(dirname(__DIR__) . '/database/migrations/*-' . $migrationSuffix . '.sql') ?: [];
            usort(
                $files,
                static fn(string $a, string $b): int => version_compare(
                    explode('-', basename($a))[0],
                    explode('-', basename($b))[0]
                )
            );

            $preTenantSynced = false;
            foreach ($files as $file) {
                $version = explode('-', basename($file))[0];
                if (!$preTenantSynced && version_compare($version, '10.31.0', '>=')) {
                    ExtensionManager::reset();
                    ExtensionManager::synchronize(true);
                    $preTenantSynced = true;
                }
                $check = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE version=:version');
                $check->execute(['version' => $version]);
                if (!$check->fetchColumn()) {
                    $pdo->exec((string) file_get_contents($file));
                    $mark = $pdo->prepare($driver === 'sqlite'
                        ? 'INSERT OR IGNORE INTO schema_migrations(version) VALUES(:version)'
                        : 'INSERT INTO schema_migrations(version) VALUES(:version) ON CONFLICT(version) DO NOTHING');
                    $mark->execute(['version' => $version]);
                }
            }
            if (!$preTenantSynced) {
                ExtensionManager::reset();
                ExtensionManager::synchronize(true);
            }

            if ($site !== null) {
                $host = strtolower((string) $site['host']);
                $locale = $site['locale'];
                $siteName = $site['name'];
                $pdo->prepare("UPDATE cms_sites SET name = :name, default_locale = :locale WHERE id = 1")
                    ->execute(['name' => $siteName, 'locale' => $locale]);
                $pdo->prepare("INSERT INTO cms_site_domains(site_id, domain, is_primary, verified_at)
                    VALUES (1, :host, 1, CURRENT_TIMESTAMP)")->execute(['host' => $host]);
                $pdo->prepare("INSERT INTO cms_site_memberships(site_id, user_id, site_role)
                    VALUES (1, :owner, 'owner')")->execute(['owner' => $ownerId]);
                (new SiteScopedContentWriter($pdo, 1))->saveSettings($ownerId, [
                    'site_name' => $siteName,
                    'default_locale' => $locale,
                    'enabled_locales' => json_encode([$locale], JSON_THROW_ON_ERROR),
                ]);
                $pdo->prepare("INSERT INTO cms_pages(site_id, locale, slug, title, body, content_type, status,
                    editorial_state, is_home, author_id, published_at)
                    VALUES (1, :locale, 'home', :title, '', 'page', 'published', 'published', 1, :owner, CURRENT_TIMESTAMP)")
                    ->execute(['locale' => $locale, 'title' => $siteName, 'owner' => $ownerId]);
            }

            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        return $driver;
    }
}
