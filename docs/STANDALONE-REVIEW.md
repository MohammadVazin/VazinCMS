# VazinCMS standalone review, 19 December 2026

This review covers the [12.0.4 standalone ZIP](https://github.com/MohammadVazin/VazinCMS/releases/tag/v12.0.4) and identifies changes proposed on this branch. Installation, HTTP reachability, feature completion and recovery are separate tests. This review does not certify performance, security, external hosts, customer data or managed upgrades.

The observations below describe **12.0.4**. See the [12.0.5 owner tools](OWNER-TOOLS.md) and [upgrade and recovery instructions](UPGRADE-ROLLBACK.md) for the changes since this baseline.

## Released baseline

| Area | Observation | Remaining acceptance test |
| --- | --- | --- |
| Distribution | All 767 files in the anonymous ZIP match Git blobs at 09d7d0e. All 443 PHP files parse on PHP 8.2. The ZIP is 1,386,470 bytes. | Reinstall the exact next release asset and verify its signature or another independent provenance record. |
| Portal | English and Persian, 390 and 1440 px, light and dark passed eight browser checks. The site advertises 12.0.4, and the health endpoint reports 12.0.0. | Keep the portal runtime and download metadata separately visible. Check docs, support and setup from an outside host. |
| First publication | A fresh local SQLite install using the CLI reached owner sign-in, draft editing and English and Persian publication in Chrome. The PHP development server missed a virtual stylesheet without a router. | Check browser-only installation on two independent hosting providers, URL rewrites, PHP extensions and mobile authoring. |
| WordPress | The [official WXR sample](https://make.wordpress.org/themes/handbook/review/theme-unit-test/) produced 58 posts and 21 pages as drafts. 24 had structure beyond paragraphs. 37 attachments and 70 navigation items were skipped. | Compare media, alternative text, menu hierarchy, internal links, canonical paths, protected pages and authors with the source. |
| Recovery | Portable content export covers selected records. Media files, accounts, configuration and the full database require a separate backup. | Restore a complete site to a different host. Verify media bytes, database, configuration, owner access, publishing and rollback. Record recovery time. |
| Managed upgrade | The manifest lists nine versions. The installer requires 10.30.2 and checks 11.1.0 in a post-migration PHP probe. The rollback script still targets 10.30.3. | Align the supported list, probe, rollback and package. Rehearse each supported upgrade and failure point on disposable copies before any live upgrade. |
| Multisite | The single-site HTTP guard is active. The readiness check returns NO_GO. A fresh SQLite installation marks 10.31.1 applied without running the unique-key migration helper. | Verify real two-site schema and negative HTTP tests, external ownership, restore, release and identity evidence independently. Keep isolation enforced. |
| CI | [Main](https://github.com/MohammadVazin/VazinCMS/actions/runs/47492886356) and [tag](https://github.com/MohammadVazin/VazinCMS/actions/runs/47492886320) passed. The full release job runs on PHP 8.3. PHP 8.2 and 8.4 run a subset. | Exercise admin HTTP actions, content fidelity, rollback, accessible layouts and external-host installation on the shipped archive. |

ZIP SHA-256 `be450ad85f214ee953b34a7ac1e7db1160e39231f075d47d2641b69b26d70880`. Sample SHA-256 `457aace6ec93cf77369bbcc6158996e52da8798bd5e39c83d58dfab9b50d64fa`.

### Owner session on a fresh install

The following 33 GET requests used the real signed-in owner session on a local copy. Paths are relative to /admin. A 200 response does not imply that every form works. A 409 response can occur before dispatch, including on an unknown route.

- **200** on the dashboard, pages, menus, media, settings, seo, content-migration, extensions, modules, content-types, blueprints, commerce, lms, booking, forms, comments, analytics and memberships.
- **409** on backup, marketplace, design, layouts, template-builder, customizer, widgets, taxonomies, redirects, site-health, webhooks, kb, users, roles and profile.

The [admin gate](../src/SiteScopedAdminSurfaceGate.php) and [runtime policy](../src/SiteScopedRuntimePolicy.php) intentionally restrict these operations. Approve a route only after all of its reads, writes, authorizations and cache keys respect the current site. A menu item alone is insufficient evidence of access.

### Editor, themes and extensions

- Three bundled themes share much of their structure. Seven starter kits ship Persian example copy. The form does not select a target language. Most kits preserve the existing home page on an English install, so applying a kit can add no new pages. A preview should explain what will change before applying it.
- Of 27 core block types, six complex types still require JSON editing in the inspected editor. Replace raw data entry with repeatable fields, keyboard controls and responsive previews. Test the complete header, template and footer workflow against the [WordPress Site Editor](https://wordpress.org/documentation/article/site-editor/).
- The package contains 16 modules. The scoped runtime allowlist names 12. Six module manifests and one theme still use the older schema. The scoped extensions screens handle requests, not an unrestricted public marketplace. The separate marketplace template reads is_active while the registry returns status. Test activation, update, isolation, revocation and rollback before advertising third-party packages.
- English dashboard and kit screens still contain mixed-language text. Test meaningful labels, focus, contrast and controls as well as document direction.
- Compare custom editorial transitions with [Drupal moderation](https://www.drupal.org/docs/8/core/modules/content-moderation) and paid subscription delivery with [Ghost memberships](https://ghost.org/docs/members/). Demonstrate a complete subscriber lifecycle before making a payment claim.

## Changes proposed in this branch

| Reproduction | 12.0.4 ZIP | Proposed branch |
| --- | --- | --- |
| Import the official XML again with one trailing newline | 79 additional drafts | 0 additional drafts and 79 previously matched items |
| Read imported categories and tags through the editor, then export and restore | 363 legacy relationships and zero visible to the editor | 67 categories, 64 tags and 363 links across 58 posts, same link digest after restore to another SQLite database |
| Apply all seven starter kits to new pages | HTML saved without the editor document | 24 new editable page records and 56 expected menu links checked across four languages, existing home preserved |
| Read public WordPress posts and pages | Manual XML export | [Local HTTPS snapshot tool](WORDPRESS-REST.md) with no credentials or remote writes. Four drafts from a real local WordPress 7.2 installation. External hosting acceptance is still open. |
| Preview a local site | PHP development server can return 404 on virtual theme assets | Explicit preview router for virtual assets, with real static assets still handled by PHP |

Matching uses site, import language, WordPress blog URL including its path, and source post ID. Without a shared blog identifier, the exact nonempty original URL plus ID or the same XML apart from trailing whitespace is required. With incomplete metadata, moved sites or a changed URL, duplicates remain possible. Matched drafts are kept even when the source changes. The importer does not update old drafts or repair earlier duplicates. Review protected and scheduled content manually before publishing. The REST snapshot excludes protected content and does not include taxonomies. Use a native WXR export for available terms.

### Local WordPress interoperability rehearsal

The source was WordPress 7.2 on PHP 8.2 with SQLite Database Integration 3.2.1, a disposable database and a loopback HTTPS proxy. The proxy passed two GET requests to the WordPress REST API. The exporter wrote two posts and two pages. A password-protected post was excluded and the unpublished page was absent. In Chrome, the owner uploaded that XML to a clean VazinCMS site, saw four drafts and repeated the upload without creating any more. An imported page returned HTTP 404 before publication. Editing its Persian heading and publishing it produced HTTP 200 with the new heading and original body. This was a one-way snapshot with test content. No production host, live sync or customer migration was involved.

### Portal discovery

The English and Persian introductions, docs, download, theme, extension, developer and changelog routes responded successfully. The public sitemap listed only the homepage. Include the canonical language and documentation URLs after verifying their indexability. Test the download-to-install journey separately from traffic or sales. Asset requests include QA downloads.

## Next checks in order

1. Recover a complete installation and provide a safe owner-facing backup path. Resolve upgrade, rollback and migration inconsistencies before offering automated maintenance.
2. Run an independent host pilot and a real WordPress rehearsal. Include URL-by-URL comparison, media, navigation, author mapping and repeat imports after local edits. No live cutover without a rollback rehearsal.
3. Enable one audited owner workflow at a time. Start with design and redirected URLs. Preserve tenant boundaries and existing content.
4. Demonstrate distinct editorial, business and store templates with translated starter content and no-code controls. Test add-ons, editorial roles and membership delivery end to end.
5. On equivalent hosting measure time to first published bilingual page, author actions, failed requests, warm and cold latency, migration fidelity and recovery time. Publish reproducible results before making comparative claims.

Run the new contracts with `php tests/site-scoped-wordpress-contract.php`, `php tests/site-scoped-wordpress-taxonomy-contract.php`, `php tests/blueprint-starter-pages-contract.php` and `python3 -B tests/test_wordpress_export.py`. Use a clean test checkout without a site configuration.
