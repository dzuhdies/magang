const rawBaseUrl = (__ENV.BASE_URL || '').trim().replace(/\/+$/, '');

function parseHost(url) {
  const match = url.match(/^https?:\/\/([^/?#]+)/i);
  if (!match) {
    throw new Error(`BASE_URL must start with http:// or https:// (got "${url}").`);
  }

  const authority = match[1];
  if (authority.startsWith('[')) {
    const end = authority.indexOf(']');
    return end > 1 ? authority.slice(1, end).toLowerCase() : authority.toLowerCase();
  }

  return authority.split(':')[0].toLowerCase();
}

function resolveBaseUrl() {
  if (!rawBaseUrl) {
    throw new Error(
      'BASE_URL is required. Point it at localhost or the staging URL from .env.loadtest before running a load test.'
    );
  }

  const host = parseHost(rawBaseUrl);

  if (/(^|[.-])(prod|production)([.-]|$)/i.test(host)) {
    throw new Error(`Refusing to run load tests against production-looking host "${host}".`);
  }

  const isLocal =
    host === 'localhost' ||
    host === '127.0.0.1' ||
    host === '0.0.0.0' ||
    host === '::1';
  const looksStaging = /(^|[.-])(staging|stage|test|testing|sandbox|dev|qa|local)([.-]|$)/i.test(host);

  if (!isLocal && !looksStaging && String(__ENV.ALLOW_NON_STAGING_TARGET || '').toLowerCase() !== 'true') {
    throw new Error(
      `Refusing to run against "${host}": it is not local or obviously staging. ` +
      'Confirm the target is not production, then set ALLOW_NON_STAGING_TARGET=true explicitly.'
    );
  }

  return rawBaseUrl;
}

function envInt(name, fallback) {
  const parsed = parseInt(__ENV[name] || '', 10);
  return Number.isFinite(parsed) && parsed > 0 ? parsed : fallback;
}

function envFloat(name, fallback) {
  const parsed = parseFloat(__ENV[name] || '');
  return Number.isFinite(parsed) ? parsed : fallback;
}

export const BASE_URL = resolveBaseUrl();

// These counts must match the values used when running LoadTestSeeder.
export const STUDENT_COUNT = envInt('STUDENT_COUNT', 1500);
export const PEGAWAI_COUNT = envInt('PEGAWAI_COUNT', 5);
export const ADMIN_COUNT = envInt('ADMIN_COUNT', 3);
export const PASSWORD = __ENV.LOADTEST_PASSWORD || 'password';

// Coordinates of the Load Test Building created by LoadTestSeeder.
export const BUILDING_LAT = envFloat('BUILDING_LAT', -7.948259);
export const BUILDING_LNG = envFloat('BUILDING_LNG', 112.628847);

export const DEFAULT_THRESHOLDS = {
  http_req_duration: ['p(95)<1000'],
  http_req_failed: ['rate<0.01'],
  checks: ['rate>0.99'],
};

export function studentAccount(vu) {
  const n = ((vu - 1) % STUDENT_COUNT) + 1;
  return {
    username: `student${n}`,
    email: `student${n}@test.com`,
    password: PASSWORD,
  };
}

export function pegawaiAccount(index) {
  const n = ((index - 1) % PEGAWAI_COUNT) + 1;
  return {
    username: `pegawai${n}`,
    email: `pegawai${n}@test.com`,
    password: PASSWORD,
  };
}

export function adminAccount(index) {
  const n = ((index - 1) % ADMIN_COUNT) + 1;
  return {
    username: `admin${n}`,
    email: `admin${n}@test.com`,
    password: PASSWORD,
  };
}

export function buildStages(loadStages) {
  const profile = String(__ENV.LOADTEST_PROFILE || 'load').toLowerCase();
  const peak = loadStages.reduce((max, stage) => Math.max(max, stage.target || 0), 0) || 1;

  if (profile === 'smoke') {
    return [{ duration: '30s', target: 1 }];
  }

  if (profile === 'stress') {
    return [
      { duration: '1m', target: peak },
      { duration: '2m', target: Math.ceil(peak * 2) },
      { duration: '2m', target: Math.ceil(peak * 4) },
      { duration: '1m', target: 0 },
    ];
  }

  if (profile === 'spike') {
    return [
      { duration: '30s', target: Math.max(1, Math.round(peak / 4)) },
      { duration: '15s', target: Math.ceil(peak * 2) },
      { duration: '1m', target: Math.ceil(peak * 2) },
      { duration: '15s', target: Math.max(1, Math.round(peak / 4)) },
      { duration: '30s', target: 0 },
    ];
  }

  if (profile === 'soak') {
    return [
      { duration: '1m', target: peak },
      { duration: '2h', target: peak },
      { duration: '1m', target: 0 },
    ];
  }

  return loadStages;
}
