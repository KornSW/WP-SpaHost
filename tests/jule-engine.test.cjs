// Rule, AI and state-machine tests for the bundled Jule demo (TTC Ginsheim variant). Run: node --test tests/jule-engine.test.cjs
const test = require('node:test');
const assert = require('node:assert/strict');
const E = require('../kornsw-spahost/assets/demos/kornsw-jule/jule-engine.js');

const rank = d => E.classify(d).rank;
const seq = values => { let i = 0; return () => (values[i++ % values.length] - 1) / 6 + 0.01; };

test('ranking chain of the TTC Ginsheim variant', () => {
  const chain = [[1,1,1],[1,2,4],[1,1,6],[1,1,5],[1,1,4],[1,1,3],[6,6,6],[5,5,5],[2,2,2],[1,1,2],[6,5,4],[5,4,3],[4,3,2],[3,2,1],[6,6,5],[6,6,4],[4,3,1],[2,2,1]];
  for (let i = 1; i < chain.length; i++) {
    assert.ok(rank(chain[i - 1]) > rank(chain[i]), chain[i - 1].join('') + ' > ' + chain[i].join(''));
  }
});

test('stick values and names', () => {
  const v = d => E.classify(d).value;
  assert.equal(v([1,1,1]), 8); assert.equal(v([4,2,1]), 7); assert.equal(v([6,1,1]), 6); assert.equal(v([3,1,1]), 3);
  assert.equal(v([2,1,1]), 2); assert.equal(v([5,5,5]), 3); assert.equal(v([3,2,1]), 2); assert.equal(v([6,5,4]), 2); assert.equal(v([6,6,5]), 1);
  assert.equal(E.classify([1,1,6]).name, 'mit 6');
  assert.equal(E.classify([3,2,1]).name, 'Achtzehn');
  assert.equal(E.classify([2,2,1]).name, 'Jette');
  assert.equal(E.classify([2,1,2]).saying, 'Nach der Jette komme Fette');
  assert.equal(E.classify([5,2,1]).name, 'Frankf-J.');
  assert.equal(E.classify([6,5,6]).name, 'Der alte Mann');
  assert.equal(E.classify([5,2,1]).value, 1, 'historical names carry no value');
  assert.equal(E.classify([4,2,6]).label, '642');
  assert.equal(E.classify([5,1,1]).label, 'mit 5 (115)', 'throws with ones are written ascending');
  assert.equal(E.classify([4,2,1]).notation, '124');
  assert.equal(E.classify([2,4,2]).notation, '422');
});

test('56 distinct throws, probabilities sum to one', () => {
  assert.equal(E.ALL_THROWS.length, 56);
  assert.equal(new Set(E.ALL_THROWS.map(t => t.info.rank)).size, 56);
  assert.ok(Math.abs(E.ALL_THROWS.reduce((s, t) => s + t.p, 0) - 1) < 1e-12);
  for (const m of [1, 3]) {
    assert.ok(Math.abs(E.opponentDistribution(m).reduce((s, o) => s + o.p, 0) - 1) < 1e-9);
  }
});

function match(n, cpu = true) {
  return E.newMatch({ players: Array.from({ length: n }, (_, i) => ({ name: 'P' + i, type: i && cpu ? 'cpu' : 'human' })) });
}

test('held dice are permanent and the player may stop early', () => {
  const st = match(2);
  E.roll(st, seq([1, 4, 6]));
  E.toggleHold(st, 0);
  E.roll(st, seq([2, 3]));
  assert.deepEqual(st.round.turn.dice, [1, 2, 3]);
  assert.ok(!E.canToggle(st, 0), 'die put aside before the 2nd throw cannot go back into the cup');
  assert.throws(() => E.setHolds(st, [1]));
  E.stop(st);
  assert.equal(st.round.results[0].throws, 2);
  assert.equal(st.round.results[0].rank, rank([1, 2, 3]));
});

test('round: lowest eats value of highest throw; next starter follows recipient', () => {
  const st = match(3);
  E.roll(st, seq([1, 2, 4])); E.stop(st);           // P0 Jule
  E.roll(st, seq([6, 5, 3])); E.stop(st);           // P1 653
  E.roll(st, seq([4, 3, 1])); E.stop(st);           // P2 431 lowest
  assert.equal(st.players[2].sticks, 7);
  assert.equal(st.game.center, 6);
  assert.equal(st.pause.starter, 0);
  E.next(st);
  assert.deepEqual(st.round.order, [0, 1, 2]);
});

