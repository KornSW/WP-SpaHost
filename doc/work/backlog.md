# Backlog

## Next local planning discussion

- [ ] Proactively raise optional offline PWA delivery with the owner before the next relevant implementation iteration; confirm priority and offline access policy.
- [ ] Add per-app registration/admin override checkbox (default off), independent of installability; define config, validation and disable lifecycle.
- [ ] Generate scoped worker and delivery-time bootstrap; preserve source app; handle existing workers and CSP.
- [ ] Implement content-hashed static inventory, clean offline shell, complete staged cache, offline-first launch and atomic version updates; retain last working version on failure.
- [ ] Add persistence request, actual readiness indicator, safe next-launch update, app-only cache cleanup and eviction handling.
- [ ] Public apps first; design and approve member offline authorization separately. Never cache personalized HTML, nonces, tokens, private API responses or login redirects by default.
- [ ] Verify cold offline launch, deep links, failed updates, cross-app isolation, disable/cleanup and real installed PWA behavior on iOS/iPadOS, Android, macOS and desktop browsers.
- [ ] Document app responsibilities: local data, synchronization/conflicts, offline licensing, deferred jobs/retry/idempotency/authorization. No new general host contract required.

See [project skill](https://github.com/KornSW/WP-SpaHost/blob/master/.agents/skills/most-important-details-for-spahost/SKILL.md).

## Portable SPA deployment packages and licensing assets

- [ ] Next local planning session: proactively raise the approved packaging convention and importer work with the owner.
- [ ] Accept ZIP, npm .tgz and .tar.gz, detect format from bytes, check PHP support and report missing capabilities.
- [ ] Discover exactly one valid application root within bounded depth, including package/, package/dist/ and package/static/; reject missing/ambiguous roots with actionable diagnostics.
- [ ] Secure extraction with traversal/link/special-file/executable/duplicate and resource-limit validation; atomic install/update; never run npm or build on server.
- [ ] Document producer command npm run spa-bundle, canonical root ZIP, documented output path and validation. Preserve compatibility with current ZIP uploads.
- [ ] Preserve optional licenses/ folder with distributable opaque files; include approved required artifacts in offline precache. No secrets or account-specific grants in shared packages; no host-side license engine.
- [ ] Tests: real npm pack fixture, archive layouts, malformed and hostile inputs, old version retained on failure, license files byte-identical, offline launch with shipped assets. Verify upload in real WordPress.

## Bundled demo application / reference test (proposed next iteration)

- [ ] Proactively discuss with owner a tiny self-contained browser game, shipped as an optional installable demo package (canonical app.json + static assets, reproducible ZIP). Offer explicit admin install/update; do not overwrite existing user apps or auto-enable on public site.
- [ ] Use it as an end-to-end acceptance fixture for upload, PWA installation, verified offline readiness, cold launch, local saves, updates and cache loss. No external assets or per-game backend.
- [ ] Keep core demo playable without external services; optionally exercise a separate test licensing adapter/profile with explicitly configured test issuer or clearly labeled mock, never production credentials or implicit commercial dependency. Validate 24-hour signed artifact acquisition/renewal, random local installation identity, expiry/recovery and offline startup when the consumer integration exists. Core host remains issuer-neutral.

## Demo game handover

- [x] Pocket Blocks and Code Breaker source shells and Jule preview shell committed; explicit demo install action for all three. Actual WordPress/browser tests remain open.
- [x] Independent game skills; Jule historical names and family-rule handover recorded.
- [x] Jule complete: TTC Ginsheim rules confirmed (demo-jule skill), round/phase/cap engine, offline computer players, local saves, engine tests (`tests/jule-engine.test.cjs`). Real device/hosted verification still open (next item).
- [ ] Verify all three through real WordPress demo installation and installed offline PWA once host caching is implemented.

## Offline robustness and gallery follow-up

- [x] Implemented public-app opt-in, versioned static cache, clean shell, deferred host adapter with fresh session configuration, offline transport errors and cache repair attempt.
- [x] Added kornsw_spahost_gallery alias, shared access/catalog policy, no protected teaser image requests, cache-control precautions.
- [ ] Run real WordPress + installed browser cold-start tests (iOS/iPadOS/Android/macOS/Windows), host absent/online/offline/reconnected, staged update/retirement, cache eviction and gallery permissions. Confirm no personalized configuration in cache. Do not mark production-ready until verified.

## Authorized offline access and simple revocation (owner decision, supersedes public-only restrictions)

Offline opt-in is independent of public/member/restricted/admin access and custom provider filters. An administrator explicitly approves local retention of the static package. Initial preparation and staged updates require current server authorization, using same-origin session credentials for static fetches only. The shell contains no personalized markup, tokens, nonces, user identity or private API data; those remain network-only. All package files selected for caching must be suitable for local distribution to the authorized user. Use expiring app-level signed licensing for stronger offline validity requirements; no dependency on any issuer in SpaHost.

The reserved network-only access probe kornsw-offline-access.json returns protocol kornsw-offline-access/1 and allowed=true (HTTP 200) or allowed=false (HTTP 403), with no-store headers and no login redirect. It uses the same AccessGuard as normal routing, including provider filters, app enabled state and offline opt-in. On navigation, reconnect, foreground and periodic active online checks (30 seconds), an explicit valid denial triggers local revocation: latch denial, remove this app's version caches, unregister its worker, notify open app clients and navigate away from cached UI. A network error, timeout, malformed response, generic proxy error or 5xx is not denial; last complete cached release remains usable. Logout/expired login also counts as denial on a successful probe; re-login and authorized online preparation can restore access. Local game/work data and licenses are not automatically deleted. No immediate offline revocation is possible; copied files or deliberately modified clients are outside this simple policy. Same-origin storage is not a security sandbox between users/apps; on a shared browser profile, use separate browser profiles for sensitive use. This feature is not DRM.

Verification required: denied user cannot obtain shell, worker inventory or static assets; permitted member/restricted/admin can prepare and cold-start offline; revoke role or provider permission and reconnect, including an already open tab; confirm cache deletion, worker retirement and no subsequent cached launch; verify offline/transient 5xx does not revoke; reauthorization and reinstallation; app disable/deletion; session expiry; no cross-app cache deletion or cached private API/nonce data. Real device/browser tests remain open.

## Final offline revocation policy: soft revoke by default (supersedes earlier deletion policy)

User denial, expired login and provider denial are soft revokes: persist a per-app/per-browser gate, retain service worker registration and complete static package caches, refuse cached app navigation/assets, replace open application UI with the host-generated locked page. The locked page checks on launch, reconnect, foreground, manual retry and every 30 seconds while visible; it provides an explicit network-only login link. Confirmed online allow restores the gate and reuses the complete package immediately; missing resources can be repaired and changed versions staged. Never clear a persisted denial because of timeout, 5xx, malformed response, generic proxy error or offline state. Missing gate metadata requires successful online authorization, not an implicit allow. No background wake-up guarantee when all windows are closed.

The existing access probe protocol retains allowed boolean and adds state allowed/denied/retired/unknown. Only explicit administrative disable, removal of offline opt-in or deletion retires the worker and removes this app's package caches; a tiny gate tombstone remains for old controlled clients. A temporary invalid manifest/configuration is unknown, not retirement. Denied users get HTTP 403 for worker source/inventory rather than a retiring worker. The static cache is not a confidentiality or DRM boundary; files are intentionally retained after soft revoke and can be inspected with browser tools. No private API/session data is cached; signed expiring app licenses remain an independent optional protection. Retain local business data on both revoke types. Cache preparation reuses unchanged bytes from prior versions only after SHA-256 verification and downloads changed/missing resources. Older worker versions must update online before these new semantics take effect.

Tests must cover allowed cold offline launch, denial while open, denial across worker restart/offline launch, 5xx preserving prior decision, restoration without redownload, hard retirement and isolation of unrelated caches, and actual WordPress role changes on real installed browsers. Node worker simulation is not a substitute for real device testing.
