/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { greetingFor } from './greeting.ts';

test('greeting follows the time of day', () => {
  assert.equal(greetingFor(new Date(2027, 0, 1, 8), 'Priya'), 'Good morning, Priya');
  assert.equal(greetingFor(new Date(2027, 0, 1, 14)), 'Good afternoon');
  assert.equal(greetingFor(new Date(2027, 0, 1, 20), 'Priya'), 'Good evening, Priya');
});
