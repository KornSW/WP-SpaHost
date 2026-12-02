# app.json (schema version 1)

Every application folder `wp-content/applications/<app-id>/` contains an `app.json` next to its entry HTML file. The folder name is the app id (`a-z`, `0-9`, `-`, max. 64 characters) and the URL segment: `<home>/apps/<app-id>/`. Unknown properties are ignored. Admin overrides (access, roles, capability, catalog, enabled) take precedence.

```json
{
  "schemaVersion": 1,
  "id": "bg-boerse",
  "name": "Börsen-Abenteuer",
  "description": "Short text for the catalog.",
  "version": "1.2.0",
  "entry": "index.html",
  "access": "public",
  "roles": [],
  "capability": null,
  "catalog": "listed",
  "spaFallback": true,
  "hostContract": true,
  "icon": "icon-256.png",
  "pwa": {
    "name": "Börsen-Abenteuer",
    "shortName": "Börse",
    "display": "standalone",
    "orientation": null,
    "themeColor": "#1d3f8f",
    "backgroundColor": "#fbfdff",
    "appleTouchIcon": "icon-256.png",
    "icons": [{ "src": "icon-256.png", "sizes": "256x256", "type": "image/png" }]
  }
}
```

| Property | Default | Meaning |
| --- | --- | --- |
| `schemaVersion` | `1` | Only 1 is supported. |
| `id` | folder name | Must equal the folder name if given. |
| `name` / `description` | folder name / empty | Catalog and PWA texts. |
| `version` | `null` | Reported as `appVersion` in `GetContext`. |
| `entry` | `index.html` | Relative `.html` file served for the app root. |
| `access` | `member` | `public` (everybody), `member` (logged-in users), `restricted` (users with one of `roles` or `capability`; nothing configured = administrators only), `admin` (`manage_options`). Administrators can open every app. |
| `roles`, `capability` | none | Grants for `restricted`. |
| `catalog` | `listed` | `listed` = shown to visitors who may open it, `teaser` = shown to everybody (with login button), `hidden` = never listed. |
| `spaFallback` | `true` | Unknown paths without file extension (`/apps/x/settings/profile`) serve the entry document (client-side routing). |
| `hostContract` | `true` | Inject the `globalThis.appHost` adapter. |
| `icon` | none | Relative path; catalog card, fallback PWA icon and Apple touch icon. |
| `pwa` | none | Present = installable: the host generates `manifest.webmanifest` (id, `start_url` and `scope` = app URL) and injects manifest link, Apple meta tags and theme color unless the HTML already declares them. An app may ship its own `manifest.webmanifest` file instead. |

All paths are relative to the app folder; parent segments, hidden files and server-side code (`.php`, ...) are rejected.

## Build requirements for apps

- Relative asset URLs (Vite: `base: "./"`), because the app runs below `/apps/<app-id>/`. The host redirects `/apps/<app-id>` to the trailing slash so relative URLs resolve.
- No PHP or other server-side code; backend calls go to services resolved via `ResolveEndpoint` or configured in the app.
- Apps share the origin with WordPress: prefix `localStorage` keys with the app id.

## Reserved package directory (target standard)

The optional licenses/ directory is relative to the app root and may contain only explicitly distributable license artifacts (provider-neutral, opaque to the host). It is not a private license store or a new required app.json property. Preserve paths and bytes; applications own their runtime license validation and storage. See [portable SPA distribution package](../.agents/skills/wordpress-spa-hosting/SKILL.md).

## Home-screen raster icons (including iOS)

Ship an app-specific opaque PNG Apple touch icon (180x180) and manifest PNG icons (192x192 and 512x512), preferably generated from the same SVG master. Declare pwa.appleTouchIcon and pwa.icons; SVG alone is not reliably supported for iOS home-screen icons. SpaHost prefers a suitable PNG when no explicit Apple icon is supplied. Both normal and clean offline HTML use the same PWA metadata, with encoded app-scoped paths. The three bundled demos have matching PNGs; older installed demo copies with their original unchanged SVG receive the same PNGs through the authorized app route without reinstall. The virtual resources are included in offline inventory. Existing installed home-screen shortcuts may retain a cached icon; remove and re-add after the updated app version becomes active. No automatic SVG rasterizer is assumed for arbitrary uploaded applications.

## External static resource packages (ALPHA)

Optional `resourcePackages` describes immutable data-only ZIP chunks mounted at a relative directory. Each package declares id, exact Git commit `ref`, `mountPath`, and chunks containing `asset` (resource-packs/<id>/<chunk>.zip in the source Git repository), bytes, sha256 and files (path, bytes, sha256). An administrator binds the app to a private GitHub repository and a fine-grained Contents: Read token via Applications. Credentials stay server-side; never include them in app.json. Non-public access is mandatory. Chunks are streamed and verified, cached under the protected app directory's hidden resource-cache, locked and atomically staged. All declared resource hashes augment the offline inventory. Limits: 1 GiB total, 3000 files, 100 MB per chunk compressed and expanded; app files retain existing 100 MiB offline limit. Resource cache is not currently garbage-collected. First access may require retries on slow PHP hosts; use small chunks. Real WordPress/iOS and proxy testing required. No arbitrary URL proxy or public redistribution.
