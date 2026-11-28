# API

## Host contract for apps (ALPHA 0.1.0)

The host injects `globalThis.appHost` (bootstrap `0.1.0`, see the [host contract](https://github.com/ProjectUShell/UShell.Docs/blob/master/.agents/skills/ushell-host-contract/SKILL.md)) before any app script:

```js
if (globalThis.appHost) {
  const response = await globalThis.appHost.invoke("GetContext", {});
  if (response.fault) { /* invocation failure */ } else { const context = response.return; }
} else {
  // standalone mode (no host): local settings, configured endpoints, anonymous
}
```

HTTP binding: `POST <rest base>/kornsw-spahost/v1/host/<app-id>/<Operation>`, body = UJMW request wrapper, response = UJMW response wrapper (`return`, `fault`). Authentication = WordPress session cookie + `X-WP-Nonce` (the adapter renews an expired nonce once). HTTP 403 (app not accessible) and 404 (unknown app / operation not offered) reject the promise; they are transport failures, not a reason to fall back to local storage.

| Operation | Request | Return |
| --- | --- | --- |
| `GetContext` | `{}` | `HostContext` (`hostType` `wordpress`, `baseUrl` = app path, `capabilities`) |
| `NotifyReady` | `{}` | void (fires action `kornsw_spahost_app_ready`) |
| `GetCurrentUser` | `{}` | `UserIdentity` or `null` |
| `GetAuthenticationContext` | `{endpointType}` | `{scheme: "wordpress-session", tokenAvailable, audience: null}` |
| `GetAccessToken` | `{endpointType, forceRenewal}` | `AccessToken` or `null` (provider filter only) |
| `RequestLogin` / `RequestLogout` | `{}` | void; the adapter navigates to the WordPress login / logout and back to the app |
| `ResolveEndpoint` | `{endpointType, infrastructureZone}` | `{status: resolved/notFound/delegate/denied, endpoints}` |
| `GetSetting` / `GetSettings` / `SetSetting` / `RemoveSetting` | see contract section 6 | authenticated users only; namespaces `<app-id>.`, `global.`, `shared.` |

Capabilities: `lifecycle`, `identity`, `authentication`, `endpoints`, plus `settings` for authenticated users.

## WordPress hooks for providers

| Hook | Type | Purpose |
| --- | --- | --- |
| `kornsw_spahost_access_decision` | filter `(string $decision, string $appId, WP_User $user)` | Refine access (`allow`, `login`, `forbidden`), e.g. licensing. |
| `kornsw_spahost_resolve_endpoint` | filter `(null, $appId, $endpointType, $zone, WP_User $user)` | Return `['status' => ..., 'endpoints' => [...]]` to override the static mappings. |
| `kornsw_spahost_token_available` | filter `(bool, $appId, $endpointType, WP_User $user)` | Advertise token availability. |
| `kornsw_spahost_access_token` | filter `(null, $appId, $endpointType, bool $forceRenewal, WP_User $user)` | Return `['token' => ..., 'tokenType' => 'Bearer', 'expiresAtUtc' => ...]`; never log tokens. |
| `kornsw_spahost_capabilities` | filter `(array $capabilities, $appId)` | Adjust advertised capability ids. |
| `kornsw_spahost_extension_operations` | filter `(array $operations, $appId)` | Add operations: `'OperationName' => callable(string $appId, array $request, WP_User $user): array` (UJMW response wrapper). Extending the shared contract needs approval (contract ALPHA rule). |
| `kornsw_spahost_user_settings_quota` | filter `(int $bytes, int $userId)` | Settings quota per user (default 1 MB). |
| `kornsw_spahost_app_ready` | action `($appId, $userId)` | App called `NotifyReady`. |

Constant `KORNSW_SPAHOST_APPS_DIR` (wp-config.php) moves the applications folder.

## Offline-safe host access

For public apps opted into offline delivery, the cached shell injects a non-personalized deferred transport adapter if hostContract=true. It fetches current session configuration from the authorized, private no-store kornsw-host-session.json endpoint before each invocation; configuration, nonce, user identity and API responses are never precached. If the network is unavailable, calls reject with AppHostUnavailableError (transport failure), not a fabricated success or authorization outcome. The usual UJMW wrappers, capability checks and explicit denial behavior remain unchanged.

Applications must feature-detect globalThis.appHost and catch invocation errors; optional host-dependent UI must not block local startup. Use explicit standalone/local settings for local features only, not as a substitute for failed authenticated operations. No automatic merging or replay of remote writes, no bypass of denial. On reconnect, re-evaluate live capabilities and identity; do not assume the old session still exists. The adapter is not a prerequisite for offline business logic.

## Authorized offline access and simple revocation (owner decision, supersedes public-only restrictions)

Offline opt-in is independent of public/member/restricted/admin access and custom provider filters. An administrator explicitly approves local retention of the static package. Initial preparation and staged updates require current server authorization, using same-origin session credentials for static fetches only. The shell contains no personalized markup, tokens, nonces, user identity or private API data; those remain network-only. All package files selected for caching must be suitable for local distribution to the authorized user. Use expiring app-level signed licensing for stronger offline validity requirements; no dependency on any issuer in SpaHost.

The reserved network-only access probe kornsw-offline-access.json returns protocol kornsw-offline-access/1 and allowed=true (HTTP 200) or allowed=false (HTTP 403), with no-store headers and no login redirect. It uses the same AccessGuard as normal routing, including provider filters, app enabled state and offline opt-in. On navigation, reconnect, foreground and periodic active online checks (30 seconds), an explicit valid denial triggers local revocation: latch denial, remove this app's version caches, unregister its worker, notify open app clients and navigate away from cached UI. A network error, timeout, malformed response, generic proxy error or 5xx is not denial; last complete cached release remains usable. Logout/expired login also counts as denial on a successful probe; re-login and authorized online preparation can restore access. Local game/work data and licenses are not automatically deleted. No immediate offline revocation is possible; copied files or deliberately modified clients are outside this simple policy. Same-origin storage is not a security sandbox between users/apps; on a shared browser profile, use separate browser profiles for sensitive use. This feature is not DRM.

Verification required: denied user cannot obtain shell, worker inventory or static assets; permitted member/restricted/admin can prepare and cold-start offline; revoke role or provider permission and reconnect, including an already open tab; confirm cache deletion, worker retirement and no subsequent cached launch; verify offline/transient 5xx does not revoke; reauthorization and reinstallation; app disable/deletion; session expiry; no cross-app cache deletion or cached private API/nonce data. Real device/browser tests remain open.

## Final offline revocation policy: soft revoke by default (supersedes earlier deletion policy)

User denial, expired login and provider denial are soft revokes: persist a per-app/per-browser gate, retain service worker registration and complete static package caches, refuse cached app navigation/assets, replace open application UI with the host-generated locked page. The locked page checks on launch, reconnect, foreground, manual retry and every 30 seconds while visible; it provides an explicit network-only login link. Confirmed online allow restores the gate and reuses the complete package immediately; missing resources can be repaired and changed versions staged. Never clear a persisted denial because of timeout, 5xx, malformed response, generic proxy error or offline state. Missing gate metadata requires successful online authorization, not an implicit allow. No background wake-up guarantee when all windows are closed.

The existing access probe protocol retains allowed boolean and adds state allowed/denied/retired/unknown. Only explicit administrative disable, removal of offline opt-in or deletion retires the worker and removes this app's package caches; a tiny gate tombstone remains for old controlled clients. A temporary invalid manifest/configuration is unknown, not retirement. Denied users get HTTP 403 for worker source/inventory rather than a retiring worker. The static cache is not a confidentiality or DRM boundary; files are intentionally retained after soft revoke and can be inspected with browser tools. No private API/session data is cached; signed expiring app licenses remain an independent optional protection. Retain local business data on both revoke types. Cache preparation reuses unchanged bytes from prior versions only after SHA-256 verification and downloads changed/missing resources. Older worker versions must update online before these new semantics take effect.

Tests must cover allowed cold offline launch, denial while open, denial across worker restart/offline launch, 5xx preserving prior decision, restoration without redownload, hard retirement and isolation of unrelated caches, and actual WordPress role changes on real installed browsers. Node worker simulation is not a substitute for real device testing.
