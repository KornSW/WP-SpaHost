# SPA Host architecture

Iteration 1: reference network and design, not an implementation.

[General WordPress SPA hosting](https://github.com/KornSW/WP-SpaHost/blob/master/.agents/skills/wordpress-spa-hosting/SKILL.md) applies to both custom plugin hosting (4a) and generic directory-based hosting (4b). The latter is this repository's implementation.

The host is an application gateway using WordPress identity, access control, stable app routes, PWA metadata and user settings. The [host contract](https://github.com/ProjectUShell/UShell.Docs/blob/master/.agents/skills/ushell-host-contract/SKILL.md) is technology-independent and UJMW-based. [Endpoint Discovery](https://github.com/SmartStandards/EndpointDiscovery/blob/master/.agents/skills/most-important-details-for-endpoint-discovery/SKILL.md) owns resolution. PHP, remote services and [queue workers](https://github.com/KornSW/WP-UjmwQueue/blob/master/.agents/skills/most-important-details-for-kornsw-ujmwqueue/SKILL.md) are interchangeable architecture choices subject to their transport semantics.

Protected execution: use a least-privilege outbound-connected worker, independently validate jobs, avoid storing privileged secrets in public WordPress where feasible. No inbound internal endpoint is necessary. Same-origin applications must be trusted; protected artifacts must not bypass host authorization.

Open decisions: exact contract operations, app manifest schema, bootstrap, storage quotas, permissions, login flow, deployment and integration tests. No implementation or release in this iteration.
