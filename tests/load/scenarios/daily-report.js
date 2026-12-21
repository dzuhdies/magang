import { check, sleep } from 'k6';
import {
  DEFAULT_THRESHOLDS,
  buildStages,
  studentAccount,
} from '../config.js';
import {
  isoDate,
  loginAndGetToken,
  submitLogbook,
} from '../helpers.js';

// Daily reports are saved as logbooks for today. Update the same row across iterations.
export const options = {
  stages: buildStages([
    { duration: '20s', target: 60 },
    { duration: '2m', target: 60 },
    { duration: '20s', target: 0 },
  ]),
  thresholds: DEFAULT_THRESHOLDS,
  tags: { scenario: 'daily-report' },
};

let sessionToken = '';

export default function () {
  const account = studentAccount(__VU);

  if (!sessionToken) {
    sessionToken = loginAndGetToken(
      account.username,
      account.password,
      '/siswa/absen',
      'daily-report'
    );
    if (!sessionToken) {
      sleep(1);
      return;
    }
  }

  const date = __ENV.LOGBOOK_DATE || isoDate(0);
  const activity =
    `Load test logbook for VU ${__VU} iteration ${__ITER} at ${new Date().toISOString()}: ` +
    'verified survey data and updated the daily recap.';
  const result = `Completed load test task ${__ITER}.`;

  const res = submitLogbook(sessionToken, date, activity, result);

  if (res.status === 419) {
    sessionToken = '';
  }

  let saved = false;
  try {
    const payload = res.json();
    saved = res.status === 200 && payload && payload.success === true;
  } catch (error) {
    saved = false;
  }

  check(res, {
    'logbook saved': () => saved,
  });

  sleep(2 + Math.random() * 2);
}
