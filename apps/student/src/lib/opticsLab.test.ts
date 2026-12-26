import assert from 'node:assert/strict';
import test from 'node:test';
import { labImage, opticsOf } from './opticsLab.ts';

test('convex lens images match the lens formula', () => {
  const far = labImage('convex_lens', 20, 60);
  assert.equal(Math.round(far.v), 30);
  assert.deepEqual([far.real, far.upright, far.larger], [true, false, false]);
  const near = labImage('convex_lens', 20, 10);
  assert.equal(Math.round(near.v), -20);
  assert.deepEqual([near.real, near.upright, near.larger], [false, true, true]);
  assert.equal(labImage('convex_lens', 20, 20).atInfinity, true);
});

test('mirrors use the mirror formula', () => {
  const cm = labImage('concave_mirror', 10, 30);
  assert.equal(Math.round(cm.v), -15);
  assert.equal(cm.real, true);
  const vx = labImage('convex_mirror', 10, 30);
  assert.equal(vx.real, false);
  assert.equal(vx.upright, true);
  assert.equal(labImage('concave_lens', 10, 30).real, false);
});

test('the optics setting is read from a problem scene', () => {
  assert.deepEqual(
    opticsOf({ objects: [{ kind: 'board' }, { kind: 'rays', optic: 'concave_mirror', focalLength: 15, objectDistance: 40 }] }),
    {
      optic: 'concave_mirror',
      f: 15,
      u: 40,
    },
  );
  assert.equal(opticsOf({ objects: [] }), null);
});
