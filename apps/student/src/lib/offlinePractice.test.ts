/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import type { PackQuestion, PracticePack } from '@mva/shared';
import { applyPackChanges, OfflineRun } from './offlinePractice.ts';

function q(id: number, level: number, pattern: number, type: 'single' | 'numerical' = 'single'): PackQuestion {
  return {
    id,
    stem: `Q${id}`,
    answer_type: type,
    level,
    kind: `type ${pattern}`,
    hints: 2,
    estimated_seconds: 60,
    demo: true,
    from_notebook: false,
    pattern_id: pattern,
    hint_texts: [`h${id}a`, `h${id}b`],
    answer: type === 'single' ? ['A'] : { value: 10, tolerance: 0.1 },
    options:
      type === 'single'
        ? [
            { label: 'A', text: 'right', correct: true, chosen: false, why_not: null },
            { label: 'B', text: 'wrong', correct: false, chosen: false, why_not: 'because' },
          ]
        : [],
    solution: ['step'],
    concept: 'idea',
  };
}

const pack: PracticePack = {
  unit_id: 7,
  chapter: 'Optics',
  version: 'v1',
  level: 1,
  rules: { session_size: 6, revise_size: 4, max_level: 5, down_after_wrong: 2 },
  questions: [q(1, 1, 1), q(2, 1, 2), q(3, 2, 1), q(4, 2, 3, 'numerical'), q(5, 3, 2), q(6, 3, 3), q(7, 4, 1), q(8, 5, 2), q(9, 1, 3)],
};
const words = { cheer: (k: string, l: number) => `${k}:${l}`, done: (a: number, b: number) => `${a}->${b}` };
let n = 0;
const run = () =>
  new OfflineRun(
    pack,
    'practice',
    words,
    () => `c${++n}`,
    () => 0,
  );
const right = (r: OfflineRun) => (r.current!.answer_type === 'single' ? 'A' : 10);

test('offline: the question on screen never shows the answer', () => {
  const s = run().step()!;
  assert.equal('answer' in s.question, false);
  assert.equal('hint_texts' in s.question, false);
  assert.deepEqual(Object.keys(s.question.options[0]).sort(), ['label', 'text']);
});

test('offline: right answers climb, picks vary the question type, and answers are kept for sync', () => {
  const r = run();
  const patterns: (number | null)[] = [];
  let out;
  do {
    patterns.push(r.current!.pattern_id);
    out = r.answer(right(r), 'sure', false, 20);
  } while (out.next);
  assert.equal(r.level, 5);
  assert.deepEqual(patterns.slice(0, 3).sort(), [1, 2, 3]);
  assert.equal(out.summary!.answered, 6);
  assert.equal(out.summary!.message, '1->5');
  const sitting = r.toSitting(3, true);
  assert.equal(sitting.answers.length, 6);
  assert.equal(new Set(sitting.answers.map((a) => a.client_id)).size, 6);
});

test('offline: hints keep the level; two wrong in a row step down; a wrong answer is noted for the notebook', () => {
  const r = run();
  r.answer(right(r), null, false, 5); // level 2
  assert.equal(r.hint()!.index, 1);
  assert.equal(r.hint()!.index, 2);
  const withHint = r.answer(right(r), null, false, 5);
  assert.deepEqual(withHint.result.level, { from: 2, to: 2 });
  assert.equal(withHint.result.cheer, 'right_hint:2');
  assert.equal(r.answers[1].hints_used, 2);
  const w1 = r.answer(r.current!.answer_type === 'single' ? 'B' : 99, 'sure', false, 5);
  assert.equal(w1.result.correct, false);
  assert.equal(w1.result.cheer, 'wrong_sure:2');
  assert.ok(w1.result.notebook && 'added' in w1.result.notebook);
  if (w1.result.options.length) assert.equal(w1.result.options.find((o) => o.chosen)?.why_not, 'because');
  r.tagLast('trap');
  assert.equal(r.answers[2].cause, 'trap');
  const w2 = r.answer(null, null, true, 5);
  assert.deepEqual(w2.result.level, { from: 2, to: 1 });
});

test('offline: revision starts a level lower and is shorter', () => {
  const r = new OfflineRun({ ...pack, level: 3 }, 'revise', words, () => 'x');
  assert.equal(r.level, 2);
  assert.equal(r.size, 4);
});

test('a pack on the phone takes fixes, drops hidden questions and gains new ones (Sprint 13D)', () => {
  const fixed = { ...q(2, 1, 2), stem: 'Q2 fixed', answer: ['B'] as string[] };
  const next = applyPackChanges(pack, { version: 'v2', replace: [fixed], remove: [3, 99], add: [q(10, 2, 1), q(1, 1, 1)] });
  assert.equal(next.version, 'v2');
  assert.deepEqual(
    next.questions.map((x) => x.id),
    [1, 2, 4, 5, 6, 7, 8, 9, 10],
  );
  assert.equal(next.questions[1].stem, 'Q2 fixed');
  assert.deepEqual(next.questions[1].answer, ['B']);
  assert.equal(pack.questions.length, 9); // the old pack object is untouched
});
