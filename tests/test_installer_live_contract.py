from pathlib import Path
import re
import unittest


ROOT = Path(__file__).resolve().parents[1]


class InstallerLiveContractTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        cls.install = (ROOT / "deploy" / "install.sh").read_text(encoding="utf-8")
        cls.rollback = (ROOT / "deploy" / "rollback.sh").read_text(encoding="utf-8")

    def test_public_health_uses_exact_https_loopback_contract(self) -> None:
        for script in (self.install, self.rollback):
            self.assertIn('--resolve "$SITE_HOST:443:127.0.0.1"', script)
            self.assertIn('"https://$SITE_HOST/health"', script)
            self.assertNotIn("'http://127.0.0.1/health'", script)
            normalized = re.sub(r"\s+", "", script.replace("'", '"'))
            self.assertIn('value.get("service")=="VazinCMS"', normalized)
            self.assertIn('value.get("version")==os.environ["EXPECTED"]', normalized)

    def test_itgala_is_not_a_cms_release_target(self) -> None:
        for script in (self.install, self.rollback):
            self.assertNotIn('/var/www/vazin-sites/itgala-ru', script)
            self.assertNotIn('SITE_KEY=itgala-ru', script)
            self.assertNotIn('SITE_HOST=itgala.ru', script)

    def test_managed_install_is_disabled_before_any_mutation(self) -> None:
        refusal = self.install.index('Managed upgrades are disabled.')
        self.assertIn('if [[ $RECOVER_ONLY -ne 1 ]]', self.install[:refusal])
        self.assertLess(refusal, self.install.index('exec 9<'))
        for operation in [' swap ', 'rsync ', 'scripts/migrate.php', 'pg_dump', 'install -m']:
            self.assertNotIn(operation, self.install)

    def test_existing_managed_recovery_validates_before_service_change(self) -> None:
        validation = self.install.index("helper['load_marker'](state, target, old, new)")
        stop = self.install.index('systemctl stop nginx')
        recovery = self.install.index('recover "$STATE_ROOT" "$SITE_ROOT" "$OLD_VERSION" "$NEW_VERSION"')
        self.assertLess(validation, stop)
        self.assertLess(stop, recovery)
        self.assertLess(recovery, self.install.index('health "$OLD_VERSION"'))
        self.assertNotIn('NEW_VERSION=', self.install)

    def test_migration_files_never_mark_a_different_version(self) -> None:
        pattern = re.compile(
            r"schema_migrations\s*\(\s*version\s*\)\s*VALUES\s*\(\s*'([^']+)'",
            re.IGNORECASE,
        )
        migrations = sorted((ROOT / "database" / "migrations").glob("*.sql"))
        self.assertTrue(migrations)
        for migration in migrations:
            expected = migration.name.split("-", 1)[0]
            markers = pattern.findall(migration.read_text(encoding="utf-8"))
            with self.subTest(migration=migration.name):
                self.assertTrue(
                    all(marker == expected for marker in markers),
                    f"{migration.name} marks {markers} instead of {expected}",
                )


if __name__ == "__main__":
    unittest.main()