test('discarding: the discarder starts the next round himself, the circle stays', () => {
  const st = match(4);
  st.game.center = 0; st.game.phase = 'discard';
  st.players.forEach(p => { p.sticks = 3; }); st.players[3].sticks = 4;
  E._internal.startRound(st, 0);
  E.roll(st, seq([4, 3, 1])); E.stop(st);           // P0 431 lowest
  E.roll(st, seq([6, 5, 3])); E.stop(st);           // P1 653
  E.roll(st, seq([1, 1, 2])); E.stop(st);           // P2 mit 2 – discards 2, keeps 1
  E.roll(st, seq([6, 6, 4])); E.stop(st);           // P3 664
  assert.equal(st.players[2].sticks, 1);
  assert.equal(st.pause.starter, 2, 'the discarder starts');
  E.next(st);
  assert.deepEqual(st.round.order, [2, 3, 0, 1], 'seating circle unchanged');

  E.roll(st, seq([1, 2, 4])); E.stop(st);           // P2 Jule – discards his last Holz, out
  E.roll(st, seq([4, 3, 1])); E.stop(st);
  E.roll(st, seq([6, 5, 3])); E.stop(st);
  E.roll(st, seq([6, 6, 4])); E.stop(st);
  assert.equal(st.players[2].sticks, 0);
  assert.equal(st.pause.starter, 3, 'discarder is out: the next one in the circle starts');
  E.next(st);
  assert.deepEqual(st.round.order, [3, 0, 1]);
});

test('Ausverkauft is capped by the center and Schobbeholz allows one throw', () => {
  const st = match(2);
  st.game.center = 3;
  E._internal.startRound(st, 0);
  E.roll(st, seq([1, 1, 1])); E.stop(st);
  E.roll(st, seq([6, 4, 2])); E.stop(st);
  assert.equal(st.players[1].sticks, 3);
  assert.equal(st.game.phase, 'discard');
  const st2 = match(2);
  st2.game.center = 1; st2.players[0].sticks = 12;
  E._internal.startRound(st2, 0);
  assert.equal(st2.round.maxThrows, 1);
  E.roll(st2, seq([6, 4, 2]));
  assert.equal(st2.round.idx, 1, 'one throw counts immediately');
});

test('Stechen: backwards, announced direction, repeated reversed until decided', () => {
  const st = match(3);
  E.roll(st, seq([6, 6, 6])); E.stop(st);
  E.roll(st, seq([4, 3, 1])); E.stop(st);
  E.roll(st, seq([4, 3, 1])); E.stop(st);
  assert.ok(st.stechen);
  assert.deepEqual(st.stechen.order, [2, 1], 'last tied thrower starts');
  assert.equal(E.actor(st).kind, 'announce');
  E.stechenAnnounce(st, 'hoch', seq([3]));
  E.stechenRoll(st, seq([3]));
  assert.ok(st.stechen, 'tie again');
  assert.deepEqual(st.stechen.order, [1, 2], 'reversed order');
  E.stechenAnnounce(st, 'tief', seq([2]));
  E.stechenRoll(st, seq([5]));
  assert.equal(st.stechen, null);
  assert.equal(st.players[2].sticks, 3, 'tief wins: higher die loses and eats Drei Dicke = 3');
});

test('Durchmarsch with caps ends the match; caps are laid down in Abspielen', () => {
  const st = match(3);
  st.players[1].caps = 2; st.match.capsGiven = 2;
  E._internal.endGame(st, 1, []);
  assert.equal(st.match.stage, 'ende');
  assert.equal(st.match.loser, 1);
  assert.ok(st.match.durchmarsch);

  const st2 = match(3);
  st2.players[0].caps = 1; st2.players[1].caps = 1; st2.match.capsGiven = 2;
  E._internal.endGame(st2, 2, []);
  assert.equal(st2.match.stage, 'abspielen');
  assert.deepEqual(st2.match.participants, [0, 1, 2]);
  assert.equal(st2.pause.starter, 0, 'starter is next after the loser');
  E.next(st2);
  st2.game.firstEscapers = [0];
  E._internal.endGame(st2, 1, []);
  assert.equal(st2.players[0].caps, 0);
  assert.deepEqual(st2.match.participants, [1, 2]);
  E.next(st2);
  assert.deepEqual(st2.game.participants, [1, 2]);
  st2.game.firstEscapers = [2];
  E._internal.endGame(st2, 1, []);
  assert.equal(st2.match.stage, 'ende');
  assert.equal(st2.match.loser, 1, 'two remaining caps on the same person');
});

