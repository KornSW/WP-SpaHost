---
name: demo-code-breaker
description: Independent demo application skill for Code Breaker (Mastermind); load before changing or extracting this game.
---

# Code Breaker (Mastermind)

Application id: kornsw-code-breaker. Source location: `kornsw-spahost/assets/demos/kornsw-code-breaker/` (Jule is planned until files exist). Keep the game self-contained, portable and independently extractable; no dependency on WordPress PHP, other demos or a mandatory license issuer. Use app.json and the generic [WordPress SPA hosting](../wordpress-spa-hosting/SKILL.md) package convention. Generic host-managed offline startup is optional and must be verified; local game logic and save data belong to the app. No game-specific service worker required. Free demo; any licensing experiment is optional and separate.

## Game rules and implementation

Four positions, six colors, repeats allowed, ten guesses; exact matches first, then remaining color multiplicities, no duplicate counting; black exact and white misplaced feedback, local saved game and best score. No backend.

## Validation and extraction

Test rules, touch/keyboard usability, local save/restore, standalone static launch and actual hosted launch. Preserve application id and scoped storage keys when extracting; move this skill with the application and replace relative hosting reference with canonical repository link. Do not add desktop wrapper or product-specific backend without owner request.
