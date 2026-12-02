---
name: most-important-details-for-spahost
description: Project skill of KornSW SpaHost, the generic WordPress SPA host (variant 4b) - app folder and app.json, routing without rewrite rules, access levels, file delivery and caching, PWA metadata, host contract ALPHA 0.1.0 binding (appHost adapter, REST/UJMW, settings, endpoint mappings, provider filters), admin and ZIP upload, tests (php-wasm, WordPress Playground) and pitfalls. Load before any change in this repository.
---

# KornSW SpaHost

Read [WordPress SPA hosting](../wordpress-spa-hosting/SKILL.md) first and follow its upstream contracts; this skill owns only the concrete generic host. Human docs: `doc/architecture.md`, `doc/app-manifest.md`, `doc/api.md`, `doc/deployment.md`.

## Identity

Author KornSW; plugin KornSW SpaHost; slug / entry file `kornsw-spahost` / `kornsw-spahost.php`; namespace `KornSW\SpaHost`; prefix `kornsw_spahost_`; REST namespace `kornsw-spahost/v1`; admin menu "SPA Host (KornSW)" with settings link on the plugin list. Project language English.

## Key facts

- Apps: `wp-content/applications/<app-id>/` (or constant `KORNSW_SPAHOST_APPS_DIR`), each with `app.json` (schema 1, `Apps\AppManifest`) and entry HTML. Folder name = app id = URL segment. Hidden folders (`.upload-*`, `.trash-*`) are ignored by discovery.
- Routing: `Http\AppRouter` on filter `do_parse_request` (priority 1), no rewrite rules; `/apps/x` -> 302 to `/apps/x/`; unknown / disabled / invalid apps fall through to WordPress. Requires pretty permalinks.
- Every file goes through PHP (`Http\AppResponder`): HTML gets the inline `appHost` adapter (`assets/js/app-host.js`) and PWA tags, `no-store`; assets ETag + `no-cache`; generated `manifest.webmanifest`. The folder is blocked by `.htaccess` / `web.config`; `Admin\ProtectionCheck` verifies it via loopback.
- Access: `Security\AccessPolicy` (public / member / restricted / admin; admins always; restricted without roles/capability = admins only) + filter `kornsw_spahost_access_decision`. Admin overrides in option `kornsw_spahost_settings[appOverrides]`.
- Host contract: `HostContract\HostService` implements all ALPHA operations; settings only for logged-in users (user meta `kornsw_spahost_user_settings`, namespaces app id / `global` / `shared`); ResolveEndpoint = filter, then admin mappings, else `delegate`. Extending the shared contract needs explicit user approval (contract rule); provider-specific operations go through `kornsw_spahost_extension_operations`.
- No licensing, queue or business logic in core. No service worker.

## Pitfalls

- WordPress slashes `$_SERVER` (`wp_magic_quotes`): always `wp_unslash()` header values (ETag comparison broke without it). `update_user_meta()` unslashes: `wp_slash()` JSON values before saving.
- WP REST without `X-WP-Nonce` treats a logged-in cookie user as anonymous (CSRF protection) - expected.
- WordPress Playground answers WordPress 404 pages with HTTP 200 and ignores `.htaccess` (self-test shows "EXPOSED") - test by content, not status.
- Keep WordPress-free classes (AppManifest, RequestPath, HtmlInjector, AccessPolicy, SettingKeyPolicy, EndpointMappings, PackageLayout, PwaManifestBuilder, AppRouter::matchRoute) free of WordPress calls; they are unit-tested standalone.

## Tests

```bash
cd tests/php-wasm && npm install          # once
node tests/php-wasm/lint.mjs              # php -l with PHP 8.4 (WebAssembly)
node tests/php-wasm/run.mjs tests/run-tests.php
# E2E: start Playground as described in tests/e2e/spahost-e2e.py, then
python tests/e2e/spahost-e2e.py <app.zip> http://127.0.0.1:9418/
```

## Next local development discussion: opt-in host-managed offline PWA (TODO)

At the next relevant local implementation session, proactively tell the owner this feature is planned and ask whether to implement it now. The existing 'No service worker' fact describes current implementation, not a permanent non-goal.

