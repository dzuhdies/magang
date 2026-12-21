import http from 'k6/http';
import { check } from 'k6';
import { BASE_URL, PASSWORD } from './config.js';

// 32x32 JPEG used as a fake attendance selfie. The app compresses uploads with GD.
export const TEST_PHOTO_DATA_URI =
  'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAgACADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDoKKKKACiiigAooooAKKKKAP/Z';

const FORM_HEADERS = {
  'Content-Type': 'application/x-www-form-urlencoded',
};

export function extractCsrf(body) {
  if (!body) {
    return '';
  }

  const patterns = [
    /name="_token"\s+value="([^"]+)"/i,
    /value="([^"]+)"\s+name="_token"/i,
    /<meta\s+name="csrf-token"\s+content="([^"]+)"/i,
    /<meta\s+content="([^"]+)"\s+name="csrf-token"/i,
  ];

  for (const pattern of patterns) {
    const match = String(body).match(pattern);
    if (match) {
      return match[1];
    }
  }

  return '';
}

export function login(username, password = PASSWORD) {
  const page = http.get(`${BASE_URL}/login`, {
    tags: { name: 'login_page' },
  });

  check(page, {
    'GET /login returns 200': (r) => r.status === 200,
  });

  const token = extractCsrf(page.body);
  if (!token) {
    throw new Error(`Could not extract CSRF token from /login for ${username}`);
  }

  return http.post(
    `${BASE_URL}/login`,
    {
      _token: token,
      username,
      password,
    },
    {
      headers: FORM_HEADERS,
      tags: { name: 'login_submit' },
    }
  );
}

export function loginAndGetToken(username, password, expectedPath, label = 'session') {
  const res = login(username, password);
  const token = extractCsrf(res.body);
  const landedOnExpectedPage =
    res.status === 200 &&
    Boolean(token) &&
    String(res.url || '').indexOf(expectedPath) !== -1;

  check(res, {
    [`${label}: login lands on ${expectedPath}`]: () => landedOnExpectedPage,
  });

  return landedOnExpectedPage ? token : '';
}

export function logout(token) {
  if (!token) {
    return null;
  }

  const res = http.post(
    `${BASE_URL}/logout`,
    { _token: token },
    {
      headers: FORM_HEADERS,
      tags: { name: 'logout' },
    }
  );

  check(res, {
    'POST /logout returns 200': (r) => r.status === 200,
  });

  return res;
}

export function postAttendance(token, action, latitude, longitude) {
  const tagName = action === '/siswa/absen-masuk' ? 'attendance_check_in' : 'attendance_check_out';

  return http.post(
    `${BASE_URL}${action}`,
    {
      _token: token,
      latitude: String(latitude),
      longitude: String(longitude),
      foto: TEST_PHOTO_DATA_URI,
    },
    {
      headers: FORM_HEADERS,
      tags: { name: tagName },
    }
  );
}

export function submitLogbook(token, date, activity, result) {
  return http.post(
    `${BASE_URL}/siswa/logbook`,
    {
      _token: token,
      date,
      activity,
      result,
    },
    {
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
      tags: { name: 'logbook_submit' },
    }
  );
}

function padTwo(value) {
  return value < 10 ? `0${value}` : String(value);
}

export function isoDate(offsetDays = 0) {
  const date = new Date(Date.now() + offsetDays * 86400000);
  return `${date.getFullYear()}-${padTwo(date.getMonth() + 1)}-${padTwo(date.getDate())}`;
}

export function isoMonth(offsetMonths = 0) {
  const date = new Date();
  date.setMonth(date.getMonth() + offsetMonths);
  return `${date.getFullYear()}-${padTwo(date.getMonth() + 1)}`;
}
