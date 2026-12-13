/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { isRight, nextLevel } from './ladder.ts';

test('ladder: the same rule as the server', () => {
  assert.equal(nextLevel(1, true, 'sure', 0, 0), 2);
  assert.equal(nextLevel(5, true, null, 0, 0), 5);
  assert.equal(nextLevel(3, true, 'guess', 0, 0), 3);
  assert.equal(nextLevel(3, true, 'think', 1, 0), 3);
  assert.equal(nextLevel(3, false, 'sure', 0, 1), 3);
  assert.equal(nextLevel(3, false, null, 0, 2), 2);
  assert.equal(nextLevel(1, false, null, 0, 5), 1);
});

test('checking answers offline', () => {
  assert.equal(isRight('single', 'B', ['B']), true);
  assert.equal(isRight('single', 'A', ['B']), false);
  assert.equal(isRight('multiple', ['C', 'A'], ['A', 'C']), true);
  assert.equal(isRight('multiple', ['A'], ['A', 'C']), false);
  assert.equal(isRight('numerical', '15', { value: 15, tolerance: 0.1 }), true);
  assert.equal(isRight('numerical', 15.05, { value: 15, tolerance: 0.1 }), true);
  assert.equal(isRight('integer', 49, { value: 50, tolerance: 0.1 }), false);
  assert.equal(isRight('numerical', 'abc', { value: 15, tolerance: 0.1 }), false);
  assert.equal(isRight('single', null, ['B']), false);
});
