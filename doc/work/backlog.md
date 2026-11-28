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
