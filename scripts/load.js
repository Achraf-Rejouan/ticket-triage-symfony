import http from 'k6/http';
import { check } from 'k6';

// Constants can be overridden with -e NAME=value when running k6.
const BASE_URL = __ENV.BASE_URL || 'http://app:8080';
const API_KEY = __ENV.API_KEY || 'local-dev-key';
const RATE = Number(__ENV.RATE || 10);
const DURATION = __ENV.DURATION || '30s';
const PRE_ALLOCATED_VUS = Number(__ENV.PRE_ALLOCATED_VUS || 20);
const MAX_VUS = Number(__ENV.MAX_VUS || 100);
const RUN_ID = __ENV.RUN_ID || `${Date.now()}`;

export const options = {
  scenarios: {
    constant_posts: {
      executor: 'constant-arrival-rate',
      rate: RATE,
      timeUnit: '1s',
      duration: DURATION,
      preAllocatedVUs: PRE_ALLOCATED_VUS,
      maxVUs: MAX_VUS,
    },
  },
  summaryTrendStats: ['avg', 'min', 'med', 'p(50)', 'p(90)', 'p(95)', 'p(99)', 'max'],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
  },
};

const SUBJECTS = [
  'Duplicate charge on my card',
  'Invoice amount looks wrong',
  'The dashboard is very slow',
  'I cannot sign in',
  'Please add a dark mode',
  'Question about data retention',
];

export default function () {
  const sequence = __VU * 100000 + __ITER;
  const key = `load-${RUN_ID}-${__VU}-${__ITER}`;
  const subject = SUBJECTS[sequence % SUBJECTS.length];
  const payload = JSON.stringify({
    subject,
    body: `Load test ticket ${sequence}. The invoice shows a duplicate charge and I need a refund.`,
  });

  const response = http.post(`${BASE_URL}/api/tickets`, payload, {
    headers: {
      'Content-Type': 'application/json',
      'X-API-Key': API_KEY,
      'Idempotency-Key': key,
    },
    tags: { endpoint: 'POST /api/tickets' },
  });

  check(response, {
    'POST /api/tickets returns 202': (r) => r.status === 202,
    'response contains an id': (r) => {
      try {
        return typeof JSON.parse(r.body).id === 'string';
      } catch (error) {
        return false;
      }
    },
  });
}
