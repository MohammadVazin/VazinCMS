<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$manifest = json_decode((string) file_get_contents($root . '/vazin-package.json'), true, 32, JSON_THROW_ON_ERROR);
$expectedKeys = [
    'schema','product','type','version','minimum_php','entrypoint','upgrade_only','supports_fresh_install',
    'managed_site_upgrade_contract','supports_preview','supports_rollback','compatible_targets',
    'minimum_vazin_online','minimum_current_version','supported_current_versions','supported_current_manifests','release_channel',
    'risk_level','connector_version','requires','optional_integrations','release_notes',
];
sort($expectedKeys);
$actualKeys = array_keys($manifest);
sort($actualKeys);
$check($actualKeys === $expectedKeys, 'Package manifest keys are not exact.');
$check(($manifest['version'] ?? null) === '12.0.7', 'Manifest version must be 12.0.7.');
$check(($manifest['entrypoint'] ?? null) === 'deploy/install.sh', 'Entrypoint is not selected.');
$check(($manifest['supports_fresh_install'] ?? null) === true, 'v12 must support standalone fresh install.');
$check(($manifest['managed_site_upgrade_contract'] ?? null) === 'disabled', 'Managed upgrades must be disabled.');
$check($manifest['compatible_targets'] === ['standalone'], 'Only standalone sites are supported.');
$check($manifest['minimum_current_version'] === '12.0.4'
    && $manifest['supported_current_versions'] === ['12.0.4', '12.0.5', '12.0.6'], 'Unsupported upgrade route advertised.');

$installer = (string) file_get_contents($root . '/deploy/install.sh');
foreach ([
    '--standalone', '--standalone-upgrade', 'Managed upgrades are disabled.',
    '--site-root', '--recover-only', 'load_marker', 'recover "$STATE_ROOT"',
] as $needle) {
    $check(str_contains($installer, $needle), 'Missing installer boundary: ' . $needle);
}
foreach ([' swap ', 'scripts/migrate.php', 'runtime-prepared', 'runtime-bind', 'pg_dump'] as $forbidden) {
    $check(!str_contains($installer, $forbidden), 'Managed deployment is disabled: ' . $forbidden);
}
require $root . '/deploy/StandaloneUpgrade.php';
$check(\VazinCMS\Deploy\StandaloneUpgrade::VERSION === $manifest['version']
    && \VazinCMS\Deploy\StandaloneUpgrade::SOURCES === $manifest['supported_current_manifests']
    && array_keys($manifest['supported_current_manifests']) === $manifest['supported_current_versions'],
    'Standalone release pair mismatch.');

$helper = (string) file_get_contents($root . '/deploy/atomic_release.py');
$check(str_contains($helper, 'existing external runtime bindings are not exact before code swap'), 'Existing-runtime atomic swap guard is missing.');
$check(str_contains($helper, 'elif runtime["mode"]=="existing"'), 'Existing-runtime swap branch is missing.');
$rollback = (string) file_get_contents($root . '/deploy/rollback.sh');
$check(str_contains($rollback, 'External runtime and schema remain preserved.'), 'Rollback contract is not explicit.');
$check(!str_contains($rollback, 'hydrate_old_slot'), 'Rollback must not hydrate legacy runtime.');

echo "Standalone release and managed recovery boundaries: OK\n";
