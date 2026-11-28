---
name: demo-pocket-blocks
description: Independent demo application skill for Pocket Blocks; load before changing or extracting this game.
---

# Pocket Blocks

Application id: kornsw-pocket-blocks. Source location: `kornsw-spahost/assets/demos/kornsw-pocket-blocks/` (Jule is planned until files exist). Keep the game self-contained, portable and independently extractable; no dependency on WordPress PHP, other demos or a mandatory license issuer. Use app.json and the generic [WordPress SPA hosting](../wordpress-spa-hosting/SKILL.md) package convention. Generic host-managed offline startup is optional and must be verified; local game logic and save data belong to the app. No game-specific service worker required. Free demo; any licensing experiment is optional and separate.

## Game rules and implementation

10x10 block placement puzzle; choose a tray shape and its top-left board cell, clear complete rows and columns simultaneously, refill after all three shapes are used, persist board/tray/score/best in app-scoped storage. Keep touch and keyboard controls. No backend.

## Validation and extraction

Test rules, touch/keyboard usability, local save/restore, standalone static launch and actual hosted launch. Preserve application id and scoped storage keys when extracting; move this skill with the application and replace relative hosting reference with canonical repository link. Do not add desktop wrapper or product-specific backend without owner request.
