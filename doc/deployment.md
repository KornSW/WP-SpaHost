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

Show apps on the website with the shortcodes `[kornsw_spahost_catalog]` or `[kornsw_spahost_launch app="<app-id>" label="Start"]`.

## 3. Caching and CDN

App HTML is sent `no-store, private` and defines `DONOTCACHEPAGE`; assets are `no-cache` with ETag (public apps: `public`, otherwise `private`). Exclude `/apps/` from page-caching plugins or CDN full-page caches if they ignore these headers.

## Example: BG-Boerse (Börsen-Abenteuer)

The static deliverable of the BG-Boerse repository (`static/`, built by `cd web && npm run build`) already contains `app.json` (id `bg-boerse`, access `public`, PWA). ZIP the *content* of `static/` (app.json in the ZIP root) and upload it; the game runs at `<home>/apps/bg-boerse/`. Single player only: LAN play needs the Windows host; the game keeps its save game in the browser's localStorage.

## Planned package standard (not yet implemented by the importer)

See [portable SPA distribution package](../.agents/skills/wordpress-spa-hosting/SKILL.md). Producers should provide npm run spa-bundle (or a documented equivalent), yielding a validated canonical ZIP containing app.json at root, the declared entry and complete production assets. Optional licenses/ holds only distributable opaque license artifacts; never secrets or account-specific grants. Future importer support: ZIP, npm .tgz, .tar.gz, bounded discovery of a unique app root, actionable diagnostics and secure atomic deployment. Until released, use the root ZIP supported above; no manual repacking should be needed once the producer command exists. WordPress never runs npm or compiles source.
