<?php
declare(strict_types=1);

namespace VazinCMS;

use PDO;
use RuntimeException;

/** Persist already validated, versioned appearance state inside its caller's transaction. */
final class SiteAppearanceSettings
{
    public static function write(PDO $pdo, ?int $siteId, string $key, string $json): void
    {
        $params = ['key' => $key, 'value' => $json];
        if ($siteId !== null) {
            $params['site'] = $siteId;
            $target = SiteUniqueKeys::target($pdo, 'cms_settings', 'setting_key');
            $sql = 'INSERT INTO cms_settings(site_id,setting_key,setting_value) VALUES(:site,:key,:value)
                    ON CONFLICT' . $target . ' DO UPDATE SET setting_value=excluded.setting_value,
                    updated_at=CURRENT_TIMESTAMP WHERE cms_settings.site_id=excluded.site_id';
        } else {
            // Callers verify the single-site constraint before using the legacy schema.
            $sql = 'INSERT INTO cms_settings(setting_key,setting_value) VALUES(:key,:value)
                    ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value,updated_at=CURRENT_TIMESTAMP';
        }
        $query = $pdo->prepare($sql);
        $query->execute($params);
        if ($query->rowCount() !== 1) {
            throw new RuntimeException('tenant_setting_conflict');
        }
    }
}