- Add per-app registration/admin override checkbox 'Enable offline startup' (default off), independent of installability. Define config and override precedence; disabling must safely retire the generated worker and its caches.
- Inject registration/bootstrap during delivery without changing source files; generate app-scoped service worker. Handle HTTPS, CSP, subpaths and existing workers without silently replacing them.
- Precache complete allowlisted static resources with content hashes and immutable release identifier; use clean non-personalized offline shell, never the existing personalized HTML with identity, tokens or REST nonce. Exclude API responses, login redirects and private data. Public apps first; protected offline caching requires separately approved access policy and security tests.
- Start last complete local release immediately; online update check, stage and verify required files before activation, retain previous release on failure, avoid mixed versions, prefer safe next-launch activation. Request persistent storage where supported, show verified readiness, handle eviction and app-specific cleanup.
- The app owns local business data/database, synchronization and conflict resolution, offline license validation when applicable, and durable deferred service/job submission with retries, idempotency and authorization on reconnect. Static caching does not supply these capabilities.
- Offline badge (owner request): shown on every app start and when switching back to the app; fades out 5 s after a clean state (ready, no error, no pending update, online reconciliation finished, or offline). Errors, "Preparing offline…" and "Update ready" stay visible.
- Test installed cold launches in airplane mode, online preparation, deep links, interrupted updates, rollback, disable/uninstall, scope isolation, eviction and private-data exclusion on iOS/iPadOS, Android, macOS and desktop browsers. See doc/work/backlog.md.

## TODO: robust SPA package importer and export convention

At the next relevant local session, proactively raise this feature with the owner. Follow [portable SPA distribution package](../wordpress-spa-hosting/SKILL.md). Existing ZIP support is not yet the complete target: accept ZIP, npm .tgz and .tar.gz; detect format from content and check server capabilities. Bounded candidate discovery must support root, one wrapper, package/, package/dist/ and package/static/; require exactly one valid app.json + declared HTML entry. Validate all archive entries before extraction (traversal, links, special files, duplicate/case-colliding paths, executable server files, compressed/expanded size, file count and depth); stage and atomically replace only the validated application root. Never execute npm scripts or build on WordPress. Preserve previous install on failure; report format, candidate paths, missing/invalid files, runtime capability and concrete remediation.

Reserve optional licenses/ at application root for opaque, explicitly distributable static license files; preserve bytes and relative paths. No issuer dependency, private credentials, private user-specific license distribution, generic license validation or automatic entitlement. Include approved required artifacts in offline precache, not runtime license storage. Test real npm tarball, ZIP variants, ambiguity, missing manifest, malicious archives, rollback and byte-identical license extraction. The preferred producer command is npm run spa-bundle (canonical root ZIP). See doc/work/backlog.md.

## TODO: bundled demo game

At the next relevant local development session propose an optional installable self-contained demo browser game as a reference package and end-to-end acceptance fixture. Use the portable package convention, local save data, opt-in host offline caching, update tests and storage-loss recovery. Provide an explicit admin install action; never overwrite user apps or silently publish. The free core demo must work without a licensing service; any optional licensing exercise is a separate explicitly configured test adapter, not a core dependency. See doc/work/backlog.md.

## Bundled independent demo games

The host ships small optional installable games. Keep game-specific rules and implementation in their own skills: [Pocket Blocks](../demo-pocket-blocks/SKILL.md), [Code Breaker](../demo-code-breaker/SKILL.md), [Jule](../demo-jule/SKILL.md). Load only the affected game skill; preserve independent extractability.

Admin one-click install/update/repair of bundled demos via `Apps\BundledDemos` (version_compare of app.json versions plus SHA-256 file comparison; never downgrade; packages every file of the demo folder, not a fixed list). Raise a demo's app.json `version` whenever its files change so installations offer the update. Current demo set: all three have installable static source packages; Jule is a complete game (TTC Ginsheim rules, computer players, local save) with engine tests in `tests/jule-engine.test.cjs`. See individual skills for implementation status.

## Implemented offline and gallery behavior (verification pending)

The older “No service worker” and planned-only descriptions above refer to historical state. Public opt-in static delivery now exists; hostContract=true is supported through a clean shell containing a deferred transport adapter, not a cached authenticated HTML page. The private session endpoint is fetched per call; errors distinguish unavailable transport from denial. Protected apps/custom access filters are excluded. App-owned code must tolerate absent host and failed optional calls without blocking local launch. Use [kornsw_spahost_gallery] or existing catalog alias; current access and catalog policy are evaluated per visitor. Exclude gallery pages from external full-page caches. Browser cold-start and real WordPress integration verification remain mandatory.

## Authorized offline access and simple revocation (owner decision, supersedes public-only restrictions)

Offline opt-in is independent of public/member/restricted/admin access and custom provider filters. An administrator explicitly approves local retention of the static package. Initial preparation and staged updates require current server authorization, using same-origin session credentials for static fetches only. The shell contains no personalized markup, tokens, nonces, user identity or private API data; those remain network-only. All package files selected for caching must be suitable for local distribution to the authorized user. Use expiring app-level signed licensing for stronger offline validity requirements; no dependency on any issuer in SpaHost.

