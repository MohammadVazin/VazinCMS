# Owner dashboard in 12.0.7

These tools require a signed-in owner on the matching verified host of one active standalone SQLite site. Staff roles and other tenants do not inherit owner access. The previous [12.0.4 review](STANDALONE-REVIEW.md) is a historical baseline.

## Keep a recovery point

1. Visit `/admin/site-health` to check the local database, storage, upload limits and PHP extensions. Clearing the page cache removes cached output.
2. Use `/admin/backup` to download content JSON. Keep it private. The restore form checks the two embedded checksums, requires confirmation, and accepts at most 10 MiB or your PHP limit, whichever is smaller. Checksums do not prove who supplied a file.
3. Restore only trusted exports. Existing page slugs in the same language are skipped. Other records such as redirects and selected settings can change. Published pages can be visible immediately. Files, accounts, module data and complete configuration need a full snapshot.
4. For a full recovery point or the 12.0.4 upgrade, follow [offline upgrade and recovery](UPGRADE-ROLLBACK.md) or [راهنمای فارسی](UPGRADE-ROLLBACK-FA.md). Run from a separate clean release. Keep another backup away from this server. Compatible installations on 12.0.6 or later can use [Core updates](DASHBOARD-UPDATES.md).

## Manage the site

| Location under `/admin/` | Available actions |
| --- | --- |
| `sliders`, `campaigns` | Add carousel slides and timed promotions when the bundled modules are active. |
| `marketplace` | Select a verified bundled theme for this site and view bundled modules allowed by the runtime. Third-party ZIP activation stays disabled. |
| `customizer`, `design` | Edit site identity and design settings. A saved design can override the base color. |
| `template-builder`, `layouts` | Save template settings and page layouts. Refresh stale forms before editing again. |
| `widgets` | Add or remove widgets and choose their display area and language. |
| `taxonomies`, `kb` | Manage terms, custom taxonomies and help articles. |
| `redirects` | Add, replace or delete internal redirects for old paths. Existing application routes take priority. |
| `users`, `roles`, `profile` | Manage local staff accounts and access, revoke sessions when access changes, and edit your own profile. |
| `webhooks` | Register a destination for test events. External delivery is disabled by default. Enabling delivery and running a worker are separate operator decisions. A queued test does not prove receipt. |

This release does not enable a shared multisite deployment or automatic migration of WordPress media. For a read-only content transfer see [WordPress REST export](WORDPRESS-REST.md).
