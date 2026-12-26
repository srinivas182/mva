// Sprint 25A: the morning peak. Students open the app after the 06:30 tip: who am I, today's plan,
// the tip, the skill score, the question of the day. Run with:
//   k6 run -e BASE=https://api.example -e TOKEN=<a test student's token> tests/load/student-peak.js
// Never run against production with real students' tokens; use the load-test accounts.
import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  scenarios: {
    morning: { executor: 'ramping-vus', startVUs: 0, stages: [{ duration: '20s', target: Number(__ENV.VUS || 50) }, { duration: __ENV.HOLD || '60s', target: Number(__ENV.VUS || 50) }, { duration: '10s', target: 0 }] },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{kind:read}': ['p(95)<800'],
  },
};

const BASE = `${__ENV.BASE || 'http://127.0.0.1:8010'}/api/v1`;
const headers = { Authorization: `Bearer ${__ENV.TOKEN}`, Accept: 'application/json', 'Accept-Language': 'kn' };
const PATHS = ['/me', '/plan/today', '/tips/latest', '/skills', '/community/qotd'];

export default function () {
  for (const p of PATHS) {
    const r = http.get(`${BASE}${p}`, { headers, tags: { kind: 'read', path: p } });
    check(r, { ok: (x) => x.status === 200 });
    sleep(0.5 + Math.random());
  }
}
