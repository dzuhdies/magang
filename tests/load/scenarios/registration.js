import http from 'k6/http';
import { check, sleep } from 'k6';
import {
  BASE_URL,
  DEFAULT_THRESHOLDS,
  PASSWORD,
  buildStages,
} from '../config.js';
import { extractCsrf, logout } from '../helpers.js';

// Registration writes a new calon_peserta account and logs it out after each flow.
export const options = {
  stages: buildStages([
    { duration: '20s', target: 20 },
    { duration: '2m', target: 20 },
    { duration: '20s', target: 0 },
  ]),
  thresholds: DEFAULT_THRESHOLDS,
  tags: { scenario: 'registration' },
};

function uniqueUsername() {
  const raw = `lt${Date.now().toString(36)}${__VU}i${__ITER}`;
  return raw.replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 50);
}

export default function () {
  const username = uniqueUsername();
  const email = `${username}@test.com`;

  const checkUsername = http.get(
    `${BASE_URL}/register/check-username?username=${username}`,
    { tags: { name: 'register_check_username' } }
  );

  let available = false;
  try {
    const payload = checkUsername.json();
    available = checkUsername.status === 200 && payload && payload.available === true;
  } catch (error) {
    available = false;
  }

  check(checkUsername, {
    'username is available': () => available,
  });

  const page = http.get(`${BASE_URL}/register`, {
    tags: { name: 'register_page' },
  });

  check(page, {
    'GET /register returns 200': (r) =>
      r.status === 200 && String(r.url || '').indexOf('/register') !== -1,
  });

  const token = extractCsrf(page.body);
  if (!token) {
    return;
  }

  const res = http.post(
    `${BASE_URL}/register`,
    {
      _token: token,
      username,
      email,
      password: PASSWORD,
      password_confirmation: PASSWORD,
    },
    {
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      tags: { name: 'register_submit' },
    }
  );

  check(res, {
    'registration succeeds': (r) =>
      r.status === 200 &&
      String(r.url || '').indexOf('/pendaftaran') !== -1 &&
      String(r.body || '').indexOf('Akun berhasil dibuat') !== -1,
  });

  const landingToken = extractCsrf(res.body);
  if (landingToken) {
    logout(landingToken);
  }

  sleep(1 + Math.random() * 2);
}
