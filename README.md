# KornSW SpaHost

Generic WordPress host for single-page applications (variant 4b): drop a static app build with an `app.json` into `wp-content/applications/<app-id>/` (or upload it as ZIP in the admin) and it runs theme-free at `<home>/apps/<app-id>/` - with WordPress login and access levels, PWA installation metadata and the UJMW-based host contract (`globalThis.appHost`: context, identity, endpoint resolution, per-user settings).

- [Deployment](doc/deployment.md) - install the plugin, deploy apps, server protection
- [app.json](doc/app-manifest.md) - application manifest
- [API](doc/api.md) - host contract operations and WordPress hooks
- [Architecture](doc/architecture.md) - components, decisions, tests
- [Requirements](doc/requirements.md), [Changelog](doc/changelog.md)

Tests (no native PHP needed): `cd tests/php-wasm && npm install`, then `node tests/php-wasm/lint.mjs` and `node tests/php-wasm/run.mjs tests/run-tests.php`; end-to-end: `tests/e2e/spahost-e2e.py`.
