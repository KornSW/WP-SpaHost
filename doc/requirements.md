# Requirements

- **Project language:** English (plugin UI texts, README and `/doc`); AI skills English.
- Host static single-page applications from an update-independent folder (`wp-content/applications/<app-id>/`) on stable URLs `<home>/apps/<app-id>/`, theme-free.
- Access levels public / member / restricted / admin per app, catalog visibility independent of access, login with return to the app; the normal website and login stay available.
- Protected app files must not be downloadable directly (server protection or folder outside the web root, verified by a self-test).
- Per-app PWA identity (manifest, icons, Apple touch icon); no service worker by default.
- Host contract (UJMW, ALPHA 0.1.0): context, identity, authentication hooks, endpoint resolution with configurable mappings and provider extension points, per-user settings. Standalone apps keep working without host; no silent fallback after host failures.
- Admin: app list with overrides and validation, ZIP upload / update / delete, settings, deployment instructions and status; shortcodes for catalog and launch button.
- No licensing, queue or business logic in core; providers integrate through filters.
- Data is kept on deactivation and uninstall.

First consumer: BG-Boerse (Börsen-Abenteuer), public, static, without backend.
