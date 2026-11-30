# Deployment

## 1. Install the plugin

1. WordPress >= 7.1, PHP >= 8.4, pretty permalinks on (Settings > Permalinks, any structure except "Plain").
2. Plugins > Add New > Upload Plugin: `kornsw-spahost.zip` (the release ZIP of this repository, or `dist/kornsw-spahost.zip` built locally). Activate it. Later updates arrive through the built-in self-update.
3. Activation creates `wp-content/applications/` with `.htaccess`, `web.config` and `index.php`.
4. Open "SPA Host (KornSW)" > "Deployment & status" and check:
   - **Direct access protection** must be "Protected" if any app is not `public`. On nginx add the snippet shown there (or set `KORNSW_SPAHOST_APPS_DIR` in `wp-config.php` to a folder outside the web root), then "Check again".
   - **Pretty permalinks** on, **PHP zip extension** available (otherwise deploy via FTP).

## 2. Deploy an application

Build the app (relative asset paths) and add an [app.json](app-manifest.md). Then either:

- **ZIP upload:** "Applications" tab > "Upload / update an application (ZIP)". The ZIP holds `app.json` and the entry HTML in its root (or in exactly one top-level folder). Tick "Replace existing application" for updates; the old version stays online until the new one is completely extracted. The server's upload limit applies (shown below the form).
- **FTP/SFTP:** copy the build folder to `wp-content/applications/<app-id>/` (or the folder configured by `KORNSW_SPAHOST_APPS_DIR`). Upload into a temporary folder name starting with `.` and rename it afterwards to avoid visitors seeing a half-copied app.

Open `<home>/apps/<app-id>/`. Access, roles, catalog visibility and on/off can be changed per app on the "Applications" tab without touching app.json.

**Bundled demo games** (Pocket Blocks, Code Breaker, Jule): "Applications" tab > "Bundled demo games" shows the bundled and installed version of each demo with a one-click button: *Install*, *Update to vX* (bundled version is newer, e.g. after a plugin update) or *Repair* (same version, but files are missing or changed). Updates replace the demo files atomically via the regular installer; admin overrides and the players' local save data are kept. A newer installed copy is never downgraded.

Show apps on the website with the shortcodes `[kornsw_spahost_catalog]` or `[kornsw_spahost_launch app="<app-id>" label="Start"]`.

## 3. Caching and CDN

App HTML is sent `no-store, private` and defines `DONOTCACHEPAGE`; assets are `no-cache` with ETag (public apps: `public`, otherwise `private`). Exclude `/apps/` from page-caching plugins or CDN full-page caches if they ignore these headers.

## Example: BG-Boerse (Börsen-Abenteuer)

The static deliverable of the BG-Boerse repository (`static/`, built by `cd web && npm run build`) already contains `app.json` (id `bg-boerse`, access `public`, PWA). ZIP the *content* of `static/` (app.json in the ZIP root) and upload it; the game runs at `<home>/apps/bg-boerse/`. Single player only: LAN play needs the Windows host; the game keeps its save game in the browser's localStorage.

## Planned package standard (not yet implemented by the importer)

See [portable SPA distribution package](../.agents/skills/wordpress-spa-hosting/SKILL.md). Producers should provide npm run spa-bundle (or a documented equivalent), yielding a validated canonical ZIP containing app.json at root, the declared entry and complete production assets. Optional licenses/ holds only distributable opaque license artifacts; never secrets or account-specific grants. Future importer support: ZIP, npm .tgz, .tar.gz, bounded discovery of a unique app root, actionable diagnostics and secure atomic deployment. Until released, use the root ZIP supported above; no manual repacking should be needed once the producer command exists. WordPress never runs npm or compiles source.

## Offline startup and application gallery

Enable **Offline startup** for a public app on the Applications tab and save. The app may keep hostContract=true: the offline shell contains a deferred adapter with a stable session-config URL only, never the current user's nonce or identity. The adapter obtains live session configuration per invocation. Protected apps and installations with custom access filters remain excluded. Initial online preparation must complete; the in-app badge reports actual cache/controller readiness and update state; it appears on every app start and whenever the user switches back to the app, and fades out 5 s after a clean state (ready, no error, no pending update, online reconciliation finished – or offline). Errors and pending updates stay visible. Close all app windows before starting a staged update. Persistent storage is requested but not guaranteed. Missing caches require online repair. Offline caching cannot revoke already downloaded public code while disconnected; switching access or disabling retires the worker on a subsequent successful online update. Do not use this mechanism to distribute confidential files.

