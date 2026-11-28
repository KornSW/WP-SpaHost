---
name: wordpress-spa-hosting
description: General WordPress SPA hosting guidance for custom plugins (4a) and generic directory-based hosting (4b). Load when integrating a web application into WordPress.
---

# WordPress SPA Hosting

Both custom plugins with business logic (4a) and the generic SPA host (4b) implement the same relevant [technology-independent host contract](https://github.com/ProjectUShell/UShell.Docs/blob/master/.agents/skills/ushell-host-contract/SKILL.md). Do not require the generic plugin for 4a.

## Hosting and access

Use stable per-app URLs, theme-free app rendering, public or authenticated access and optional additional authorization. Keep the normal WordPress website/login available with a safe return to the app. Use per-app PWA identity, manifest, favicon and Apple touch icon when installation is desired. Test installed iOS login/session behavior. Ask whether PWA and authentication are required; record intentional omissions.

## Host and backend

Host communication uses [UJMW](https://github.com/SmartStandards/UnifiedJsonMessageWrapper/blob/master/.agents/skills/ujmw/SKILL.md) wrappers, not a competing JSON protocol. Resolve logical service names host-first when resolving is enabled; [Endpoint Discovery](https://github.com/SmartStandards/EndpointDiscovery/blob/master/.agents/skills/most-important-details-for-endpoint-discovery/SKILL.md) defines resolution and catalogs. A local PHP service, external service or [UJMW Queue](https://github.com/KornSW/WP-UjmwQueue/blob/master/.agents/skills/most-important-details-for-kornsw-ujmwqueue/SKILL.md) can be selected. Ask whether static routing suffices and document that decision. Do not hardcode a backend URL unnecessarily.

Evaluate PHP versus a protected .NET worker for sensitive execution. An outbound-connected queue worker avoids exposing an inbound internal service, but must independently authorize and validate jobs; the public queue is untrusted. Do not put privileged credentials in browser code.

Use host identity and optional per-user settings as defined by the host contract. Without an authenticated host, use local storage where available; do not silently fall back on hosted failures. Enforce authorization on the server. Treat same-origin apps as trusted code, not isolated tenants. Block direct physical access to protected app files and exclude authenticated HTML from shared caches.

## Related standards

Normative: [Host Contract](https://github.com/ProjectUShell/UShell.Docs/blob/master/.agents/skills/ushell-host-contract/SKILL.md), [Endpoint Discovery](https://github.com/SmartStandards/EndpointDiscovery/blob/master/.agents/skills/most-important-details-for-endpoint-discovery/SKILL.md), [UJMW](https://github.com/SmartStandards/UnifiedJsonMessageWrapper/blob/master/.agents/skills/ujmw/SKILL.md).
Complementary: [UJMW Queue](https://github.com/KornSW/WP-UjmwQueue/blob/master/.agents/skills/most-important-details-for-kornsw-ujmwqueue/SKILL.md), [WordPress development guidelines](https://github.com/SmartStandards/AI-SKILLS-SMART/blob/master/.agents/skills/wordpress-plugin-development-guidelines/SKILL.md).
Concrete 4b implementation: [SPA Host project skill](../most-important-details-for-spahost/SKILL.md).

## Optional host-managed PWA offline startup (planned)

Ask the user at the next relevant architecture/development discussion whether the app should support offline startup and which functions must actually work offline. For WordPress 4b, the intended feature is an explicit per-application registration checkbox, default off. The host injects a PWA bootstrap into delivered HTML without modifying the source package, generates an app-scoped service worker, and precaches a versioned inventory of approved static resources. A portable SPA need not implement its own service worker for this hosting feature. For 4a, the custom host may provide equivalent behavior; do not require the generic plugin.

The host can provide offline startup of static application resources; the application remains responsible for local business data/database, synchronization and conflict resolution, offline license validation (if applicable), and durable deferred service/job submission with retry, idempotency and authorization on reconnect. Local computation must itself be independent of unavailable services. Never infer offline entitlement from cached UI or an expired/unverifiable session.

Use HTTPS (or a supported secure local context), relative/base-aware resources and a self-contained build; external resources and existing service workers require explicit compatibility checks. Do not cache authenticated HTML containing user context, nonces or tokens, login redirects, API responses or private data automatically. For member apps, require a separately agreed offline access policy; keep protected offline caching disabled until supported safely. Offline readiness must be verified after initial online installation/start, not assumed from the icon or manifest. Browser persistence is best effort, not guaranteed; request persistent storage where supported and report actual readiness. Applies to iOS/iPadOS, Android, macOS and desktop browsers supporting the required APIs. No host contract expansion is needed.

See [concrete implementation and backlog](https://github.com/KornSW/WP-SpaHost/blob/master/.agents/skills/most-important-details-for-spahost/SKILL.md). This is target behavior, not evidence of a released feature.


## Portable SPA distribution package (target standard)

Standardize the sender; tolerate known archive layouts on the receiver. The application root contains the existing schema-1 app.json, its declared relative HTML entry (default index.html), all production assets and required icons. All paths must work below the app base URL. Optional `licenses/` directly below the application root is the reserved provider-neutral location for distributable offline license artifacts. Omit it when unused. No particular license issuer, filename extension, signature format or licensing API is required by this hosting standard.

```text
app.json
index.html
assets/
icon-256.png
licenses/             # optional, distributable artifacts only
```

For npm-based projects targeting generic WordPress hosting (4b), provide `npm run spa-bundle` in the frontend package (document its working directory). It builds production assets, copies/generates app.json and required icons and explicitly approved license files, validates the root/entry and relative assets, and emits an upload-ready ZIP (app.json at archive root) to a documented artifacts directory, preferably <app-id>-<version>-spa.zip. Print its path. Non-npm projects may use an equivalent documented build command. Reuse the same production build as other deliverables; no manual repacking. When release automation exists, publish this artifact. Do not require npm pack or use package.json as an app.json substitute.

Receiver target: accept ZIP, npm .tgz and .tar.gz containing a finished build. Detect actual format, support root and single wrapper as before, and bounded root discovery including package/ and package/dist/ (also package/static/). Require exactly one valid application root; reject ambiguity and explain candidate paths, missing manifest/entry and remediation. Never run npm install, build scripts or any executable package content on the host. Install only the validated root, not unrelated archive contents. Secure staging, path/size/count/depth limits, no links, traversal, special entries or server-executable files; validate before atomic replacement. Check deployed host support; until importer extension ships, canonical root ZIP remains the compatible path.

### Optional licensing assets and offline runtime

The licenses/ folder is part of the distributable static build, not a secret store. Only include artifacts intentionally authorized for distribution to every recipient of that package (e.g. published free/welcome grants). Assume any browser-delivered asset can be copied. No private signing keys, credentials, subscription secrets, personal/account-specific licenses or installation-bound grants in shared archives. Never auto-enumerate or expose a directory of private licenses. The app knows the shipped filenames (or supplies its own static inventory); the host treats permitted files as opaque resources, preserving paths and bytes and including explicitly distributable required files in the opt-in offline precache. Do not invent a generic license validator or issuer integration.

For offline-capable licensed applications, plan app-owned local storage of the original signed license artifact (namespaced localStorage or IndexedDB, as appropriate), independently of the service-worker asset cache. Import/acquire while online or via explicit offline file import; verify locally using independently trusted keys and applicable claims/time/subject policy on startup and feature use. Never trust a cached boolean, client-supplied key or unverified grant. Handle expiry, deletion, storage eviction, logout/account changes and reconnect/revocation per the chosen license contract. Do not silently downgrade security on storage or network failure. Browser-only gates cannot protect confidential code or replace server-side authorization; require an explicit compatible trust model for paid offline browser use.

At the next relevant local development discussion, proactively raise the package export/import standard and ask whether the app needs distributable license files and offline validation. This is target behavior; no new host communication methods are required.

## Consumer robustness with offline hosting

Host adapters and their optional capabilities may be absent or unavailable, especially on cold offline start. Detect globalThis.appHost and invoke defensively; isolate optional host initialization from local UI startup. Transport/network failure must be handled, not treated as denial or successful authorization; never silently substitute local state for failed authenticated writes. Local-only functions and explicitly local settings may continue. Re-evaluate identity/capabilities on reconnect. Public SpaHost offline delivery can provide a non-personalized deferred adapter which obtains fresh session config only online; no session tokens/nonces are cached. Verify actual deployed support. Gallery shortcode [kornsw_spahost_gallery] uses the current access/catalog policy; external full-page caches must exclude such pages.

## Authorized offline access and simple revocation (owner decision, supersedes public-only restrictions)

Offline opt-in is independent of public/member/restricted/admin access and custom provider filters. An administrator explicitly approves local retention of the static package. Initial preparation and staged updates require current server authorization, using same-origin session credentials for static fetches only. The shell contains no personalized markup, tokens, nonces, user identity or private API data; those remain network-only. All package files selected for caching must be suitable for local distribution to the authorized user. Use expiring app-level signed licensing for stronger offline validity requirements; no dependency on any issuer in SpaHost.

The reserved network-only access probe kornsw-offline-access.json returns protocol kornsw-offline-access/1 and allowed=true (HTTP 200) or allowed=false (HTTP 403), with no-store headers and no login redirect. It uses the same AccessGuard as normal routing, including provider filters, app enabled state and offline opt-in. On navigation, reconnect, foreground and periodic active online checks (30 seconds), an explicit valid denial triggers local revocation: latch denial, remove this app's version caches, unregister its worker, notify open app clients and navigate away from cached UI. A network error, timeout, malformed response, generic proxy error or 5xx is not denial; last complete cached release remains usable. Logout/expired login also counts as denial on a successful probe; re-login and authorized online preparation can restore access. Local game/work data and licenses are not automatically deleted. No immediate offline revocation is possible; copied files or deliberately modified clients are outside this simple policy. Same-origin storage is not a security sandbox between users/apps; on a shared browser profile, use separate browser profiles for sensitive use. This feature is not DRM.

Verification required: denied user cannot obtain shell, worker inventory or static assets; permitted member/restricted/admin can prepare and cold-start offline; revoke role or provider permission and reconnect, including an already open tab; confirm cache deletion, worker retirement and no subsequent cached launch; verify offline/transient 5xx does not revoke; reauthorization and reinstallation; app disable/deletion; session expiry; no cross-app cache deletion or cached private API/nonce data. Real device/browser tests remain open.

## Final offline revocation policy: soft revoke by default (supersedes earlier deletion policy)

User denial, expired login and provider denial are soft revokes: persist a per-app/per-browser gate, retain service worker registration and complete static package caches, refuse cached app navigation/assets, replace open application UI with the host-generated locked page. The locked page checks on launch, reconnect, foreground, manual retry and every 30 seconds while visible; it provides an explicit network-only login link. Confirmed online allow restores the gate and reuses the complete package immediately; missing resources can be repaired and changed versions staged. Never clear a persisted denial because of timeout, 5xx, malformed response, generic proxy error or offline state. Missing gate metadata requires successful online authorization, not an implicit allow. No background wake-up guarantee when all windows are closed.

The existing access probe protocol retains allowed boolean and adds state allowed/denied/retired/unknown. Only explicit administrative disable, removal of offline opt-in or deletion retires the worker and removes this app's package caches; a tiny gate tombstone remains for old controlled clients. A temporary invalid manifest/configuration is unknown, not retirement. Denied users get HTTP 403 for worker source/inventory rather than a retiring worker. The static cache is not a confidentiality or DRM boundary; files are intentionally retained after soft revoke and can be inspected with browser tools. No private API/session data is cached; signed expiring app licenses remain an independent optional protection. Retain local business data on both revoke types. Cache preparation reuses unchanged bytes from prior versions only after SHA-256 verification and downloads changed/missing resources. Older worker versions must update online before these new semantics take effect.

Tests must cover allowed cold offline launch, denial while open, denial across worker restart/offline launch, 5xx preserving prior decision, restoration without redownload, hard retirement and isolation of unrelated caches, and actual WordPress role changes on real installed browsers. Node worker simulation is not a substitute for real device testing.
