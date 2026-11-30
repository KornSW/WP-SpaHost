/*
 * Jule – game engine (rules, match state machine and computer players).
 * Pure and self-contained: no DOM, no storage, no network. All randomness is injected (rng() -> [0,1)),
 * so the engine is deterministic under test. State objects are plain JSON (save/restore friendly).
 * Owner-confirmed family rules: see .agents/skills/demo-jule/SKILL.md (travels with this app).
 */
(function (root, factory) {
  const api = factory();
  if (typeof module === 'object' && module.exports) { module.exports = api; } else { root.JuleEngine = api; }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';

  const APP_ID = 'kornsw-jule';
  const SCHEMA = 1;
  const STICKS = 13;
  const CAPS = 3;
  const MAX_THROWS = 3;
  const LOSS_WEIGHT = 20;      // distribution: losing a round dominates the stick amount (loss aversion)
  const ESCAPE_BONUS = 3;      // discard: bonus for getting rid of all own sticks
  const FIRST_ESCAPE_BONUS = 8; // cap stage: first player without sticks lays down a cap

  // Historical names are display only – never used for rank or value.
  const MAX_PLAYERS = 6;
  const HISTORIC = { '125': 'Frankf-J.', '122': 'Jette', '566': 'Der alte Mann' };
  const SAYINGS = { '122': 'Nach der Jette komme Fette' };

  const num = (a, b) => a - b;

  // ---------------------------------------------------------------- classification

  const classCache = new Map();

  /**
   * Classifies three dice (order irrelevant). Ranking (high to low):
   * Moor 111 > Jule 124 > mit 6..mit 3 (116..113) > Drei Dicke 666..222 > mit 2 (112) > Straßen 654..321 > Zahlen (descending).
   * Values in Holz: Moor 8, Jule 7, mit X = X, Drei Dicke 3, Straße 2, Zahl 1.
   */
  function classify(dice) {
    const s = dice.slice().sort(num);
    const key = s.join('');
    const cached = classCache.get(key);
    if (cached) { return cached; }
    const [a, b, c] = s;
    const desc = '' + c + b + a;
    let cat; let rank; let value; let name;
    if (a === 1 && b === 1 && c === 1) { cat = 'moor'; rank = 7000; value = 8; name = 'Moor'; }
    else if (key === '124') { cat = 'jule'; rank = 6000; value = 7; name = 'Jule'; }
    else if (a === 1 && b === 1) { cat = 'mit'; rank = c >= 3 ? 5000 + c : 3000 + c; value = c; name = 'mit ' + c; }
    else if (a === b && b === c) { cat = 'dicke'; rank = 4000 + a; value = 3; name = 'Drei Dicke'; }
    else if (b === a + 1 && c === b + 1) { cat = 'strasse'; rank = 2000 + c; value = 2; name = key === '123' ? 'Achtzehn' : 'Straße'; }
    else { cat = 'zahl'; rank = 1000 + Number(desc); value = 1; name = HISTORIC[key] || ''; }
    // Owner notation: throws with ones (Moor 111, Jule 124, mit X 11X) ascending, everything else descending (422, 654).
    const notation = cat === 'moor' || cat === 'jule' || cat === 'mit' ? key : desc;
    const info = Object.freeze({
      key, desc, notation, cat, rank, value, name,
      historic: HISTORIC[key] || '',
      saying: SAYINGS[key] || '',
      label: name ? name + ' (' + notation + ')' : notation
    });
    classCache.set(key, info);
    return info;
  }

  // Equally likely outcomes of k fair dice, grouped as sorted multisets with probability.
  const OUTCOMES = [[{ v: [], p: 1 }]];
  for (let k = 1; k <= 3; k++) {
    const acc = new Map();
    const total = Math.pow(6, k);
    for (let n = 0; n < total; n++) {
      const v = [];
      let x = n;
      for (let i = 0; i < k; i++) { v.push(1 + (x % 6)); x = Math.floor(x / 6); }
      v.sort(num);
      const id = v.join('');
      const entry = acc.get(id) || { v, p: 0 };
      entry.p += 1 / total;
      acc.set(id, entry);
    }
    OUTCOMES.push([...acc.values()]);
  }

  /** All 56 distinct throws, ascending by rank, with single-throw probability. */
  const ALL_THROWS = OUTCOMES[3].map(o => ({ info: classify(o.v), p: o.p })).sort((x, y) => x.info.rank - y.info.rank);
  const VALUE_BY_RANK = new Map(ALL_THROWS.map(t => [t.info.rank, t.info.value]));
  const INFO_BY_RANK = new Map(ALL_THROWS.map(t => [t.info.rank, t.info]));
  const valueOf = rank => VALUE_BY_RANK.get(rank);

  function subMultisets(sorted) {
    const out = new Map();
    for (let m = 0; m < (1 << sorted.length); m++) {
      const keep = [];
      for (let i = 0; i < sorted.length; i++) { if (m & (1 << i)) { keep.push(sorted[i]); } }
      out.set(keep.join(''), keep);
    }
    return [...out.values()];
  }

  // ---------------------------------------------------------------- exact turn solver

  /**
   * Dynamic programming over one turn. State: permanently held dice (cannot return into the cup),
   * freshly thrown dice and remaining throws. Actions: stop, or put aside any part of the fresh dice and
   * throw the rest. Every reroll enumerates all equally likely outcomes exactly (at most 216 ordered).
   * utility(rank) evaluates a finished throw in the current context.
   */
  function createSolver(utility) {
    const uMemo = new Map();
    const memo = new Map();
    const U = rank => {
      let v = uMemo.get(rank);
      if (v === undefined) { v = utility(rank); uMemo.set(rank, v); }
      return v;
    };
    function decide(held, free, left) {
      const id = held.join('') + '|' + free.join('') + '|' + left;
      const known = memo.get(id);
      if (known) { return known; }
      const stopValue = U(classify(held.concat(free)).rank);
      const r = { stop: true, keep: free.slice(), value: stopValue, stopValue, rollValue: null, rollKeep: null };
      if (left > 0 && free.length > 0) {
        for (const keep of subMultisets(free)) {
          if (keep.length === free.length) { continue; }
          const nextHeld = held.concat(keep).sort(num);
          let ev = 0;
          for (const o of OUTCOMES[3 - nextHeld.length]) { ev += o.p * decide(nextHeld, o.v, left - 1).value; }
          if (r.rollValue === null || ev > r.rollValue + 1e-12) { r.rollValue = ev; r.rollKeep = keep; }
        }
        // Prefer stopping on (near) equality: never take a pointless risk.
        if (r.rollValue > stopValue + 1e-9) { r.stop = false; r.keep = r.rollKeep; r.value = r.rollValue; }
      }
      memo.set(id, r);
      return r;
    }
    return { decide, U };
  }

  /** Distribution of final ranks when a whole turn is played with the given solver's policy. */
  function policyDistribution(solver, maxThrows) {
    const memo = new Map();
    function dist(held, free, left) {
      const id = held.join('') + '|' + free.join('') + '|' + left;
      if (memo.has(id)) { return memo.get(id); }
      const d = solver.decide(held, free, left);
      let out;
      if (d.stop) {
        out = new Map([[classify(held.concat(free)).rank, 1]]);
      } else {
        out = new Map();
        const nextHeld = held.concat(d.keep).sort(num);
        for (const o of OUTCOMES[3 - nextHeld.length]) {
          for (const [rk, p] of dist(nextHeld, o.v, left - 1)) { out.set(rk, (out.get(rk) || 0) + o.p * p); }
        }
      }
      memo.set(id, out);
      return out;
    }
    const total = new Map();
    for (const o of OUTCOMES[3]) {
      for (const [rk, p] of dist([], o.v, maxThrows - 1)) { total.set(rk, (total.get(rk) || 0) + o.p * p); }
    }
    return [...total.entries()].map(([rank, p]) => ({ rank, p })).sort((x, y) => x.rank - y.rank);
  }

  // Documented opponent model for players who have not thrown yet: they maximise their expected percentile
  // against a single fair throw. Fair dice only – unplayed opponents are never treated as known results.
  function percentileUtility(rank) {
    let below = 0; let eq = 0;
    for (const t of ALL_THROWS) {
      if (t.info.rank < rank) { below += t.p; } else if (t.info.rank === rank) { eq += t.p; }
    }
    return below + eq / 2;
  }
  const oppCache = new Map();
  function opponentDistribution(maxThrows) {
    if (!oppCache.has(maxThrows)) { oppCache.set(maxThrows, policyDistribution(createSolver(percentileUtility), maxThrows)); }
    return oppCache.get(maxThrows);
  }

  function binom(n, k) { let r = 1; for (let i = 1; i <= k; i++) { r = r * (n - k + i) / i; } return r; }

  /**
   * Context-dependent evaluation of a finished throw.
   * ctx: { phase: 'dist'|'discard', center, mySticks, known: [ranks of completed throws this round],
   *        remaining: opponents still to throw after me, maxThrows, escapeBonus }
   * Ties are resolved by a fair Stechen, i.e. shared equally.
   */
  function contextUtility(ctx) {
    const opp = opponentDistribution(ctx.maxThrows);
    const r = ctx.remaining;
    const known = ctx.known;
    const split = rank => {
      let lo = 0; let eq = 0; let hi = 0;
      for (const o of opp) { if (o.rank < rank) { lo += o.p; } else if (o.rank === rank) { eq += o.p; } else { hi += o.p; } }
      return { lo, eq, hi };
    };
    // P(no remaining opponent on the "bad" side) with equal share of ties.
    const share = (pOther, pEq, tiesKnown) => {
      let s = 0;
      for (let j = 0; j <= r; j++) { s += binom(r, j) * Math.pow(pEq, j) * Math.pow(pOther, r - j) / (1 + tiesKnown + j); }
      return s;
    };
    if (ctx.phase === 'dist') {
      const metrics = rank => {
        if (known.some(k => k < rank)) { return { pLose: 0, expSticks: 0, safe: true }; }
        const ties = known.filter(k => k === rank).length;
        const { eq, hi } = split(rank);
        const pLose = share(hi, eq, ties);
        const base = Math.max(rank, ...known);
        // Expected penalty if losing: value of the round's highest throw (opponents conditioned on >= own).
        const cond = opp.filter(o => o.rank >= rank);
        const mass = cond.reduce((s, o) => s + o.p, 0);
        let expSticks;
        if (r === 0 || mass === 0) {
          expSticks = Math.min(ctx.center, valueOf(base));
        } else {
          expSticks = 0;
          let cum = 0; let prev = 0;
          for (const o of cond) {
            cum += o.p / mass;
            const pow = Math.pow(Math.min(cum, 1), r);
            expSticks += (pow - prev) * Math.min(ctx.center, valueOf(Math.max(base, o.rank)));
            prev = pow;
          }
        }
        return { pLose, expSticks, safe: false };
      };
      return { metrics, utility: rank => { const m = metrics(rank); return -m.pLose * (LOSS_WEIGHT + m.expSticks); } };
    }
    const bonus = ctx.escapeBonus === undefined ? ESCAPE_BONUS : ctx.escapeBonus;
    const metrics = rank => {
      const discard = Math.min(ctx.mySticks, valueOf(rank));
      const escape = discard >= ctx.mySticks;
      if (known.some(k => k > rank)) { return { pWin: 0, discard, escape }; }
      const ties = known.filter(k => k === rank).length;
      const { lo, eq } = split(rank);
      return { pWin: share(lo, eq, ties), discard, escape };
    };
    return { metrics, utility: rank => { const m = metrics(rank); return m.pWin * (m.discard + (m.escape ? bonus : 0)); } };
  }

  /**
   * Computer decision for a turn. turn: { dice:[3], locked:[3 bool], throws, maxThrows }.
   * Returns { type:'roll', keep:[indices to hold] } or { type:'stop' }, with diagnostics.
   */
  function aiChoose(turn, ctx) {
    if (turn.throws === 0) { return { type: 'roll', keep: [], diag: null }; }
    const cu = contextUtility(ctx);
    const solver = createSolver(cu.utility);
    const idx = [0, 1, 2];
    const heldIdx = idx.filter(i => turn.locked[i]);
    const freeIdx = idx.filter(i => !turn.locked[i]);
    const heldVals = heldIdx.map(i => turn.dice[i]).sort(num);
    const freeVals = freeIdx.map(i => turn.dice[i]).sort(num);
    const left = turn.maxThrows - turn.throws;
    const d = solver.decide(heldVals, freeVals, left);
    const now = classify(turn.dice);
    const diag = Object.assign({ phase: ctx.phase, rank: now.rank, label: now.label, throwsLeft: left,
      stopValue: d.stopValue, rollValue: d.rollValue, threshold: thresholdLabel(ctx) }, cu.metrics(now.rank));
    if (d.stop) { return { type: 'stop', keep: idx.slice(), diag }; }
    const pool = freeIdx.slice();
    const keep = heldIdx.slice();
    for (const v of d.keep) {
      const j = pool.findIndex(i => turn.dice[i] === v);
      keep.push(pool[j]);
      pool.splice(j, 1);
    }
    return { type: 'roll', keep: keep.sort(num), diag };
  }

  function thresholdLabel(ctx) {
    if (!ctx.known.length) { return ''; }
    const rank = ctx.phase === 'dist' ? Math.min(...ctx.known) : Math.max(...ctx.known);
    return INFO_BY_RANK.get(rank).label;
  }

  // ---------------------------------------------------------------- match state machine

  const die = rng => 1 + Math.floor(rng() * 6);
  const newTurn = () => ({ dice: [0, 0, 0], held: [false, false, false], locked: [false, false, false], throws: 0 });

  function addLog(st, text, kind) {
    st.seq += 1;
    st.log.push({ n: st.seq, text, kind: kind || 'info' });
    if (st.log.length > 300) { st.log.splice(0, st.log.length - 300); }
  }
  const nameOf = (st, seat) => st.players[seat].name;
  const holz = n => n + ' Holz';

  /** setup: { players: [{ name, type: 'human'|'cpu' }] } – 2..5 seats, the first seat is always human. */
  function newMatch(setup) {
    const list = (setup && setup.players) || [];
    if (list.length < 2 || list.length > MAX_PLAYERS) { throw new Error('Jule needs 2 to ' + MAX_PLAYERS + ' players'); }
    const players = list.map((p, i) => ({
      name: String((p && p.name) || '').trim().slice(0, 24) || 'Spieler ' + (i + 1),
      type: i === 0 ? 'human' : (p && p.type === 'cpu' ? 'cpu' : 'human'),
      sticks: 0,
      caps: 0
    }));
    const st = {
      schema: SCHEMA, appId: APP_ID, players,
      match: { stage: 'verteilen', gameNo: 0, capsInPlay: CAPS, capsGiven: 0, participants: players.map((_, i) => i), loser: null, durchmarsch: false },
      game: null, round: null, stechen: null, pause: null, log: [], seq: 0
    };
    addLog(st, 'Neues Match mit ' + players.map(p => p.name).join(', ') + '.', 'match');
    startGame(st, 0);
    return st;
  }

  function startGame(st, starter) {
    const m = st.match;
    m.gameNo += 1;
    st.players.forEach(p => { p.sticks = 0; });
    st.game = { no: m.gameNo, phase: 'dist', center: STICKS, participants: m.participants.slice(), escaped: [], firstEscapers: [], loser: null };
    st.round = null;
    addLog(st, 'Spiel ' + m.gameNo + (m.stage === 'abspielen' ? ' (Abspielen der Deckel)' : ' (Deckel verteilen)') + ' – ' + holz(STICKS) + ' in der Mitte.', 'game');
    startRound(st, starter);
  }

  function isEligible(st, seat) {
    const g = st.game;
    if (!g.participants.includes(seat)) { return false; }
    return g.phase === 'dist' || st.players[seat].sticks > 0;
  }

  function nextEligible(st, after) {
    const n = st.players.length;
    for (let i = 1; i <= n; i++) {
      const s = (after + i) % n;
      if (isEligible(st, s)) { return s; }
    }
    return -1;
  }

  function nextParticipant(st, after) {
    const n = st.players.length;
    for (let i = 1; i <= n; i++) {
      const s = (after + i) % n;
      if (st.match.participants.includes(s)) { return s; }
    }
    return -1;
  }

  function startRound(st, starter) {
    const g = st.game;
    const n = st.players.length;
    const order = [];
    for (let i = 0; i < n; i++) {
      const s = (starter + i) % n;
      if (isEligible(st, s)) { order.push(s); }
    }
    const schobbeholz = g.phase === 'dist' && g.center === 1;
    const no = st.round && st.round.game === g.no ? st.round.no + 1 : 1;
    st.round = { no, game: g.no, phase: g.phase, order, idx: 0, maxThrows: schobbeholz ? 1 : MAX_THROWS, schobbeholz, results: [], turn: newTurn() };
    if (schobbeholz) { addLog(st, 'Schobbeholz: 1 Holz – 1 Schmeiß! Jeder hat nur einen Wurf.', 'rule'); }
  }

  function currentSeat(st) {
    if (st.stechen) { return st.stechen.order[st.stechen.idx]; }
    if (st.pause || !st.round) { return -1; }
    return st.round.order[st.round.idx];
  }

  function assertTurn(st) {
    if (st.match.stage === 'ende' || st.pause || st.stechen || !st.round) { throw new Error('No dice turn active'); }
  }

  function canRoll(st) {
    if (st.match.stage === 'ende' || st.pause || st.stechen || !st.round) { return false; }
    const t = st.round.turn;
    return t.throws < st.round.maxThrows && t.held.some(h => !h);
  }

  function canStop(st) {
    return !!(st.round && !st.pause && !st.stechen && st.match.stage !== 'ende' && st.round.turn.throws > 0);
  }

  function canToggle(st, i) {
    if (!st.round || st.pause || st.stechen || st.match.stage === 'ende') { return false; }
    const t = st.round.turn;
    return t.throws > 0 && t.throws < st.round.maxThrows && !t.locked[i];
  }

  /** Put a freshly thrown die aside (or take it back before the next throw). Held dice of earlier throws are fixed. */
  function toggleHold(st, i) {
    if (!canToggle(st, i)) { throw new Error('Die cannot be changed'); }
    st.round.turn.held[i] = !st.round.turn.held[i];
    return st;
  }

  /** Sets the complete hold selection (used by the computer); locked dice must stay held. */
  function setHolds(st, keep) {
    assertTurn(st);
    const t = st.round.turn;
    for (let i = 0; i < 3; i++) {
      const want = keep.includes(i);
      if (t.locked[i] && !want) { throw new Error('Locked die cannot return into the cup'); }
      if (!t.locked[i] && want !== t.held[i]) { toggleHold(st, i); }
    }
    return st;
  }

  function roll(st, rng) {
    if (!canRoll(st)) { throw new Error('Throw not allowed'); }
    const t = st.round.turn;
    t.locked = t.held.slice();
    for (let i = 0; i < 3; i++) { if (!t.held[i]) { t.dice[i] = die(rng); } }
    t.throws += 1;
    if (t.throws >= st.round.maxThrows) { finishTurn(st); }
    return st;
  }

  function stop(st) {
    if (!canStop(st)) { throw new Error('Nothing thrown yet'); }
    finishTurn(st);
    return st;
  }

  function finishTurn(st) {
    const r = st.round;
    const t = r.turn;
    const seat = r.order[r.idx];
    const info = classify(t.dice);
    r.results.push({ seat, dice: t.dice.slice(), rank: info.rank, throws: t.throws });
    addLog(st, nameOf(st, seat) + ': ' + info.label + ' (' + t.throws + (t.throws === 1 ? ' Wurf' : ' Würfe') + ')' + (info.saying ? ' – „' + info.saying + '“' : ''), 'throw');
    r.idx += 1;
    r.turn = newTurn();
    if (r.idx >= r.order.length) { resolveRound(st); }
  }

  function resolveRound(st) {
    const r = st.round;
    const ranks = r.results.map(x => x.rank);
    if (r.phase === 'dist') {
      const worst = Math.min(...ranks);
      const tied = r.results.filter(x => x.rank === worst).map(x => x.seat);
      if (tied.length > 1) { beginStechen(st, 'loser', 'round', tied); } else { applyDistribution(st, tied[0]); }
    } else {
      const best = Math.max(...ranks);
      const tied = r.results.filter(x => x.rank === best).map(x => x.seat);
      if (tied.length > 1) { beginStechen(st, 'winner', 'round', tied); } else { applyDiscard(st, tied[0]); }
    }
  }

  // ---------------------------------------------------------------- Stechen ("rückwärts stülpen")

  /**
   * Tie-break with one die each. The last tied thrower starts, then backwards. The starter covers his die
   * and announces whether high or low wins; the player before him lifts the cup. Repeated (with new
   * announcement, reversed order) until a single winner/loser is clear.
   */
  function beginStechen(st, mode, purpose, candidates) {
    const order = st.round.results.map(x => x.seat).filter(s => candidates.includes(s)).reverse();
    st.stechen = { mode, purpose, candidates: order.slice(), order, iteration: 1, direction: null, rolls: {}, idx: 0 };
    const what = mode === 'loser' ? 'wer Holz frisst' : 'wer abwerfen darf';
    addLog(st, 'Gleichstand zwischen ' + order.map(s => nameOf(st, s)).join(', ') + ' – Stechen entscheidet, ' + what + '.', 'stechen');
  }

  function lifterOf(s, i) { return s.order[(i + 1) % s.order.length]; }

  function stechenAnnounce(st, direction, rng) {
    const s = st.stechen;
    if (!s || s.idx !== 0 || s.direction) { throw new Error('No announcement expected'); }
    if (direction !== 'hoch' && direction !== 'tief') { throw new Error('Direction must be hoch or tief'); }
    s.direction = direction;
    const seat = s.order[0];
    const v = die(rng);
    s.rolls[seat] = v;
    addLog(st, nameOf(st, seat) + ' stülpt und sagt an: „' + direction + ' gewinnt“. ' + nameOf(st, lifterOf(s, 0)) + ' hebt den Becher ab: ' + v + '.', 'stechen');
    s.idx = 1;
    return st;
  }

  function stechenRoll(st, rng) {
    const s = st.stechen;
    if (!s || !s.direction || s.idx < 1 || s.idx >= s.order.length) { throw new Error('No Stechen throw expected'); }
    const seat = s.order[s.idx];
    const v = die(rng);
    s.rolls[seat] = v;
    addLog(st, nameOf(st, seat) + ' stülpt, ' + nameOf(st, lifterOf(s, s.idx)) + ' hebt ab: ' + v + '.', 'stechen');
    s.idx += 1;
    if (s.idx >= s.order.length) { resolveStechen(st); }
    return st;
  }

  function resolveStechen(st) {
    const s = st.stechen;
    const vals = s.order.map(seat => s.rolls[seat]);
    const high = s.direction === 'hoch';
    const bestVal = high ? Math.max(...vals) : Math.min(...vals);
    const worstVal = high ? Math.min(...vals) : Math.max(...vals);
    const target = s.mode === 'winner' ? bestVal : worstVal;
    const keep = s.order.filter(seat => s.rolls[seat] === target);
    if (keep.length === 1) {
      const decided = keep[0];
      addLog(st, 'Stechen entschieden: ' + nameOf(st, decided) + (s.mode === 'winner' ? ' gewinnt.' : ' verliert.'), 'stechen');
      st.stechen = null;
      if (st.round.phase === 'dist') { applyDistribution(st, decided); } else { applyDiscard(st, decided); }
      return;
    }
    s.iteration += 1;
    s.order = s.order.slice().reverse().filter(seat => keep.includes(seat));
    s.direction = null;
    s.rolls = {};
    s.idx = 0;
    addLog(st, 'Wieder gleich – nochmal stülpen, diesmal in umgekehrter Reihenfolge.', 'stechen');
  }

  // ---------------------------------------------------------------- round outcomes

  function bestResult(st) {
    return st.round.results.reduce((a, b) => (b.rank > a.rank ? b : a));
  }

  function applyDistribution(st, loser) {
    const g = st.game;
    const best = bestResult(st);
    const info = classify(best.dice);
    const amount = Math.min(g.center, info.value);
    const soldOut = info.value >= g.center;
    const lines = [];
    lines.push('Höchster Wurf: ' + info.label + ' von ' + nameOf(st, best.seat) + ' = ' + holz(info.value) + '.');
    if (soldOut) { lines.push('Ausverkauft – mehr als die Mitte hergibt.'); }
    g.center -= amount;
    st.players[loser].sticks += amount;
    lines.push(nameOf(st, loser) + ' frisst ' + holz(amount) + '. In der Mitte: ' + holz(g.center) + '.');
    addLog(st, lines.join(' '), 'result');
    if (g.center === 0) {
      g.phase = 'discard';
      const escaped = g.participants.filter(s => st.players[s].sticks === 0);
      const holders = g.participants.filter(s => st.players[s].sticks > 0);
      escaped.forEach(s => { if (!g.escaped.includes(s)) { g.escaped.push(s); } });
      if (holders.length === 1) {
        lines.push('Durchmarsch! ' + nameOf(st, holders[0]) + ' hat alle ' + holz(STICKS) + '.');
      } else {
        lines.push('Die Mitte ist leer – jetzt wird abgeworfen.' + (escaped.length ? ' Ohne Holz raus: ' + escaped.map(s => nameOf(st, s)).join(', ') + '.' : ''));
      }
      // Cap stage: everyone who is out at the same moment counts as first and lays down a Deckel (no Stechen).
      if (st.match.stage === 'abspielen' && !g.firstEscapers.length && escaped.length) {
        g.firstEscapers = escaped.slice();
      }
    }
    finalizeRound(st, lines, loser);
  }

  function applyDiscard(st, winner) {
    const g = st.game;
    const res = st.round.results.find(x => x.seat === winner);
    const info = classify(res.dice);
    const p = st.players[winner];
    const amount = Math.min(p.sticks, info.value);
    p.sticks -= amount;
    g.center += amount;
    const lines = ['Höchster Wurf: ' + info.label + ' von ' + p.name + ' – wirft ' + holz(amount) + ' ab.'];
    if (p.sticks === 0) {
      g.escaped.push(winner);
      lines.push(p.name + ' ist alles Holz los.');
      if (st.match.stage === 'abspielen' && !g.firstEscapers.length) { g.firstEscapers = [winner]; }
    }
    addLog(st, lines.join(' '), 'result');
    finalizeRound(st, lines, winner);
  }

  /**
   * The seating circle never changes, only the entry point: after Verteilen the player after the one who ate
   * Holz starts; after Abwerfen the one who discarded starts himself (or, if he is out now, the next one).
   */
  function finalizeRound(st, lines, actor) {
    const g = st.game;
    if (g.phase === 'discard') {
      const holders = g.participants.filter(s => st.players[s].sticks > 0);
      if (holders.length === 1) { endGame(st, holders[0], lines); return; }
    }
    const discarder = st.round.phase === 'discard';
    const starter = discarder && isEligible(st, actor) ? actor : nextEligible(st, actor);
    lines.push('Nächster Anfang: ' + nameOf(st, starter) + '.');
    st.pause = { kind: 'round', title: 'Runde ' + st.round.no + ' beendet', lines, starter };
  }

  function endGame(st, loser, lines) {
    const m = st.match;
    const g = st.game;
    g.loser = loser;
    const durchmarsch = st.players[loser].sticks === STICKS && g.escaped.length === g.participants.length - 1 && g.center === 0;
    lines.push(nameOf(st, loser) + ' verliert Spiel ' + g.no + '.');
    if (m.stage === 'verteilen') {
      st.players[loser].caps += 1;
      m.capsGiven += 1;
      lines.push(nameOf(st, loser) + ' bekommt einen Deckel (' + m.capsGiven + ' von ' + CAPS + ' vergeben).');
      if (st.players[loser].caps === CAPS) {
        m.durchmarsch = true;
        return endMatch(st, loser, lines.concat(['Durchmarsch: alle drei Deckel!']));
      }
      if (m.capsGiven === CAPS) {
        m.stage = 'abspielen';
        m.participants = st.players.map((_, i) => i).filter(i => st.players[i].caps > 0);
        lines.push('Alle Deckel verteilt – jetzt wird abgespielt zwischen ' + m.participants.map(s => nameOf(st, s)).join(', ') + '.');
      }
    } else {
      const first = g.firstEscapers;
      first.forEach(w => { st.players[w].caps -= 1; m.capsInPlay -= 1; });
      lines.push(first.map(w => nameOf(st, w)).join(' und ') + (first.length === 1 ? ' war zuerst alles Holz los und legt einen Deckel ab.' : ' waren gleichzeitig zuerst alles Holz los und legen je einen Deckel ab.'));
      const holders = st.players.map((_, i) => i).filter(i => st.players[i].caps > 0);
      if (holders.length === 1) {
        return endMatch(st, holders[0], lines);
      }
      m.participants = holders;
    }
    addLog(st, lines.slice(-3).join(' '), 'game');
    const starter = nextParticipant(st, loser);
    lines.push('Neues Spiel, es beginnt ' + nameOf(st, starter) + '.');
    st.pause = { kind: 'game', title: (durchmarsch ? 'Durchmarsch! ' : '') + 'Spiel ' + g.no + ' beendet', lines, starter };
  }

  function endMatch(st, loser, lines) {
    const m = st.match;
    m.stage = 'ende';
    m.loser = loser;
    lines.push(nameOf(st, loser) + ' hat das Match verloren' + (st.players[loser].caps > 1 ? ' – die restlichen Deckel liegen alle bei ' + nameOf(st, loser) : '') + '.');
    addLog(st, lines[lines.length - 1], 'match');
    st.pause = { kind: 'match', title: 'Match beendet', lines, starter: -1 };
  }

  /** Continue after a round or game summary. */
  function next(st) {
    const p = st.pause;
    if (!p || p.kind === 'match') { throw new Error('Nothing to continue'); }
    st.pause = null;
    if (p.kind === 'round') { startRound(st, p.starter); } else { startGame(st, p.starter); }
    return st;
  }

  /** Context for the computer player whose turn it is. */
  function aiContext(st) {
    const r = st.round;
    const g = st.game;
    const seat = r.order[r.idx];
    return {
      phase: g.phase, center: g.center, mySticks: st.players[seat].sticks,
      known: r.results.map(x => x.rank), remaining: r.order.length - r.idx - 1, maxThrows: r.maxThrows,
      escapeBonus: st.match.stage === 'abspielen' && !g.firstEscapers.length ? FIRST_ESCAPE_BONUS : ESCAPE_BONUS
    };
  }

  function aiTurn(st) {
    const r = st.round;
    return aiChoose({ dice: r.turn.dice, locked: r.turn.locked, throws: r.turn.throws, maxThrows: r.maxThrows }, aiContext(st));
  }

  /** Invariant check: 13 sticks and 3 caps (in play + laid down) are conserved. */
  function checkInvariants(st) {
    const sticks = st.players.reduce((s, p) => s + p.sticks, 0) + (st.game ? st.game.center : STICKS);
    const caps = st.players.reduce((s, p) => s + p.caps, 0);
    const expectedCaps = st.match.stage === 'verteilen' ? st.match.capsGiven : st.match.capsInPlay;
    return sticks === STICKS && caps === expectedCaps && st.players.every(p => p.sticks >= 0 && p.caps >= 0);
  }

  function isValidState(st) {
    return !!(st && st.schema === SCHEMA && st.appId === APP_ID && Array.isArray(st.players) && st.players.length >= 2
      && st.players.length <= MAX_PLAYERS && st.match && st.game && Array.isArray(st.log) && checkInvariants(st));
  }

  /** Who has to act now: { seat, kind: 'turn'|'announce'|'stechen'|'pause'|'end' }. */
  function actor(st) {
    if (st.pause) { return { seat: -1, kind: st.pause.kind === 'match' ? 'end' : 'pause' }; }
    if (st.stechen) { return { seat: st.stechen.order[st.stechen.idx], kind: st.stechen.idx === 0 ? 'announce' : 'stechen' }; }
    return { seat: st.round.order[st.round.idx], kind: 'turn' };
  }

  function createRandom(seed) {
    let a = seed >>> 0;
    return function () {
      a = (a + 0x6D2B79F5) >>> 0;
      let t = a;
      t = Math.imul(t ^ (t >>> 15), t | 1);
      t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
      return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
  }

  return {
    APP_ID, SCHEMA, STICKS, CAPS, MAX_THROWS, ALL_THROWS,
    classify, createSolver, policyDistribution, opponentDistribution, contextUtility, aiChoose, aiContext, aiTurn,
    newMatch, roll, stop, toggleHold, setHolds, canRoll, canStop, canToggle, next,
    stechenAnnounce, stechenRoll, currentSeat, actor, checkInvariants, isValidState, createRandom, MAX_PLAYERS,
    _internal: { startGame, startRound, endGame, applyDistribution, beginStechen, nextEligible }
  };
});
