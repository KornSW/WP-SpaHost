---
name: demo-jule
description: Independent demo application skill for Jule; load before changing or extracting this game.
---

# Jule

Application id: kornsw-jule. Source location: `kornsw-spahost/assets/demos/kornsw-jule/` (Jule is planned until files exist). Keep the game self-contained, portable and independently extractable; no dependency on WordPress PHP, other demos or a mandatory license issuer. Use app.json and the generic [WordPress SPA hosting](../wordpress-spa-hosting/SKILL.md) package convention. Generic host-managed offline startup is optional and must be verified; local game logic and save data belong to the app. No game-specific service worker required. Free demo; any licensing experiment is optional and separate.

## Game rules and implementation

Family-friendly three-dice game, 2–5 players, first human and up to four individually human/computer, local pass-and-play and offline AI. 13 sticks; distribute from center to lowest according to highest roll, then holders only play to discard to center according to own highest roll; zero holders exit, last holder loses. Next starter is next eligible seat after recipient/discarder. Sort ordinary rolls descending. Owner names Moor=111, Jule=124, Jette=122, triples=Drei Dicke. Regional rules differ: Mainz-Bretzenheim uses Moor 8, Jule 7, two ones plus n worth n, triples 3, streets 2, ordinary 1; Jette special rank/value, Moor exact value, tie policy, first-player throw limit and street/triple assembly require owner confirmation. Do not silently finalize these differences. AI should enumerate reroll subsets/outcomes and use the selected ranking, fair dice, no privileged future information. Sources: https://www.tsg1846bretzenheim.de/ah-jule-turnier/ and https://www.kerweborsch-biebesheim.de/juleturnier/juleregeln/ .

## Validation and extraction

Test rules, touch/keyboard usability, local save/restore, standalone static launch and actual hosted launch. Preserve application id and scoped storage keys when extracting; move this skill with the application and replace relative hosting reference with canonical repository link. Do not add desktop wrapper or product-specific backend without owner request.
