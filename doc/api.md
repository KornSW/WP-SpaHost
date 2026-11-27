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
