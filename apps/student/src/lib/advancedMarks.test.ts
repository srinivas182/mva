import assert from 'node:assert/strict';
import test from 'node:test';
import { iitMarks, sureOnly } from './advancedMarks.ts';

test('IIT partial marking matches the official rule', () => {
  assert.equal(iitMarks(['A', 'B', 'C', 'D'], ['A', 'B', 'C']), 3);
  assert.equal(iitMarks(['A', 'B', 'C'], ['A', 'C']), 2);
  assert.equal(iitMarks(['B', 'D'], ['D']), 1);
  assert.equal(iitMarks(['B', 'D'], ['B', 'D']), 4);
  assert.equal(iitMarks(['B', 'D'], ['B', 'C']), -1);
  assert.equal(iitMarks(['C'], []), 0);
});

test('leaving out the unsure ticks is shown only when it would have scored more', () => {
  assert.deepEqual(sureOnly(['A', 'B', 'C'], ['A', 'B', 'D'], ['D']), { marks: 2, left: ['D'] });
  assert.equal(sureOnly(['A', 'B', 'C'], ['A', 'B', 'C'], ['C']), null); // the unsure tick was right
  assert.equal(sureOnly(['A', 'B'], ['A', 'B'], []), null);
});
