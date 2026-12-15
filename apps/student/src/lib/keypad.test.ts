import assert from 'node:assert/strict';
import { test } from 'node:test';

import { pressKey } from './keypad.ts';

test('the on-screen keypad builds numbers like the NTA keypad (Sprint 14A)', () => {
  let v = '';
  for (const k of ['1', '2', '.', '5']) v = pressKey(v, k);
  assert.equal(v, '12.5');
  assert.equal(pressKey(v, '.'), '12.5'); // one decimal point
  assert.equal(pressKey(v, '-'), '-12.5');
  assert.equal(pressKey('-12.5', '-'), '12.5');
  assert.equal(pressKey('', '.'), '0.');
  assert.equal(pressKey('12.5', 'back'), '12.');
  assert.equal(pressKey('12.5', 'clear'), '');
  assert.equal(pressKey('123456789012', '3'), '123456789012');
});
