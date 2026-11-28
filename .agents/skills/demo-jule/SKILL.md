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


## Additional confirmed family rules: Achtzehn and championship caps

- The lowest street (1,2,3; descending notation 321) is historically named **Achtzehn**. This is a display name; do not infer additional stick value from it.
- A complete Jule match has an outer layer of exactly three crown caps (Deckel/Kronkorken), above the inner 13-stick game. Each completed inner game (distribution then discard, last stick holder loses) awards one cap to its loser. Play three such inner games to distribute the three caps. Track cap counts separately from sticks; reset the inner stick game for each new game, not the cap standings.
- Once the three caps have been distributed, only players holding caps continue in the cap-removal stage, playing further complete Jule stick games to get rid of caps. The precise cap-removal award/transfer rule, starter across inner games, and final loser condition must be confirmed with the owner (do not invent them). Handle the case where all three caps belong to one player without requiring a single-player dice contest; confirm the exact terminal rule. The UI must show outer match stage, cap counts and inner stick phase independently.
- Historical labels remain distinct from rank/value.

## AI strategy: phase-, throw- and position-dependent decision engine (owner requirement)

Do not maximize expected numeric roll strength indiscriminately. Implement one exact dice-outcome enumerator and state transition engine, with context-dependent utility, rather than duplicating combinatorics for every situation. Inputs: outer match stage/cap counts, inner phase (distribution/discard), each player's sticks, current seat and order, previous completed rolls and tie priority, remaining opponents, own throw number 1/2/3, actual round throw limit (pending rule confirmation), current dice, permanently held dice and available dice. Fair independent dice only; no access to future rolls or hidden opponent decisions.

### Legal actions and probability

- A held die is irrevocably committed for this turn: once put aside it cannot be picked up and rerolled. Track permanent hold mask across throws and enforce it equally in human UI and CPU; enumerate only legal further holds, rerolls and stop actions. Resolve exact permitted keep/stop rules and first-player throw cap with the owner.
- Enumerate 6^k equally likely ordered outcomes for k rerolled dice (at most 216). Recursively evaluate subsequent legal decisions within remaining throws, using rule ranking rather than raw descending number or stick count alone. A first-throw result and identical second-/third-throw result can have different action values.
- Known finished opponent rolls are fixed. Estimate remaining opponents using fair dice and a documented plausible policy; use exact enumeration/memoization where practical, otherwise bounded reproducible approximation. Never treat an unplayed opponent as a known result. Tie semantics must be applied once confirmed.

### Distribution: fear-driven, loss avoidance first

- Primary objective: minimize probability of being the round loser and receiving sticks. Secondary objective: minimize expected number of sticks received and downstream risk of losing the inner game/earning a cap. Consider available center sticks and highest-roll-dependent penalty. Expected own rank alone is insufficient.
- First seat: no known safety threshold, set a reasonably high benchmark and accept controlled risk; remaining-player count matters. Intermediate seats: use the currently weakest completed roll and tie priority as a provisional safety threshold. Last seat: if the current roll is guaranteed not to be the lowest under confirmed tie rules, prefer stopping even on a weak roll (Mauern); a high roll is not intrinsically necessary.
- Increase risk aversion as throw number advances (first to second to third) / remaining opportunities shrink; do not sacrifice a guaranteed non-loss simply to improve rank. Evaluate probability of falling below the relevant threshold if rerolling; a low expected penalty is not a reason to take avoidable risk. If already losing, choose the legal action with best chance of escaping; do not blindly stop just because it is late.
- Important nuance: earlier seats can sometimes already prove non-loss from a strictly worse completed opponent; tie rules matter. Do not assume that remaining opponents necessarily remove a known safety guarantee. First-seat stopping can also affect the round throw cap if that rule is confirmed.

### Discard: offensive, win and escape

- Primary objectives: probability of winning the round and discarding sticks, especially completely escaping; consider expected sticks discarded, opponents' chance of escaping first, one's remaining sticks and outer cap exposure. Being merely above the lowest roll does not help. Favor higher-risk actions when they improve escape/survival prospects; do not reuse distribution's safety threshold.
- First seat sets a strong target; intermediate seats compare to known best and remaining competitors; last seat knows the exact target and can stop once winning if a further improvement has no meaningful benefit. If a higher-value win could remove more sticks, compare that benefit against risking the current win. Adjust risk to remaining throws, sticks and urgency, not a universal fixed risk penalty.

### Decision quality and tests

Use a transparent expected-utility / dynamic-programming policy with tunable phase and throw-dependent risk preferences. Lexicographic safety priorities or strong penalties can express distribution's loss aversion; tune against owner examples rather than hardcoding arbitrary numerical weights as rules. Include known-worse last-seat Mauern, first-seat aggressive benchmark, identical dice on first versus last throw, irreversible held dice, forced escape from losing roll, discard aggression, guaranteed winning stop versus larger discard, different remaining opponent counts, caps/inner-game transitions, and conservation of 13 sticks and three caps. Explain chosen action in optional diagnostics (loss/win probability, expected sticks, known threshold, remaining rolls); no online AI. All of these are implementation requirements for the later dedicated Jule session, not claims that the preview implements them.
