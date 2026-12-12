import assert from 'node:assert/strict';
import { test } from 'node:test';
import { checkModelBudget, createApiClient, isMastered, tracksFor } from './index.ts';

test('both tracks cover NEET, JEE Main and JEE Advanced', () => {
  assert.deepEqual(tracksFor('both'), ['neet_ug', 'jee_main', 'jee_advanced']);
  assert.deepEqual(tracksFor('jee'), ['jee_main', 'jee_advanced']);
});

test('mastery needs every pattern and two passing sessions at least 3 days apart', () => {
  const base = { patternsTotal: 4, patternsAttempted: 4 };
  const pass = { overallAccuracy: 0.85, toughAccuracy: 0.65 };
  assert.equal(isMastered({ ...base, sessions: [{ date: '2027-01-01', ...pass }] }), false);
  assert.equal(
    isMastered({ ...base, sessions: [{ date: '2027-01-01', ...pass }, { date: '2027-01-02', ...pass }] }),
    false,
  );
  assert.equal(
    isMastered({ ...base, sessions: [{ date: '2027-01-01', ...pass }, { date: '2027-01-04', ...pass }] }),
    true,
  );
  assert.equal(
    isMastered({ ...base, patternsAttempted: 3, sessions: [{ date: '2027-01-01', ...pass }, { date: '2027-01-05', ...pass }] }),
    false,
  );
  assert.equal(
    isMastered({
      ...base,
      sessions: [
        { date: '2027-01-01', overallAccuracy: 0.9, toughAccuracy: 0.5 },
        { date: '2027-01-05', ...pass },
      ],
    }),
    false,
  );
});

test('3D model budget flags heavy models', () => {
  assert.deepEqual(checkModelBudget({ triangles: 40_000, largestTexture: 1024, glbBytes: 2_000_000 }), []);
  const v = checkModelBudget({ triangles: 90_000, largestTexture: 2048, glbBytes: 9_000_000 });
  assert.deepEqual(v.map((x) => x.rule), ['triangles', 'texture', 'size']);
});

test('api client calls the versioned health route', async () => {
  let called = '';
  const fakeFetch = (async (url: string) => {
    called = url;
    return new Response(JSON.stringify({ status: 'ok', app: 'MVA', api_version: 'v1', checks: {} }), { status: 200 });
  }) as unknown as typeof fetch;
  const client = createApiClient('https://api.example.test/', fakeFetch);
  const res = await client.health();
  assert.equal(called, 'https://api.example.test/api/v1/health');
  assert.equal(res.status, 'ok');
});
