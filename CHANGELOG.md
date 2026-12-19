# Changelog

All notable changes to **VazinCMS** are documented in this file.

## [12.0.7]

- Restore the appearance editor, show actual theme and module states, and recover access to the WordPress importer and SEO tools for dedicated owners with older module registries.
- Enable the sliders and campaigns panels for verified single-site SQLite owners. Keep shared-site and staff restrictions in place.
- Correct dashboard counts and editorial labels, keep content filters when editing and add a language selector and Persian search aliases. Make the health table readable on phones.
- Require explicit confirmation and both checksums for legacy content restores. Link managed owners to core updates. Opening an identical update offer in a second tab no longer invalidates the first.
- Add 12.0.6 to the supported upgrade sources. This patch leaves the bundled extensions and database migrations unchanged.

## [12.0.6]

- Add an owner-only Updates page with official release checks, a single backup-and-update action and progress feedback.
- Verify the named GitHub archive, checksum asset, release metadata and file manifest before switching a compatible, unmodified Linux installation. Serialize requests, protect snapshots and restore the old directory if finalization fails.
- Support offline upgrades from the official 12.0.4 and 12.0.5 standalone SQLite packages. Read [dashboard requirements](docs/DASHBOARD-UPDATES.md) before upgrading.

## [12.0.5]

- Restore 15 dashboard sections for the verified owner of a single standalone SQLite installation. See [owner tools](docs/OWNER-TOOLS.md).
- Add checked JSON content restore and a separate offline full-site backup, upgrade, code rollback and recovery workflow for the official 12.0.4 ZIP. Disable incompatible managed upgrades.
- Save designs, templates, layouts and bundled theme choices on the site. Show widgets on public pages and initialize the selected language on new installs.
- Preserve edits when importing WordPress content again and include the read-only REST export utility and local preview router.

## [12.0.4]

- Import WordPress paragraphs, headings, lists, quotes, code and separators as editable blocks when PHP DOM is available.
- Render imported WordPress shortcodes as text unless an editor explicitly creates a VazinCMS shortcode block.

## [12.0.3]

- Accept WordPress WXR exports that use the HTTPS WordPress namespace.
- Identify when an import reports the result of a previous upload.

## [12.0.2]

- Added browser installation on PHP hosting with an owner-supplied setup key and shared SQLite provisioning.

## [12.0.1]

- Added a standalone SQLite installer for the release ZIP that runs as the site user and creates the canonical host, local administrator and first page.
- Restored additional sections of portable backups and made import transactional.

## [12.0.0] - 2026-11-29

### Added
- **Block Studio v12 (27 Core Blocks + Block Patterns + Live Preview):** Added `quote`, `table`, `accordion`, `tabs`, `video` (Aparat/YouTube/Vimeo/MP4 via `OEmbedService`), `divider`, `spacer`, `shortcode`, and automatic `toc` (Table of Contents), plus `BlockPatternRegistry`, block duplication, dynamic Module Blocks in the visual palette, and full public structured rendering.
- **Native Taxonomies Engine (`TaxonomyService`):** Hierarchical Categories, inline auto-created Tags, no-code Custom Taxonomies (`/admin/taxonomies`), and SEO-friendly `/<locale>/category/<slug>` & `/<locale>/tag/<slug>` archives.
- **Multi-Location Hierarchical Menus (`MenuService`) & Dynamic Widget Areas (`WidgetService`):** Nested dropdown submenus across Header/Footer/Mobile/Topbar, 1-click quick-add from Pages/Categories, and 7 dynamic sidebar/footer widget areas (`/admin/widgets`).
- **Safe Shortcodes (`ShortcodeRegistry`), RSS 2.0 & JSON Feeds (`FeedService`) & Unified Search (`/<locale>/search`):** Non-eval shortcode engine bridged to Module Blocks, plus `/feed`, `/rss.xml`, `/feed.json`, and `/<locale>/feed`.
- **WordPress-Grade Editorial RBAC (`RoleManager`), Scheduled Auto-Publishing (`PublicationScheduler`) & Password-Protected Content (`PostMetaService`):** 6 roles (`owner`, `admin`, `editor`, `author`, `contributor`, `subscriber`), `pending_review` / `scheduled` / `private` states, sticky posts, and password-gated pages.
- **Live Theme Customizer (`/admin/customizer`), Curated Marketplace (`/admin/marketplace`), 301/302 Redirects Hub (`/admin/redirects`), Site Health & Cache Control (`/admin/site-health`), Webhooks (`/admin/webhooks`), and Portable JSON Backup/Restore (`/admin/backup`).**
- **Single Product (`/shop/<slug>`) & Single Course (`/courses/<slug>`) Pages** with integrated customer star reviews, plus **3 New Schema v2 Official Modules**:
  - `vazin-kb`: Knowledge Base & Help Center (`/kb`, `/admin/kb`) with search and helpfulness voting.
  - `vazin-sliders`: Zero-jQuery accessible hero/banner carousel builder (`/admin/sliders`).
  - `vazin-campaigns`: Promotional campaigns, coupon banners, and sales countdowns (`/admin/campaigns`).

