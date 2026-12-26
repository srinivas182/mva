// Sprint 25A: a state-wide mock at 10:00. Every student lists tests, opens the paper and saves
// answers every 30 seconds (the app saves in the background).
import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  scenarios: { mock: { executor: 'ramping-vus', stages: [{ duration: '15s', target: Number(__ENV.VUS || 40) }, { duration: __ENV.HOLD || '45s', target: Number(__ENV.VUS || 40) }] } },
  thresholds: { http_req_failed: ['rate<0.01'], 'http_req_duration{kind:save}': ['p(95)<800'] },
};

const BASE = `${__ENV.BASE || 'http://127.0.0.1:8010'}/api/v1`;
const headers = { Authorization: `Bearer ${__ENV.TOKEN}`, Accept: 'application/json', 'Content-Type': 'application/json' };
const TEST = __ENV.TEST_ID;

export default function () {
  const list = http.get(`${BASE}/tests`, { headers, tags: { kind: 'read' } });
  check(list, { listed: (x) => x.status === 200 });
  if (TEST) {
    const paper = http.get(`${BASE}/tests/${TEST}`, { headers, tags: { kind: 'read' } });
    check(paper, { paper: (x) => x.status === 200 });
    const save = http.put(`${BASE}/tests/${TEST}/responses`, JSON.stringify({ responses: [] }), { headers, tags: { kind: 'save' } });
    check(save, { saved: (x) => x.status === 200 || x.status === 422 });
  }
  sleep(2 + Math.random() * 2);
}
