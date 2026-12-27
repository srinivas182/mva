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

test('api client sends the token and turns errors into ApiError with field messages', async () => {
  const { createApiClient, ApiError } = await import('./api.ts');
  const calls: { url: string; init: RequestInit }[] = [];
  const fake = (async (url: string, init: RequestInit) => {
    calls.push({ url, init });
    if (url.endsWith('/auth/verify')) {
      return new Response(JSON.stringify({ message: 'Your account is active on another phone.', code: 'device_switch_needed', switches_left: 2 }), { status: 409 });
    }
    if (url.endsWith('/auth/otp')) {
      return new Response(JSON.stringify({ message: 'Invalid', errors: { phone: ['Enter a 10-digit Indian mobile number.'] } }), { status: 422 });
    }
    return new Response(JSON.stringify({ student: { id: 1 } }), { status: 200 });
  }) as unknown as typeof fetch;
  const api = createApiClient('https://mva.test/', fake, () => 'tok-1');
  await api.me();
  assert.equal(calls[0].url, 'https://mva.test/api/v1/me');
  assert.equal((calls[0].init.headers as Record<string, string>).Authorization, 'Bearer tok-1');

  const device = { uid: 'install-1234', platform: 'android' as const };
  await assert.rejects(api.verifyOtp(5, '123456', device), (e: unknown) => e instanceof ApiError && e.status === 409 && e.code === 'device_switch_needed');
  await assert.rejects(api.requestOtp('123', device), (e: unknown) => e instanceof ApiError && e.field('phone') === 'Enter a 10-digit Indian mobile number.');
});

test('sign-in proof: Turnstile token in the body, Play Integrity token in a header (Sprint 26A)', async () => {
  const { createApiClient } = await import('./api.ts');
  const calls: { url: string; init: RequestInit }[] = [];
  const fake = (async (url: string, init: RequestInit) => {
    calls.push({ url, init });
    return new Response(JSON.stringify({ challenge_id: 1 }), { status: 200 });
  }) as unknown as typeof fetch;
  const api = createApiClient('https://mva.test', fake);
  await api.requestOtp('9876543210', { uid: 'install-1234', platform: 'web' }, undefined, { botToken: 'ts-1' });
  assert.equal(JSON.parse(String(calls[0].init.body)).bot_token, 'ts-1');
  await api.requestOtp('9876543210', { uid: 'install-1234', platform: 'android' }, undefined, { integrityToken: 'pi-1' });
  assert.equal((calls[1].init.headers as Record<string, string>)['X-Integrity-Token'], 'pi-1');
  assert.equal(JSON.parse(String(calls[1].init.body)).bot_token, undefined);
});
