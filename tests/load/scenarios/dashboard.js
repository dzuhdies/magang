import http from 'k6/http';
import { check, sleep } from 'k6';
import {
  ADMIN_COUNT,
  BASE_URL,
  PEGAWAI_COUNT,
  buildStages,
  adminAccount,
  pegawaiAccount,
} from '../config.js';
import {
  DEFAULT_THRESHOLDS,
  isoDate,
  isoMonth,
  loginAndGetToken,
} from '../helpers.js';

// Dashboard traffic mixes heavy recap reads with occasional Excel exports.
// p(95) is relaxed to 1500ms because exports are inherently slower than regular pages.
export const options = {
  stages: buildStages([
    { duration: '20s', target: 8 },
    { duration: '2m', target: 8 },
    { duration: '20s', target: 0 },
  ]),
  thresholds: {
    http_req_duration: ['p(95)<1500'],
    http_req_failed: DEFAULT_THRESHOLDS.http_req_failed,
    checks: DEFAULT_THRESHOLDS.checks,
  },
  tags: { scenario: 'dashboard' },
};

let session = null;

function pickAccount(vu) {
  const total = PEGAWAI_COUNT + ADMIN_COUNT;
  const index = ((vu - 1) % total) + 1;

  if (index <= PEGAWAI_COUNT) {
    return {
      role: 'pegawai',
      account: pegawaiAccount(index),
      landing: '/pegawai/rekap-absensi',
    };
  }

  return {
    role: 'admin',
    account: adminAccount(index - PEGAWAI_COUNT),
    landing: '/admin/dashboard',
  };
}

export default function () {
  const pick = pickAccount(__VU);

  if (!session) {
    const token = loginAndGetToken(
      pick.account.username,
      pick.account.password,
      pick.landing,
      'dashboard'
    );
    if (!token) {
      sleep(1);
      return;
    }
    session = { role: pick.role, token };
  }

  const month = __ENV.DASHBOARD_MONTH || isoMonth(0);
  const today = __ENV.DASHBOARD_DATE || isoDate(0);
  const slot = __ITER % 20;

  if (session.role === 'pegawai') {
    let res;

    if (slot <= 7) {
      res = http.get(`${BASE_URL}/pegawai/rekap-absensi?tab=absensi&tanggal=${today}`, {
        tags: { name: 'dashboard_pegawai_daily' },
      });
    } else if (slot <= 13) {
      res = http.get(`${BASE_URL}/pegawai/rekap-absensi?tab=absensi&bulan=${month}`, {
        tags: { name: 'dashboard_pegawai_monthly' },
      });
    } else if (slot <= 17) {
      res = http.get(`${BASE_URL}/pegawai/logbook?status=pending&page=1`, {
        tags: { name: 'dashboard_logbook' },
      });
    } else if (slot === 18) {
      res = http.get(`${BASE_URL}/pegawai/kalender-kuota`, {
        tags: { name: 'dashboard_quota_calendar' },
      });
    } else {
      res = http.get(`${BASE_URL}/pegawai/export-rekap?bulan=${month}`, {
        tags: { name: 'dashboard_export' },
      });
    }

    check(res, {
      'pegawai dashboard request ok': (r) => r.status === 200,
    });
  } else {
    const isDashboard = slot % 2 === 0;
    const url = isDashboard
      ? `${BASE_URL}/admin/dashboard`
      : `${BASE_URL}/admin/log-aktivitas`;
    const res = http.get(url, {
      tags: { name: isDashboard ? 'dashboard_admin' : 'dashboard_admin_logs' },
    });

    check(res, {
      'admin dashboard request ok': (r) => r.status === 200,
    });
  }

  sleep(1 + Math.random() * 2);
}
