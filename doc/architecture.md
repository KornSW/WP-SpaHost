# SPA Host architecture

KornSW SpaHost is the generic, directory-based WordPress host for single-page applications (variant 4b of [WordPress SPA hosting](https://github.com/KornSW/WP-SpaHost/blob/master/.agents/skills/wordpress-spa-hosting/SKILL.md)). Custom plugins with own business logic (4a) implement the same host contract without depending on this plugin.

The host is an application gateway: WordPress identity, access control, stable app routes, PWA metadata and per-user settings. Apps stay plain static builds; they never contain PHP.

## Overview

```text
Browser ──GET /apps/<id>/...──► WordPress (filter do_parse_request, priority 1)
                                   │ AppRouter: route match, trailing-slash redirect
                                   │ AccessGuard: public / member / restricted / admin (+ provider filter)
                                   │ AppResponder: file from wp-content/applications/<id>/
                                   │   *.html  -> HtmlInjector + HostBootstrap (appHost adapter, PWA links), no-store
                                   │   assets  -> ETag / Last-Modified, revalidated (no-cache)
                                   │   manifest.webmanifest -> generated from app.json
                                   ▼
App JS ──appHost.invoke(op, req)──► POST /wp-json/kornsw-spahost/v1/host/<id>/<Operation>  (UJMW wrapper)
                                   │ HostEndpoint: app accessible? operation offered? (cookie + X-WP-Nonce)
                                   ▼ HostService: GetContext, identity, authentication hooks,
                                     ResolveEndpoint (mappings + filter), settings (user meta)
```

## Components (`kornsw-spahost/src`)

| Class | Responsibility |
| --- | --- |
| `Plugin` | Composition root, hook registration, activation (creates the protected folder). |
| `Settings` | One array option `kornsw_spahost_settings`: route base, endpoint mappings, unresolved status, per-app overrides. |
| `Apps\AppDirectory` | Location of the applications folder (`wp-content/applications`, or `KORNSW_SPAHOST_APPS_DIR`), protection files (`.htaccess`, `web.config`, `index.php`). |
| `Apps\AppManifest` | Parser/validator of `app.json` (see [app-manifest](app-manifest.md)). WordPress-free. |
| `Apps\AppRepository`, `HostedApp` | Discovery (once per request) and merge of app.json with admin overrides. |
| `Apps\AppInstaller`, `PackageLayout` | ZIP upload: validation (no PHP, no hidden files, no zip slip), extraction into a hidden staging folder, atomic swap. |
| `Apps\BundledDemos` | Bundled demo games (`assets/demos/<id>/`): file list, version and comparison with the installed copy (not installed / update / repair / current / newer). WordPress-free. |
| `Http\AppRouter` | URL matching without rewrite rules (nothing to flush), redirect to the trailing slash, login redirect with return URL, 403 page. |
| `Http\AppResponder` | File delivery, SPA fallback, generated web app manifest, theme-free error pages. |
| `Http\RequestPath`, `MimeTypes`, `HtmlInjector`, `PwaManifestBuilder` | WordPress-free helpers (path safety, content types, head injection, manifest). |
| `Security\AccessPolicy`, `AccessGuard` | Access rules (WordPress-free) and their application to the current user incl. the provider filter. |
| `HostContract\*` | Host contract ALPHA 0.1.0: bootstrap script, REST binding, operations, settings store, endpoint mappings. |
| `Admin\AdminPage`, `ProtectionCheck` | Admin menu "SPA Host (KornSW)" and the direct-access self-test. |
| `Frontend\Shortcodes` | `[kornsw_spahost_catalog]`, `[kornsw_spahost_launch]`. |

## Decisions

- **All files go through PHP.** Access control also covers assets of protected apps; the folder itself is blocked for direct access (self-test in the admin, nginx snippet, or a folder outside the web root). Cost: one WordPress boot per asset request; assets are revalidated with ETag (cheap 304) so new deployments are visible immediately even without hashed file names.
- **No rewrite rules.** Routes are matched in `do_parse_request`; changing the route base or adding apps needs no flush. Pretty permalinks are required so the web server passes the URLs to WordPress.
- **Unknown or disabled apps fall through** to WordPress (its normal 404 page); a WordPress page with the slug of the route base (e.g. `/apps/`) can show the catalog shortcode.
- **Host contract subset (ALPHA 0.1.0).** All operations of `IApplicationHost` are offered; `RequestLogin` / `RequestLogout` are navigations done by the adapter. Tokens are only issued by a provider filter (no token issuance in core). Settings are only offered to authenticated users; anonymous apps use their local store (contract: absence, not failure). Not implemented: token push, session change events, host proxying.
- **Settings storage:** one user meta entry per user (`kornsw_spahost_user_settings`, key => valueJson), quota 64 KB per value / 1 MB per user (filterable). Namespaces: own app id, `global.`, `shared.`.
- **Endpoint resolution:** provider filter first, then static admin mappings (ordered), otherwise `delegate` (configurable `notFound`). UJMW Queue relays are just mappings with transport `ujmw-queue`; no queue code in this plugin.
- **No service worker** is generated; apps that want offline support ship their own.
- **Same-origin apps are trusted code.** They share cookies and localStorage with WordPress; only install apps you trust.
- **Uninstall keeps data** (apps folder, option, user meta).

## Tests

- `node tests/php-wasm/lint.mjs` - syntax check with PHP 8.4 (WebAssembly).
- `node tests/php-wasm/run.mjs tests/run-tests.php` - standalone tests of the WordPress-free classes.
- `tests/e2e/spahost-e2e.py` - end-to-end against WordPress Playground (upload, routing, caching, PWA, access levels, host contract); see the script header.

Related: [deployment](deployment.md), [app manifest](app-manifest.md), [API](api.md), [requirements](requirements.md).

## Planned opt-in offline delivery

Per-app admin checkbox (default off); host-managed HTML injection, app-scoped service worker and versioned static precaching. Separate clean offline shell from authenticated bootstrap; last complete release starts offline and updates atomically online. The app owns local business data/database, synchronization and conflict resolution, offline license validation when applicable, and durable deferred service/job submission with retries, idempotency and authorization on reconnect. Static caching does not supply these capabilities. See [project skill](https://github.com/KornSW/WP-SpaHost/blob/master/.agents/skills/most-important-details-for-spahost/SKILL.md) and doc/work/backlog.md. Not implemented yet.
