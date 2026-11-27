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
