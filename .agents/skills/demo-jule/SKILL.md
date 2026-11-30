---
name: demo-jule
description: Independent demo application skill for Jule (three-dice stick game, rule variant "TTC Ginsheim"); owner-confirmed rules, vocabulary/sayings, AI strategy and tests. Load before changing or extracting this game.
---

# Jule

Application id: kornsw-jule. Source: `kornsw-spahost/assets/demos/kornsw-jule/` – `index.html` (German UI), `jule-engine.js` (pure rules/state/AI module, no DOM, injected RNG, JSON state), `app.json`, icons. Tests: `tests/jule-engine.test.cjs` (`node --test`, also in CI). Keep the game self-contained, portable and independently extractable; no dependency on WordPress PHP, other demos or a license issuer. Use app.json and the generic [WordPress SPA hosting](../wordpress-spa-hosting/SKILL.md) package convention. No game-specific service worker; host offline startup is optional. Free demo, local pass-and-play only, no backend, no drinking-game framing.

## Rule variant: TTC Ginsheim (owner-confirmed 2026-11-30)

The implemented interpretation is the house variant of the **TTC Ginsheim**. Regional Jule rules differ in details (e.g. Mainz-Bretzenheim, Biebesheim); never silently mix in another variant. If a variant switch is ever requested, keep TTC Ginsheim as default and model the differences explicitly.

### Throws, ranking and value

- Three fair dice, 2–6 seats (`MAX_PLAYERS = 6`) (seat 1 human, others human or computer). Every player has **up to 3 throws**, may stop earlier (and should, when the position cannot improve – e.g. "Ausverkauft" and already better than at least one other player). No first-player throw cap.
- Dice may be left lying between throws ("liegenlassen"); once lying they never go back into the cup (permanent hold). Streets / Drei Dicke may be assembled across throws.
- Ranking high → low: **Moor** (111) > **Jule** (124) > **mit 6 … mit 3** (116 … 113) > **Drei Dicke** (666 … 222) > **mit 2** (112) > **Straßen** (654 > 543 > 432 > 321) > **Zahlenwürfe** (descending number, 665 … 221).
- Value in Holz: Moor **8 Holz**, Jule 7, mit X = X, Drei Dicke 3, every Straße 2, Zahlenwurf 1.

### Inner game (13 Holz)

- **Verteilen**: all 13 Holz start in the middle. Lowest throw "frisst" (receives) as much Holz from the middle as the round's highest throw is worth, capped by what is left. **Ausverkauft**: highest throw is worth at least what remains in the middle.
- **1 Holz – 1 Schmeiß**: if only the last stick (**Schobbeholz**) lies in the middle, every player has exactly one throw (all three dice, result counts directly). Applies to the middle only.
- **Abwerfen**: middle empty → only players with Holz play; highest throw discards own Holz up to its value. Players without Holz are out; the last player with Holz loses the game. One player receiving all 13 = **Durchmarsch** (game lost immediately).
- **Seating circle never changes**; only the entry point moves (owner-confirmed). Verteilen: the next eligible player *after* the one who ate Holz starts (loser throws last). Abwerfen: the player who discarded starts the next round **himself**; if he is out now, the next eligible player after him. A new game starts after the player who received the cap.

### Ties: Stechen "rückwärts stülpen"

Relevant ties (lowest in Verteilen, highest in Abwerfen) are decided after the round: the **last** tied thrower starts and goes **backwards**. He covers one die under the cup ("stülpt") and announces whether **"hoch"** or **"tief"** wins; the player before him lifts the cup. The thrower always puts his own dice back into the cup. The first tied thrower's cup is lifted by the last one. There must be a winner: repeat with new announcement, in **reversed** order each time, among the still tied players.

### Outer match: three Deckel (crown caps)

- Each lost inner game gives the loser one Deckel until all three are given. One player with all three = **Durchmarsch** → match lost immediately.
- Otherwise the caps are "abgespielt" only among cap holders: each further game, the player who is **first** to be rid of all Holz lays down one Deckel. If several are out at the same moment (end of Verteilen), **each of them** lays down one Deckel – no Stechen (owner-confirmed). Then a new Abspielrunde starts – unless all remaining Deckel lie with one person, who has lost the match directly.

## Vocabulary, names and sayings (display only, never rank/value)

| Term / throw | Meaning |
| --- | --- |
| Holz | Stick unit, **no plural** ("8 Holz", "Moor ist 8 Holz") |
| fressen | to receive Holz ("frisst 3 Holz") |
| Schobbeholz | the last single stick in the middle → "1 Holz – 1 Schmeiß" |
| Ausverkauft | highest throw worth more than the middle still holds |
| Durchmarsch | one player gets all Holz (game) or all three Deckel (match) – owner jokes "im Sinne von Durchfall"; keep the joke out of the UI |
| stülpen / rückwärts stülpen | Stechen with one die under the cup, see above |
| Mauern | stopping early on a weak but already safe throw |
| Deckel | crown cap of the outer match; "abspielen" = playing caps away |
| Moor | 111 |
| Jule | 124 |
| mit X | 11X (written 116, 115 …), spoken "mit 6", "mit 3" … ("mit 2" ranks below Drei Dicke) |
| Drei Dicke | three equal dice except 111 |
| Straße / Achtzehn | three consecutive; 321 is called **Achtzehn** |
| Jette | 221 – saying **„Nach der Jette komme Fette“** |
| Frankf-J. | 521 – displayed exactly as "Frankf-J." (owner: "Frankfurter Julie" is too long, "Lujule" dropped completely) |
| Der alte Mann | 665 |

**Notation (owner):** throws with ones are written ascending – Moor 111, Jule 124, mit X 11X (e.g. 115); all others descending – Zahlen 422/665, Straßen 654, Drei Dicke 555 (`classify().notation`).

