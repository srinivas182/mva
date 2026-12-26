/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { birthYears, friendlyTime, goodPin, idleLimitMs, newInstallId, nextTrack, normalisePhone, routeFor, secondsLeft } from './rules.ts';

test('phone numbers follow the server rule', () => {
  assert.equal(normalisePhone('+91 98765-43210'), '9876543210');
  assert.equal(normalisePhone('09876543210'), '9876543210');
  assert.equal(normalisePhone('5876543210'), null);
  assert.equal(normalisePhone('98765'), null);
});

test('each next step has a screen', () => {
  assert.equal(routeFor('consent'), '/consent');
  assert.equal(routeFor('parent_consent'), '/parent');
  assert.equal(routeFor('onboarding'), '/onboarding');
  assert.equal(routeFor('diagnostic'), '/check');
  assert.equal(routeFor('home'), '/home');
});

test('install ids are 32 url-safe characters', () => {
  const id = newInstallId();
  assert.match(id, /^[A-Za-z0-9_-]{32}$/);
  assert.notEqual(id, newInstallId());
});

test('helpers for forms and timers', () => {
  assert.deepEqual(birthYears(new Date('2026-12-13')).slice(0, 2), [2013, 2012]);
  assert.equal(birthYears(new Date('2026-12-13')).length, 13);
  assert.equal(secondsLeft(10_500, 1_000), 10);
  assert.equal(secondsLeft(0, 5_000), 0);
  assert.equal(friendlyTime('06:30'), '6:30 am');
  assert.equal(friendlyTime('21:00'), '9:00 pm');
  assert.equal(friendlyTime('00:05'), '12:05 am');
  assert.equal(nextTrack('both', ['neet']), 'jee');
  assert.equal(nextTrack('jee', ['jee']), null);
});

test('shared tablets lock sooner than labs, never during a scored test, and easy PINs are refused', () => {
  assert.equal(idleLimitMs('own', '/home'), Number.POSITIVE_INFINITY);
  assert.equal(idleLimitMs('family', '/home'), 5 * 60_000);
  assert.equal(idleLimitMs('lab', '/practice'), 10 * 60_000);
  assert.equal(idleLimitMs('lab', '/exam'), 30 * 60_000);
  assert.ok(goodPin('4826'));
  assert.ok(!goodPin('1234'));
  assert.ok(!goodPin('482'));
  assert.ok(!goodPin('48a6'));
});
