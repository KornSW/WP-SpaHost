# External resource diagnostics (v1)

Standard procedure for every app: Applications → Resource diagnostics (link in application row and resource source form). The report is admin-only and copyable JSON, protocol kornsw-resource-diagnostics/1. It never contains token values, raw remote responses, or exception messages. Read-only snapshot separates declared chunks, cache markers and file sizes from actual byte verification. A nonce-protected explicit POST tests one selected chunk via the same production resolver; it may populate the server cache. RP_OK verifies the selected file hash; newly downloaded chunks verify all hashes. Existing cached files other than the selected file are not rehashed. Browser offline readiness is a separate stage.

## Incident sequence
1. Record plugin/app versions and pinned resource revision. Check app enabled and effective protected access.
2. Check configured repository/token presence, deployment protection, ZIP support, storage writable/free space. Never disable protection to fix a download.
3. Test the chunk containing the failed relative path (start with manifest). Inspect RP code and remediation. RP_GITHUB_401/403/404/429/HTTP distinguish remote status; RP_GITHUB_TRANSPORT indicates transport failure; RP_ARCHIVE_HASH/INVALID/FILE_HASH indicate integrity failure; RP_BUSY means concurrent preparation; RP_CACHE_INCOMPLETE indicates storage inconsistency. Do not repeatedly rebuild the app without a diagnosis.
4. Open actual app-relative resource URL with authorized browser, inspect HTTP status and X-KornSW-Resource-Error on 503. Confirm same-origin route and JSON/file contents. A successful direct resolver test alone does not prove routing.
5. Confirm all chunks ready on server, then host offline badge ready on target device; close/reopen in airplane mode. Record actual behavior. Never infer browser offline readiness from server cache status.

Credentials are not shown in reports. Token presence is not proof of validity, and a cached chunk can pass even if GitHub is currently inaccessible. A missing chunk tests the remote fetch. No cache purge or access changes are performed by diagnostics. Actual WordPress/iOS integration is a separate release acceptance test.
