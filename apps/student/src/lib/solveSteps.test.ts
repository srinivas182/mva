import assert from 'node:assert/strict';
import test from 'node:test';
import { fillTarget, stepChoices, valueIsRight } from './solveSteps.ts';

test('a step that ends in a value becomes fill-a-value', () => {
  assert.deepEqual(fillTarget('v = 30 cm'), { before: 'v = ', value: 30, after: ' cm' });
  assert.equal(fillTarget('α² + β² = 9 − 2 = 7')?.value, 7);
  assert.equal(fillTarget('n = 0.25 mol')?.value, 0.25);
  assert.equal(fillTarget('m = −0.5')?.value, -0.5);
  assert.equal(fillTarget('Use 1/v − 1/u = 1/f'), null);
  assert.equal(fillTarget('v is positive: real image'), null);
});

test('values are checked within the key tolerance', () => {
  assert.equal(valueIsRight('30', 30), true);
  assert.equal(valueIsRight('30.2', 30), true);
  assert.equal(valueIsRight('31', 30), false);
  assert.equal(valueIsRight('', 0), false);
  assert.equal(valueIsRight('−0.5', -0.5), true);
});

test('choose the step offers the right step and steps that come later', () => {
  const steps = ['a', 'b', 'c', 'd'];
  const c = stepChoices(steps, 1, 'jump')!;
  assert.equal(c.length, 3);
  assert.equal(c.filter((x) => x.right).length, 1);
  assert.equal(c.find((x) => x.right)?.text, 'b');
  assert.deepEqual(
    c.filter((x) => !x.right).map((x) => x.why),
    ['later', 'later'],
  );
  const last = stepChoices(steps, 3, 'jump');
  assert.equal(last, null); // nothing comes after the last step: it just opens
  const nearEnd = stepChoices(steps, 2, 'jump')!;
  assert.deepEqual(
    nearEnd
      .filter((x) => !x.right)
      .map((x) => x.why)
      .sort(),
    ['jump', 'later'],
  );
});
