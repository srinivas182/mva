import assert from 'node:assert/strict';
import { test } from 'node:test';
import { tierFor } from './deviceTier.ts';

const GB = 1024 ** 3;

test('4 GB and older Android phones start in light mode', () => {
  assert.equal(tierFor({ os: 'android', memoryBytes: 3.7 * GB, androidApi: 34, setting: 'auto' }), 'low');
  assert.equal(tierFor({ os: 'android', memoryBytes: 8 * GB, androidApi: 28, setting: 'auto' }), 'low');
  assert.equal(tierFor({ os: 'android', memoryBytes: 6 * GB, androidApi: 34, setting: 'auto' }), 'normal');
});

test('the student chooses, and a slow lesson is remembered', () => {
  assert.equal(tierFor({ os: 'android', memoryBytes: 3 * GB, androidApi: 34, setting: 'off' }), 'normal');
  assert.equal(tierFor({ os: 'ios', memoryBytes: 8 * GB, androidApi: null, setting: 'on' }), 'low');
  assert.equal(tierFor({ os: 'android', memoryBytes: 8 * GB, androidApi: 34, setting: 'auto', steppedDown: true }), 'low');
});

test('iPhones, the web and unknown memory keep full quality', () => {
  assert.equal(tierFor({ os: 'ios', memoryBytes: 3 * GB, androidApi: null, setting: 'auto' }), 'normal');
  assert.equal(tierFor({ os: 'web', memoryBytes: null, androidApi: null, setting: 'auto' }), 'normal');
  assert.equal(tierFor({ os: 'android', memoryBytes: null, androidApi: null, setting: 'auto' }), 'normal');
});