### Fixed
- Eliminated legacy duplicate header/footer shell includes in `menus`, `media`, `webhooks`, and secondary admin views.

## [11.1.0] - 2026-11-22

### Added
- **Full Integrated Admin Workspace & Public Theme Views:** Upgraded `/install` with 1-click Site Blueprint & Default Locale wizard, added Schema v2 capability badges in `/admin/extensions`, and integrated full `View::render` / `View::renderPublic` UI across Commerce, LMS, Booking, Forms, Blueprints, and Dynamic Content Types.
- **3 New Official Schema v2 Modules:**
  - `vazin-comments`: Comments, Q&A, 1–5 star ratings, Honeypot anti-spam, moderation queue, and `vazin-comments/reviews` visual block.
  - `vazin-analytics`: Cookieless privacy-first analytics engine (`/admin/analytics`) with daily rotating visitor hashing and zero client-side bloat.
  - `vazin-memberships`: VIP subscription plans, member grants, and `vazin-memberships/paywall` gated content block.
- **Multi-Theme Ecosystem:** Added `vazin-editorial` (news/magazine) and `vazin-storefront` (commerce/SaaS) official bundled themes alongside cleaned Open-Core `vazin-default`.
- **Expanded OpenAPI 3.1 Specification:** Documented all `/api/v1/*` Headless & Schema v2 module endpoints.

## [11.0.0] - 2026-11-22

### Added
- **Pure Micro-Kernel Open Core Architecture:** Decoupled vertical/proprietary domain logic from `src/` so Core installs cleanly in 30 seconds on any server or local machine.
- **Module System v2 (`vazin-extension.json` Schema v2):**
  - Fine-grained capability enforcement via `CapabilityGuard` (`db:isolated`, `blocks:register`, `routes:api`, `content:types`, `payments:gateway`, `http:outbound` with SSRF protection, etc.).
  - `ModuleDatabase` portable, SQL-injection-proof, multi-tenant (`site_id`) isolated table manager across **SQLite, PostgreSQL, and MySQL/MariaDB**.
  - Fault-isolated priority `HookCollection` supporting both Actions (`emit`) and type-safe Filters (`applyFilters`).
  - `BlockRegistry` enabling modules to register custom visual builder blocks alongside new native Core blocks (`hero`, `features`, `pricing`, `faq`, `testimonial`, `cta`, `stats`, `callout`).
- **Dynamic Content Engine (`DynamicContentService`):** Custom Content Types and typed custom fields without `wp_postmeta` EAV join overhead.
- **Universal Site Blueprints (`BlueprintManager`):** 7 one-click starter kits (`corporate`, `ecommerce`, `magazine`, `academy`, `booking`, `portfolio`, `blog`).
- **4 New Official Schema v2 Open-Core Modules:** `vazin-commerce`, `vazin-lms`, `vazin-booking`, and `vazin-forms`.
- **Built-in Edge Page Cache (`PageCacheService`):** Sub-5ms anonymous GET/HEAD caching with ETag (`304 Not Modified`) and tag invalidation.
- **Headless REST API v1 (`/api/v1/*`)** & **Developer CLI (`bin/vazin`)** + `Dockerfile`, `docker-compose.yml`, and `composer.json`.

### Security
- Removed all internal operational host references and separated commercial vertical packages from the public repository.
- Enforced strict capability boundaries, SSRF private-IP rejection on module outbound calls, and inline script stripping on module-rendered visual blocks.

---

Historical release notes for versions `8.0.0` through `10.30.3` are archived under [`docs/changelogs/`](docs/changelogs/).