The reserved network-only access probe kornsw-offline-access.json returns protocol kornsw-offline-access/1 and allowed=true (HTTP 200) or allowed=false (HTTP 403), with no-store headers and no login redirect. It uses the same AccessGuard as normal routing, including provider filters, app enabled state and offline opt-in. On navigation, reconnect, foreground and periodic active online checks (30 seconds), an explicit valid denial triggers local revocation: latch denial, remove this app's version caches, unregister its worker, notify open app clients and navigate away from cached UI. A network error, timeout, malformed response, generic proxy error or 5xx is not denial; last complete cached release remains usable. Logout/expired login also counts as denial on a successful probe; re-login and authorized online preparation can restore access. Local game/work data and licenses are not automatically deleted. No immediate offline revocation is possible; copied files or deliberately modified clients are outside this simple policy. Same-origin storage is not a security sandbox between users/apps; on a shared browser profile, use separate browser profiles for sensitive use. This feature is not DRM.

Verification required: denied user cannot obtain shell, worker inventory or static assets; permitted member/restricted/admin can prepare and cold-start offline; revoke role or provider permission and reconnect, including an already open tab; confirm cache deletion, worker retirement and no subsequent cached launch; verify offline/transient 5xx does not revoke; reauthorization and reinstallation; app disable/deletion; session expiry; no cross-app cache deletion or cached private API/nonce data. Real device/browser tests remain open.

## Final offline revocation policy: soft revoke by default (supersedes earlier deletion policy)

User denial, expired login and provider denial are soft revokes: persist a per-app/per-browser gate, retain service worker registration and complete static package caches, refuse cached app navigation/assets, replace open application UI with the host-generated locked page. The locked page checks on launch, reconnect, foreground, manual retry and every 30 seconds while visible; it provides an explicit network-only login link. Confirmed online allow restores the gate and reuses the complete package immediately; missing resources can be repaired and changed versions staged. Never clear a persisted denial because of timeout, 5xx, malformed response, generic proxy error or offline state. Missing gate metadata requires successful online authorization, not an implicit allow. No background wake-up guarantee when all windows are closed.

The existing access probe protocol retains allowed boolean and adds state allowed/denied/retired/unknown. Only explicit administrative disable, removal of offline opt-in or deletion retires the worker and removes this app's package caches; a tiny gate tombstone remains for old controlled clients. A temporary invalid manifest/configuration is unknown, not retirement. Denied users get HTTP 403 for worker source/inventory rather than a retiring worker. The static cache is not a confidentiality or DRM boundary; files are intentionally retained after soft revoke and can be inspected with browser tools. No private API/session data is cached; signed expiring app licenses remain an independent optional protection. Retain local business data on both revoke types. Cache preparation reuses unchanged bytes from prior versions only after SHA-256 verification and downloads changed/missing resources. Older worker versions must update online before these new semantics take effect.

Tests must cover allowed cold offline launch, denial while open, denial across worker restart/offline launch, 5xx preserving prior decision, restoration without redownload, hard retirement and isolation of unrelated caches, and actual WordPress role changes on real installed browsers. Node worker simulation is not a substitute for real device testing.

## Home-screen raster icons (including iOS)

Ship an app-specific opaque PNG Apple touch icon (180x180) and manifest PNG icons (192x192 and 512x512), preferably generated from the same SVG master. Declare pwa.appleTouchIcon and pwa.icons; SVG alone is not reliably supported for iOS home-screen icons. SpaHost prefers a suitable PNG when no explicit Apple icon is supplied. Both normal and clean offline HTML use the same PWA metadata, with encoded app-scoped paths. The three bundled demos have matching PNGs; older installed demo copies with their original unchanged SVG receive the same PNGs through the authorized app route without reinstall. The virtual resources are included in offline inventory. Existing installed home-screen shortcuts may retain a cached icon; remove and re-add after the updated app version becomes active. No automatic SVG rasterizer is assumed for arbitrary uploaded applications.

## External resource packages: mandatory diagnostics workflow

Before changing code for a resource incident, use Applications → Resource diagnostics; follow [doc/resource-diagnostics.md](../../../doc/resource-diagnostics.md). Record exact versions, pinned ref, failed resource and RP code; distinguish source binding, authorization/protection, transport, archive integrity, server cache, HTTP routing and browser offline state. Test one chunk through production resolver before changes. Never reveal tokens or bypass access protection. Require reproducible regression tests and deployed WordPress/device verification; a green producer build alone is insufficient.

## GitHub application updates
Follow doc/github-app-updates.md. Use explicit admin opt-in and app-specific stable release descriptor; do not infer authorization to install code from resource credentials. Publish only after green tests; preserve effective access policy and resource cache. Diagnose AU codes before changes. Real WP update and offline device acceptance are mandatory.

## App administration UX
Keep Applications a compact responsive read-only list with Upload and Install demo entry points. All per-app mutations and GitHub/resource diagnostics belong exclusively to that app's Details view. One shared repository/token form, explicit updates opt-in, repository/release probe before install. Do not add global per-app forms or unconditional update links to the list. Verify at 390px mobile width.
