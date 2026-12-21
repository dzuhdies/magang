import { sleep } from 'k6';
import {
  DEFAULT_THRESHOLDS,
  buildStages,
  studentAccount,
} from '../config.js';
import { loginAndGetToken, logout } from '../helpers.js';

export const options = {
  stages: buildStages([
    { duration: '15s', target: 50 },
    { duration: '1m', target: 50 },
    { duration: '15s', target: 0 },
  ]),
  thresholds: DEFAULT_THRESHOLDS,
  tags: { scenario: 'login' },
};

export default function () {
  const account = studentAccount(__VU);
  const token = loginAndGetToken(account.username, account.password, '/siswa/absen', 'login');

  if (token) {
    logout(token);
  }

  sleep(1 + Math.random() * 2);
}
