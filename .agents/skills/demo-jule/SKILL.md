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

## Owner's historical names and sayings (confirmed)

Names are independent of rank and stick value. Match the unordered dice multiset; show conventional descending numeric notation for ordinary throws.

| Dice (ascending for identification) | Historical name | Note |
| --- | --- | --- |
| 1,1,1 | Moor | Highest throw; exact stick value still to confirm |
| 1,2,4 | Jule | Next highest per owner's description |
| 1,2,5 | Frankfurter Julie / Lujule | Preserve owner's spelling; rank/value not yet confirmed |
| 1,2,2 | Jette | Show “Nach der Jette komme Fette” when rolled; rank/value not yet confirmed |
| 5,6,6 | Der alte Mann | Numeric throw 665; special rank/value not yet confirmed |
| three equal dice (except Moor) | Drei Dicke | Regional comparison/value pending |
| three consecutive dice | Straße | Regional comparison/value pending |

Keep names and optional sayings separate from numeric classification/scoring, so they can be localized or changed without altering rules. No drinking-game framing.

## Confirmed game flow and implementation handover

- 2–5 seats; first human, each of up to four remaining seats individually human or local computer. Pass-and-play without online opponents, accounts or services. Each round is played in seating order.
- Exactly 13 penalty sticks, initially in the center. Phase 1: highest throw determines amount, lowest receives from center, capped by remaining sticks. Phase 2 starts when center is empty; only holders play, highest discards up to their own remaining sticks to center. Players without sticks leave this phase; last holder loses. Next starting seat is the next eligible seat after the previous recipient or discarder.
- Use three fair six-sided dice; ordinary numbers compare descending (e.g. 422). Support keeping individual dice, particularly ones; exact reroll/round limits need confirmation. Model throws as multisets, named throws separately from ordering and stick count.
- Reference table from prior discussion (not final owner rules): Moor 8, Jule 7, 11n worth n for n=2..6, triples 3, streets 2, other numbers 1. Never silently substitute regional rules for the owner's variant.
- Open questions for next session: Jette/Frankfurter Julie/Lujule/alter Mann special rank and value (if any); Moor 8 or all sticks; ties; whether first player's number of throws caps the others (up to three); whether streets/triples may be assembled across rolls; exact ordering of streets/triples and all special categories. Confirm before implementing scoring.
- AI: enumerate the at most 216 outcomes per full roll and subsets to keep, using actual rule table, remaining rerolls and phase/known round scores. No cheating or future dice knowledge. Optional difficulty later. Preserve sticks invariant (center + players = 13), round starter rotation and deterministic test inputs.
- UI: German, responsive, accessible dice, visible held dice, player seats/stick counts, center pile, phase and current turn, throw history, special name/saying feedback. Save/resume locally when the full game exists. No backend. Generic PWA offline readiness depends on host implementation.
- Current deliverable is explicitly a preview shell only: local seat selection and independent dice/name preview, not a playable match or implemented computer strategy. Continue in a dedicated session after confirming open rules.
