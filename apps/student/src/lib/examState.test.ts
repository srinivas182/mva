/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { clock, counts, hasAnswer, merge, stateOf, tourPaper } from './examState.ts';

const r = (question_id: number, answer: string | string[] | number | null, marked = false, visited = true, seconds = 0) => ({
  question_id,
  answer,
  marked,
  visited,
  seconds,
});

test('palette: the five NTA states', () => {
  assert.equal(stateOf(undefined), 'not_visited');
  assert.equal(stateOf(r(1, null, false, false)), 'not_visited');
  assert.equal(stateOf(r(1, null)), 'not_answered');
  assert.equal(stateOf(r(1, 'B')), 'answered');
  assert.equal(stateOf(r(1, null, true)), 'marked');
  assert.equal(stateOf(r(1, 'B', true)), 'answered_marked');
  assert.equal(stateOf(r(1, [], false)), 'not_answered');
  assert.equal(stateOf(r(1, 0)), 'answered', 'zero is a numerical answer');
  assert.equal(hasAnswer(' '), false);
});

test('palette counts and merging the phone copy with the server copy', () => {
  const merged = merge([r(1, 'A', false, true, 30), r(2, null, false, true, 50)], {
    2: r(2, 'C', true, true, 20),
    3: r(3, null, false, true, 5),
  });
  assert.equal(merged[2].answer, 'C');
  assert.equal(merged[2].seconds, 50);
  assert.deepEqual(counts(merged, [1, 2, 3, 4]), { not_visited: 1, not_answered: 1, answered: 1, marked: 0, answered_marked: 1 });
});

test('clock', () => {
  assert.equal(clock(2700), '45:00');
  assert.equal(clock(10800), '3:00:00');
  assert.equal(clock(-5), '0:00');
  assert.equal(clock(65), '1:05');
});

test('the practice round has every kind of exam-screen step and is never saved (Sprint 14A)', () => {
  const p = tourPaper(Date.parse('2026-12-15T10:00:00Z'));
  assert.equal(p.id < 0, true);
  const qs = p.sections[0].questions;
  assert.equal(qs.length, 5);
  assert.ok(qs.some((x) => x.answer_type === 'numerical'));
  assert.equal(p.deadline_at, '2026-12-15T10:10:00.000Z');
});