**Table display (owner):** top left `TIEF`, top right `HOCH`, each with the lowest/highest throw in large type using the nice form (name such as `Jule`, `mit 5`, `Drei Dicke`, `Jette`, with the owner notation `124`/`115`/`221` small below; plain Zahl throws just `422`), live incl. the current throw. Player cards show a large number = position in the current round's order; cards with the currently highest throw are light green, with the lowest reddish (only when there is a spread; ties all coloured). The table takes the colour of the active player's card. Deckel still in the middle as circles above the middle Holz (no "Mitte" caption). Middle counter `13 (4 verkauft)` / `8 (ausverkauft)`: the Holz the current highest throw would sell are shifted down and red. The active player's own Holz and Deckel sit next to the Würfeln/Fertig buttons; when discarding with the currently highest throw, the Holz to be discarded are shifted up and green. A turn ended by the last allowed throw stays visible for 3 s before the game moves on; dice are not greyed out while shown (disabled dice keep full opacity). Buttons: `WÜRFELN n/3` (next throw / limit) and `Einpacken und Weiter` (stop); no separate "Am Zug" line. The round summary can be collapsed to a slim bar (remembered per browser); the Verlauf (log) is a collapsible section, closed by default, open state remembered. **Phone format (≤700 px):** player cards + table form one block (`#board`) that is exactly one screen high (`min-height:100dvh`). Card height is calculated **once per game** from the viewport (pessimistic table need ~450–490 px, at most 1.6× the natural card height, stock row reserves 30 px Holz) and kept for the whole game – overlays (round summary, Stechen) must never resize the cards; recalculated only on a width change (rotation). The board snaps its top edge to the screen top **immediately while scrolling** inside a ~6 mm hot zone (24 CSS px) like a detent: it grabs once when entering the zone, then lets go until the board has left the zone; fast flings (>2.5 px/ms) pass through. CSS scroll-snap was too sticky and a delayed smooth snap felt like slow motion – both rejected by the owner. On iOS the top ~8 mm stay free (`html.ios .board{padding-top:30px}`) because Safari overlays a blur/fade edge effect there; `themeColor` equals the page background `#102a24`; cards are compressed (2 or 3 columns by player count, no Computer/Mensch label, Holz count as a small number in the stock row), the round results list is hidden (results are on the cards). Holz on the cards is always at least as long as the Holz in the middle (desktop 44 px, phone 30 px). **Card order is clockwise** (owner): cards are placed around the grid ring – top row left→right, right column down, bottom row right→left, left column up (2×2: 1a 1b 2b 2a; 3×2: 1a 1b 2b 3b 3a 2a; phone 5–6 players in 3 columns: 1a 1b 1c 2c 2b 2a – 6 closes the ring, 3 columns keep the board within one screen). A black triangle on the edge between two neighbouring cards points to the next player; no arrow where the ring closes diagonally. A ring exists only with several card rows (phone); on desktop all cards stand in one row and the order is linear (owner-confirmed). The owner plays on an iPhone (top band rule above applies). Sample names of computer opponents: random pick of Thomas, Uwe, Patrick, Klaus, Tobi, Thorsten (old samples Anni/Bernd/Carla/Dieter are replaced in saved setups). Holz and Deckel fly between the middle and the player cards whenever they change owner (respects reduced motion).

Keep names/sayings separate from classification (`classify()` returns `name`, `historic`, `saying`, `label`) so they can be localized without touching rules.

## AI (computer players)

Implemented in `jule-engine.js`: one exact turn solver (dynamic programming over permanent holds, all 6^k outcomes, remaining throws) with a context utility; identical dice can get different decisions per throw number and seat.

- Known completed throws are fixed; unplayed opponents are modelled by a documented fair-dice policy (maximise percentile vs. a single throw). No future dice, no hidden information. Ties = fair share (Stechen).
- **Verteilen** (fear-driven): utility = −P(lose round) × (20 + expected Holz eaten, capped by middle). Last seat stops as soon as it is safe (Mauern); escape attempts when losing.
- **Abwerfen** (offensive): utility = P(win round) × (Holz discarded + escape bonus 3; 8 in the cap stage while nobody has escaped yet).
- Stechen announcement: random hoch/tief (blind, the die is covered). UI offers "Tipp" and optional diagnostics (risk, threshold, throws left).
- Tuning against owner examples is welcome; weights are parameters, not rules.

## Validation and extraction

`node --test tests/jule-engine.test.cjs` covers ranking/values/names, permanent holds, Ausverkauft cap, Schobbeholz, starter rotation, Stechen order and repetition, cap Durchmarsch and Abspielen (incl. simultaneous first escape), AI cases (Mauern, escape, discard), and 60 full computer matches conserving 13 Holz and 3 Deckel. Still verify touch/keyboard usage, save/resume (localStorage keys `kornsw-jule.v1.state` / `kornsw-jule.v1.setup`) and the real hosted/offline launch. Preserve application id and storage keys when extracting; move this skill and the test with the app and replace the relative hosting link with the canonical repository link. No desktop wrapper or backend without owner request.

**Shake to roll** (setup option "Schütteln zum Würfeln", stored as `setup.shake`): `devicemotion`, 3 acceleration peaks ≥ 13 m/s² within 800 ms (≥ 90 ms apart), then 1.3 s cooldown; acts exactly like WÜRFELN (only on a human turn when rolling is allowed, never during the 3 s showcase), short vibration where supported (not on iOS). iOS Safari needs `DeviceMotionEvent.requestPermission()` from a tap: requested on the checkbox and on Match starten / Fortsetzen / Revanche. The button always remains as alternative.
