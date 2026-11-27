---
name: most-important-details-for-spahost
description: Project-specific target state for KornSW SpaHost, the generic WordPress SPA host (variant 4b). Load before any implementation in this repository.
---

# KornSW SpaHost

Status: design only; no plugin or SDK implementation yet.

Read [WordPress SPA hosting](../wordpress-spa-hosting/SKILL.md) first. Follow its upstream contracts; this skill owns only the concrete generic host.

- Author KornSW; plugin name KornSW SpaHost; slug and entry file kornsw-spahost and kornsw-spahost.php. Admin menu SPA Host (KornSW), with settings convenience link on the plugin list.
- Discover apps from an update-independent directory, proposed wp-content/applications/<app-id>/, each with app.json, index.html, assets and icons. Require safe server-level protection or storage outside webroot for protected files.
- Stable app routes, public/member/restricted/admin access, separate catalog visibility, theme-free rendering, per-app PWA metadata and login return.
- Provide UJMW host contract, per-user settings, configurable endpoint mappings and optional provider extension points. Reuse existing queue infrastructure; no new queue or business-specific subsystem.
- Provide portable client integration with local settings fallback when no authenticated host exists. No silent fallback after server failures.
- Admin configuration, catalog/launch shortcodes, validation and deployment instructions are planned. No service worker required by default.
- Optional licensing integration is owned by its consumer/provider; do not redefine licensing or require it in core.

See [architecture](../../../doc/architecture.md). Exact APIs, manifest schema, storage and transport bindings remain TODOs.
