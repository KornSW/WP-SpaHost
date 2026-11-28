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
- [ ] Continue Jule in a dedicated session: confirm open rules in demo-jule skill, implement round/phase engine, offline computer players and local saves; test stick invariants and special throws.
- [ ] Verify all three through real WordPress demo installation and installed offline PWA once host caching is implemented.

## Offline robustness and gallery follow-up

- [x] Implemented public-app opt-in, versioned static cache, clean shell, deferred host adapter with fresh session configuration, offline transport errors and cache repair attempt.
- [x] Added kornsw_spahost_gallery alias, shared access/catalog policy, no protected teaser image requests, cache-control precautions.
- [ ] Run real WordPress + installed browser cold-start tests (iOS/iPadOS/Android/macOS/Windows), host absent/online/offline/reconnected, staged update/retirement, cache eviction and gallery permissions. Confirm no personalized configuration in cache. Do not mark production-ready until verified.