Use [kornsw_spahost_gallery] (without brackets escaped in the WordPress shortcode block) or the existing [kornsw_spahost_catalog] alias for the responsive application gallery. Listed apps appear only if current access is allowed; explicitly configured teasers show title/description and login or unavailable message, without requesting protected icons. Hidden/disabled/invalid apps are omitted. Direct app routes remain independently authorized. Exclude pages containing the gallery from full-page/CDN caches; plugin sets no-cache headers and DONOTCACHEPAGE where possible but cannot control a cache serving before WordPress runs.

## Authorized offline access and simple revocation (owner decision, supersedes public-only restrictions)

Offline opt-in is independent of public/member/restricted/admin access and custom provider filters. An administrator explicitly approves local retention of the static package. Initial preparation and staged updates require current server authorization, using same-origin session credentials for static fetches only. The shell contains no personalized markup, tokens, nonces, user identity or private API data; those remain network-only. All package files selected for caching must be suitable for local distribution to the authorized user. Use expiring app-level signed licensing for stronger offline validity requirements; no dependency on any issuer in SpaHost.

The reserved network-only access probe kornsw-offline-access.json returns protocol kornsw-offline-access/1 and allowed=true (HTTP 200) or allowed=false (HTTP 403), with no-store headers and no login redirect. It uses the same AccessGuard as normal routing, including provider filters, app enabled state and offline opt-in. On navigation, reconnect, foreground and periodic active online checks (30 seconds), an explicit valid denial triggers local revocation: latch denial, remove this app's version caches, unregister its worker, notify open app clients and navigate away from cached UI. A network error, timeout, malformed response, generic proxy error or 5xx is not denial; last complete cached release remains usable. Logout/expired login also counts as denial on a successful probe; re-login and authorized online preparation can restore access. Local game/work data and licenses are not automatically deleted. No immediate offline revocation is possible; copied files or deliberately modified clients are outside this simple policy. Same-origin storage is not a security sandbox between users/apps; on a shared browser profile, use separate browser profiles for sensitive use. This feature is not DRM.

Verification required: denied user cannot obtain shell, worker inventory or static assets; permitted member/restricted/admin can prepare and cold-start offline; revoke role or provider permission and reconnect, including an already open tab; confirm cache deletion, worker retirement and no subsequent cached launch; verify offline/transient 5xx does not revoke; reauthorization and reinstallation; app disable/deletion; session expiry; no cross-app cache deletion or cached private API/nonce data. Real device/browser tests remain open.

## Final offline revocation policy: soft revoke by default (supersedes earlier deletion policy)

User denial, expired login and provider denial are soft revokes: persist a per-app/per-browser gate, retain service worker registration and complete static package caches, refuse cached app navigation/assets, replace open application UI with the host-generated locked page. The locked page checks on launch, reconnect, foreground, manual retry and every 30 seconds while visible; it provides an explicit network-only login link. Confirmed online allow restores the gate and reuses the complete package immediately; missing resources can be repaired and changed versions staged. Never clear a persisted denial because of timeout, 5xx, malformed response, generic proxy error or offline state. Missing gate metadata requires successful online authorization, not an implicit allow. No background wake-up guarantee when all windows are closed.

The existing access probe protocol retains allowed boolean and adds state allowed/denied/retired/unknown. Only explicit administrative disable, removal of offline opt-in or deletion retires the worker and removes this app's package caches; a tiny gate tombstone remains for old controlled clients. A temporary invalid manifest/configuration is unknown, not retirement. Denied users get HTTP 403 for worker source/inventory rather than a retiring worker. The static cache is not a confidentiality or DRM boundary; files are intentionally retained after soft revoke and can be inspected with browser tools. No private API/session data is cached; signed expiring app licenses remain an independent optional protection. Retain local business data on both revoke types. Cache preparation reuses unchanged bytes from prior versions only after SHA-256 verification and downloads changed/missing resources. Older worker versions must update online before these new semantics take effect.

Tests must cover allowed cold offline launch, denial while open, denial across worker restart/offline launch, 5xx preserving prior decision, restoration without redownload, hard retirement and isolation of unrelated caches, and actual WordPress role changes on real installed browsers. Node worker simulation is not a substitute for real device testing.
