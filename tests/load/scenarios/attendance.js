import { check, sleep } from 'k6';
import {
  BUILDING_LAT,
  BUILDING_LNG,
  DEFAULT_THRESHOLDS,
  buildStages,
  studentAccount,
} from '../config.js';
import { loginAndGetToken, postAttendance } from '../helpers.js';

// Check-in burst mirrors the morning attendance window. The photo fixture keeps uploads tiny.
export const options = {
  stages: buildStages([
    { duration: '30s', target: 100 },
    { duration: '2m', target: 100 },
    { duration: '20s', target: 0 },
  ]),
  thresholds: DEFAULT_THRESHOLDS,
  tags: { scenario: 'attendance' },
};

let sessionToken = '';

export default function () {
  const account = studentAccount(__VU);

  if (!sessionToken) {
    sessionToken = loginAndGetToken(
      account.username,
      account.password,
      '/siswa/absen',
      'attendance'
    );
    if (!sessionToken) {
      sleep(1);
      return;
    }
  }

  const res = postAttendance(
    sessionToken,
    '/siswa/absen-masuk',
    BUILDING_LAT,
    BUILDING_LNG
  );

  if (res.status === 419) {
    sessionToken = '';
  }

  check(res, {
    'check-in accepted': (r) =>
      r.status === 200 && String(r.body || '').indexOf('Absen masuk berhasil') !== -1,
  });

  sleep(1 + Math.random() * 2);
}
