# Standalone backup, upgrade and recovery

This procedure covers the official **12.0.4, 12.0.5 or 12.0.6 → 12.0.7** ZIPs on a single standalone site using the default local SQLite database. It leaves the database schema unchanged. Fresh installation remains available through the [installer](../README.md). Managed deployments and external databases need their original deployment tools.

## Dashboard updates from 12.0.6

From 12.0.6, use [Dashboard → Core updates](DASHBOARD-UPDATES.md) on eligible Linux installations to install 12.0.7. For 12.0.4 or 12.0.5, use the offline procedure below. The PHP worker needs permission to write a private directory beside the installation. External storage, modified core files, custom database locations and managed deployments are excluded. The candidate must list the installed version and pin its exact published manifest in `supported_current_manifests`. Its database schema, migration files and bundled extensions must match the installed release.

Stop scheduled jobs and external writers before starting. If another request or database writer is active, wait for it to finish before retrying. Keep the snapshot ID and an independent external backup. The update uses a verified staged directory and retains the old directory as a full snapshot. If the switch is interrupted, keep the site offline and use the recovery instructions below.

## Before replacing a site

1. Download the 12.0.7 ZIP and compare its SHA-256 with the published checksum before running any scripts. The internal manifest detects incomplete extraction and modified files. It does not authenticate whoever supplied the ZIP.
2. Extract into a clean private folder alongside the installed site. Keep both that folder and the site's parent outside the web root. Only the installed site's `public/` directory should be exposed. Use the site owner's account. The installed directory must contain the original distribution plus `.env`, `storage/` and `public/uploads/`. The updater rejects local core edits, extra files outside those runtime paths, links, nonstandard storage settings and SQLite sidecars.
3. Allow at least one full additional site copy for each operation, plus room for earlier snapshots. Back up the entire site to another protected device. Test restoring that copy independently. Local snapshots on the same disk cannot cover disk loss.
4. Run the preview from the clean **12.0.7** folder, replacing the example site path. PHP CLI needs PDO SQLite and the extensions required by the standalone installer.

```sh
php scripts/standalone-upgrade.php --site=/srv/my-site --action=check
```

## Backup and upgrade

Stop web traffic, PHP workers, scheduled jobs and all other writers for this site. The `--offline` flag confirms that **you have already done this**. It does not stop any service. Keep the site offline through verification. Use the first command for an independent backup on any supported version. The second command also saves the pre-upgrade site automatically.

```sh
php scripts/standalone-upgrade.php --site=/srv/my-site --action=backup --offline
php scripts/standalone-upgrade.php --site=/srv/my-site --action=upgrade --offline
php scripts/standalone-upgrade.php --site=/srv/my-site --action=check
```

Save the JSON output including the 24-character `snapshot` ID. The private sibling directory `/srv/.vazincms-my-site/` contains the complete site, including uploaded files, account data, keys and credentials. Protect it as strictly as the original and retain the corresponding `.sha256` file. No snapshots are deleted automatically.

The command prepares and verifies a new directory, then uses two renames. The site path can be absent briefly. Restart PHP workers to clear stale code caches. Before reopening traffic, verify the expected version, owner login, editor, saved content, media and a public page.

## Which recovery command to use

From the same clean 12.0.7 folder, stop all writers again. Replace `SNAPSHOT_ID` with the appropriate ID. Choose **one** action.

- **Rollback** uses the code from a 12.0.4, 12.0.5 or 12.0.6 snapshot with the current database, configuration and media. Edits made after the upgrade stay in place.
- **Restore** replaces code and data with the selected point in time. Later edits will disappear from the active site. When replacing an existing site the command keeps it as a separate snapshot. It also supports a missing site directory when the private sibling snapshot store remains available.
- **Recover** resolves a pending directory switch after interruption. Run it before doing any other operation. If it reports ambiguous state, keep the site offline and retain the entire recovery directory for review.

```sh
php scripts/standalone-upgrade.php --site=/srv/my-site --action=rollback --snapshot=SNAPSHOT_ID --offline
php scripts/standalone-upgrade.php --site=/srv/my-site --action=restore --snapshot=SNAPSHOT_ID --offline
php scripts/standalone-upgrade.php --site=/srv/my-site --action=recover --offline
```

After an interruption, `recover` reports `previous` when the original site is active again. A result of `switched` includes the snapshot ID of the displaced site. For a full restore, that snapshot may be the only copy of edits made after the selected backup.

The original 12.0.7 ZIP can report `switched` without verifying the displaced copy. The recovery tool in this source revision checks those files against both the saved checksum and the pending operation before accepting a completed switch. If it reports a missing or changed snapshot, an invalid recovery record or an ambiguous state, keep traffic and writers stopped. Preserve the active site and the entire private recovery directory, including `pending.json`, any `.next` directory and the original `.sha256` files. Do not remove the record or regenerate a checksum to force success. Recover the exact missing or damaged files from an independent verified copy where possible, then retry `recover` offline.

### Media after a missing-directory restore

On Linux, this source revision preserves root read and traversal permissions in new standalone backups. A restore into a missing directory uses the snapshot root, without granting group or public write access to that root. Replacing an existing site keeps its current root permissions. Where group rights differ from other users’ rights, the tool must be able to reproduce the original group. It stops before activation if it cannot.

Keep the private recovery parent at `0700` and preserve Unix permissions and groups when copying snapshots between disks. The checksum covers paths and contents, not permissions or group membership. Earlier independent backups may have only `0700` on their root. Restore keeps that restriction. Use your previous hosting configuration to review access instead of opening the whole site.

Before reopening traffic, check a known upload and the local font through the actual web server. If it returns 403, check traversal on each parent and the web server’s group membership. Keep `.env`, `storage/` and the recovery parent private. A private uploads directory stays private.

Repeat the preview and site checks. Use the matching prior release for any historical managed rollback. The standalone updater never runs the older managed installer. [راهنمای فارسی](UPGRADE-ROLLBACK-FA.md)