const ctx = (o) => Object.assign({ phase: 'dist', center: 13, mySticks: 0, known: [], remaining: 0, maxThrows: 3 }, o);
const turn = (dice, throws, locked = [false, false, false]) => ({ dice, locked, throws, maxThrows: 3 });

test('AI: last seat walls (Mauern) on a weak throw that is already safe', () => {
  // A street 432 beats the known number 531, so the last seat cannot lose any more.
  const d = E.aiChoose(turn([4, 3, 2], 1), ctx({ known: [rank([1, 2, 4]), rank([5, 3, 1])] }));
  assert.equal(d.type, 'stop');
  assert.equal(d.diag.pLose, 0);
});

test('AI: escapes from a losing throw and keeps rolling on the last chance', () => {
  const d = E.aiChoose(turn([6, 4, 2], 2), ctx({ known: [rank([6, 6, 6])] }));
  assert.equal(d.type, 'roll');
});

test('AI: same dice, first vs last throw differ in decision for the first seat', () => {
  const first = E.aiChoose(turn([6, 5, 3], 1), ctx({ remaining: 3 }));
  assert.equal(first.type, 'roll', 'weak first throw at first seat is improved');
  const lastSeatSafe = E.aiChoose(turn([6, 5, 3], 1), ctx({ known: [rank([5, 4, 1])] }));
  assert.equal(lastSeatSafe.type, 'stop');
});

test('AI: keeps ones, never rerolls locked dice', () => {
  const d = E.aiChoose(turn([1, 1, 5], 1), ctx({ remaining: 2 }));
  if (d.type === 'roll') { assert.ok(d.keep.includes(0) && d.keep.includes(1)); }
  const locked = E.aiChoose(turn([1, 6, 5], 2, [true, false, false]), ctx({ remaining: 2 }));
  if (locked.type === 'roll') { assert.ok(locked.keep.includes(0)); }
});

test('AI discard: must roll when beaten, stops on a sure full escape', () => {
  const beaten = E.aiChoose(turn([6, 5, 4], 2), ctx({ phase: 'discard', mySticks: 4, known: [rank([1, 2, 4])] }));
  assert.equal(beaten.type, 'roll');
  const escape = E.aiChoose(turn([6, 1, 1], 1), ctx({ phase: 'discard', mySticks: 2, known: [rank([6, 5, 4])] }));
  assert.equal(escape.type, 'stop');
});

test('full computer matches terminate and conserve 13 sticks and 3 caps', () => {
  for (let m = 0; m < 60; m++) {
    const rng = E.createRandom(1000 + m);
    const n = 2 + (m % 5);   // 2..6 players
    const st = match(n);
    st.players.forEach(p => { p.type = 'cpu'; });
    let steps = 0;
    while (st.match.stage !== 'ende') {
      assert.ok(++steps < 50000, 'terminates');
      const a = E.actor(st);
      if (a.kind === 'pause') { E.next(st); }
      else if (a.kind === 'announce') { E.stechenAnnounce(st, rng() < 0.5 ? 'hoch' : 'tief', rng); }
      else if (a.kind === 'stechen') { E.stechenRoll(st, rng); }
      else {
        const c = E.aiTurn(st);
        if (c.type === 'stop') { E.stop(st); } else { E.setHolds(st, c.keep); E.roll(st, rng); }
      }
      assert.ok(E.checkInvariants(st), 'invariants');
      assert.ok(E.isValidState(JSON.parse(JSON.stringify(st))), 'serialisable');
    }
    assert.ok(st.match.loser >= 0 && st.match.loser < n);
    assert.ok(st.players[st.match.loser].caps > 0);
  }
});

test('cap stage: all players out at the same moment lay down a Deckel each', () => {
  const st = match(3);
  st.players.forEach(p => { p.caps = 1; });
  Object.assign(st.match, { stage: 'abspielen', capsGiven: 3, capsInPlay: 3, participants: [0, 1, 2] });
  E._internal.startGame(st, 0);
  st.game.center = 1; st.players[2].sticks = 12;
  E._internal.startRound(st, 0);
  E.roll(st, seq([6, 6, 6]));
  E.roll(st, seq([5, 5, 5]));
  E.roll(st, seq([4, 3, 1]));
  assert.deepEqual(st.game.firstEscapers, [0, 1]);
  assert.equal(st.stechen, null, 'no Stechen for simultaneous escape');
  assert.equal(st.players[0].caps + st.players[1].caps, 0);
  assert.equal(st.match.stage, 'ende');
  assert.equal(st.match.loser, 2, 'remaining Deckel lies with one person: lost directly');
});
