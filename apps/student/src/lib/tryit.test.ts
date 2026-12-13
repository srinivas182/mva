/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { lensImage, lensIn, nextLevel, tryStep } from './tryit.ts';

test('thin lens: 2f gives 2f, inverted, same size', () => {
  const img = lensImage('convex_lens', 10, 20);
  assert.equal(img.v, 20);
  assert.equal(img.magnification, -1);
  assert.equal(img.real, true);
  assert.equal(img.upright, false);
});

test('thin lens: inside f is virtual and magnified; at f is at infinity; concave is always virtual', () => {
  const inside = lensImage('convex_lens', 10, 5);
  assert.equal(inside.v, -10);
  assert.equal(inside.real, false);
  assert.equal(inside.upright, true);
  assert.equal(lensImage('convex_lens', 10, 10).v, null);
  const concave = lensImage('concave_lens', 10, 20);
  assert.ok((concave.v ?? 0) < 0 && concave.upright && Math.abs(concave.magnification ?? 0) < 1);
});

test('every step has exactly one right answer and the right numbers', () => {
  for (const optic of ['convex_lens', 'concave_lens'] as const) {
    for (let level = 1; level <= 4; level++) {
      const s = tryStep(optic, 10, level);
      assert.equal(s.options.filter((o) => o.correct).length, 1);
      assert.ok(s.hint.length > 10);
    }
  }
  assert.match(tryStep('convex_lens', 10, 2).options[0].text, /^15 cm/); // u = 30, f = 10 → v = 15
  assert.equal(tryStep('convex_lens', 10, 3).objectDistance, 5);
});

test('toughness rises after right answers and eases after wrong ones', () => {
  assert.equal(nextLevel(1, true), 2);
  assert.equal(nextLevel(4, true), 4);
  assert.equal(nextLevel(3, false), 2);
  assert.equal(nextLevel(1, false), 1);
});

test('finds a lens in a scene, ignores mirrors', () => {
  assert.deepEqual(lensIn({ objects: [{ id: 'r', kind: 'rays', optic: 'convex_lens', focalLength: 12 }] }), {
    id: 'r',
    optic: 'convex_lens',
    f: 12,
  });
  assert.equal(lensIn({ objects: [{ id: 'm', kind: 'rays', optic: 'concave_mirror', focalLength: 12 }] }), null);
  assert.equal(lensIn(null), null);
});
