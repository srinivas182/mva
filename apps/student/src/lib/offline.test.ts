/// <reference types="node" />
import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  expiresAt,
  friendlySize,
  isExpired,
  isNight,
  lessonsAhead,
  MAX_TRIES,
  mayDownload,
  outboxDecision,
  practiceAhead,
} from './offlineRules.ts';
import { fromBase64, fromUtf8, open, seal, toBase64, utf8 } from './vault.ts';

test('downloads use Wi-Fi by default, mobile data only when switched on, never with no connection', () => {
  assert.equal(mayDownload('WIFI', true, false), true);
  assert.equal(mayDownload('CELLULAR', true, false), false);
  assert.equal(mayDownload('CELLULAR', true, true), true);
  assert.equal(mayDownload('WIFI', false, true), false);
  assert.equal(mayDownload('UNKNOWN', true, true), false);
});

test('background downloads run at night only', () => {
  assert.deepEqual([20, 21, 23, 0, 6, 7, 12].map(isNight), [false, true, true, true, true, false, false]);
});

test('keeps the next three days of unfinished lessons, in order, once each', () => {
  const day = (date: string, tasks: { kind: string; status: string; lesson_id?: number | null }[]) => ({ date, tasks });
  const days = [
    day('d1', [
      { kind: 'lesson', status: 'done', lesson_id: 1 },
      { kind: 'lesson', status: 'planned', lesson_id: 2 },
      { kind: 'practice', status: 'planned' },
    ]),
    day('d2', [
      { kind: 'lesson', status: 'planned', lesson_id: null },
      { kind: 'lesson', status: 'planned', lesson_id: 2 },
    ]),
    day('d3', [{ kind: 'lesson', status: 'planned', lesson_id: 3 }]),
    day('d4', [{ kind: 'lesson', status: 'planned', lesson_id: 4 }]),
  ];
  assert.deepEqual(lessonsAhead(days), [2, 3]);
});

test('copies expire after 7 days; sizes read like a person would say them', () => {
  const saved = new Date('2026-12-14T00:00:00Z');
  const exp = expiresAt(saved);
  assert.equal(isExpired(exp, new Date('2026-12-20T23:00:00Z')), false);
  assert.equal(isExpired(exp, new Date('2026-12-21T00:00:00Z')), true);
  assert.equal(friendlySize(3_500_000), '3.3 MB');
  assert.equal(friendlySize(2048), '2 KB');
});

test('sealed lessons open only with the same key, and any change is detected', () => {
  const key = new Uint8Array(32).fill(7);
  const nonce = new Uint8Array(12).fill(1);
  const text = 'Lens: 1/v − 1/u = 1/f ✓';
  const sealed = seal(key, utf8(text), nonce);
  assert.equal(fromUtf8(open(key, sealed)), text);
  assert.throws(() => open(new Uint8Array(32).fill(8), sealed));
  const tampered = sealed.slice();
  tampered[20] ^= 1;
  assert.throws(() => open(key, tampered));
});

test('base64 round trip matches Node for every length', () => {
  for (const n of [0, 1, 2, 3, 4, 5, 100, 1001]) {
    const bytes = Uint8Array.from({ length: n }, (_, i) => (i * 37) % 256);
    const b64 = toBase64(bytes);
    assert.equal(b64, Buffer.from(bytes).toString('base64'));
    assert.deepEqual(Array.from(fromBase64(b64)), Array.from(bytes));
  }
});

test('practice packs: practice and revision in the next three days, once per chapter', () => {
  const days = [
    {
      date: 'd1',
      tasks: [
        { kind: 'practice', status: 'planned', unit_id: 4 },
        { kind: 'lesson', status: 'planned', unit_id: 5 },
      ],
    },
    {
      date: 'd2',
      tasks: [
        { kind: 'revise', status: 'planned', unit_id: 4 },
        { kind: 'practice', status: 'done', unit_id: 6 },
      ],
    },
    { date: 'd3', tasks: [{ kind: 'revise', status: 'planned', unit_id: 8 }] },
    { date: 'd4', tasks: [{ kind: 'practice', status: 'planned', unit_id: 9 }] },
  ];
  assert.deepEqual(practiceAhead(days), [4, 8]);
});

test('offline items: kept when there is no signal or the server is struggling, dropped when the server says no', () => {
  assert.equal(outboxDecision(undefined, 50), 'keep'); // no connection: keep however long it takes
  assert.equal(outboxDecision(503, 1), 'keep');
  assert.equal(outboxDecision(429, 3), 'keep');
  assert.equal(outboxDecision(500, MAX_TRIES), 'drop'); // tried enough
  assert.equal(outboxDecision(422, 1), 'drop'); // will never succeed; reported instead of blocking the outbox
  assert.equal(outboxDecision(404, 1), 'drop');
});
