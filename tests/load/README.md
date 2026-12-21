# Load tests (k6)

## Safety

- Never point `BASE_URL` at production. `config.js` rejects missing URLs, production-looking hosts, and non-local/non-staging hosts unless `ALLOW_NON_STAGING_TARGET=true` is set explicitly.
- Confirm the target URL and database before seeding or running anything.
- Seeder accounts use fake data only (`studentN@test.com`, `pegawaiN@test.com`, `adminN@test.com`, password `password`).

## Seed test data

Check the database first, then run the seeder on a staging or test database only.

If the app runs with Docker Compose, run the commands inside the `app` container (host `.env` DB settings are intentionally blank in this repo):

```bash
docker compose exec app php artisan tinker --execute="dump(config('database.default'), config('database.connections.'.config('database.default').'.host'), config('database.connections.'.config('database.default').'.database'));"

docker compose exec \
  -e LOAD_TEST_STUDENTS=1500 \
  -e LOAD_TEST_HISTORY_DAYS=20 \
  -e LOAD_TEST_PEGAWAI=5 \
  -e LOAD_TEST_ADMINS=3 \
  -e LOAD_TEST_SEED_CONFIRM=true \
  app php artisan db:seed --class=LoadTestSeeder --force
```

For a direct host/staging install whose `.env` points at the test database, run:

```bash
LOAD_TEST_STUDENTS=1500 \
LOAD_TEST_HISTORY_DAYS=20 \
LOAD_TEST_PEGAWAI=5 \
LOAD_TEST_ADMINS=3 \
LOAD_TEST_SEED_CONFIRM=true \
php artisan db:seed --class=LoadTestSeeder --force
```

`--force` is required when Laravel is running with `APP_ENV=production` (as on staging and in the Docker container), otherwise Artisan cancels non-interactively. `LoadTestSeeder` still requires `LOAD_TEST_SEED_CONFIRM=true` in production.

`LoadTestSeeder` refuses to run when `APP_ENV=production` or the database name contains `prod` unless `LOAD_TEST_SEED_CONFIRM=true` is set. The seeded set includes:

- `student1..student1500` (`siswa`), each with an active 90-day internship profile
- `pegawai1..pegawai5` (`pegawai`), each assigned to a division
- `admin1..admin3` (`admin`)
- about 20 recent workdays of attendance and logbook rows per student (tens of thousands of rows)
- default divisions, leave types, and settings (`logbook_review_enabled=1`)

Re-running the seeder is idempotent for accounts, profiles, attendances, and logbooks.

## Configure

```bash
cp .env.loadtest.example .env.loadtest
# edit BASE_URL and counts, then run:
./tests/load/run.sh login
```

### Using Nix

The repository `flake.nix` provides PHP 8.3 with the project extensions (including GD, PDO MySQL/PostgreSQL, zip, and Redis), Composer, k6, Node.js, PostgreSQL 16, MariaDB, and Redis:

```bash
nix develop
# inside the shell:
php -m | grep -E 'gd|pdo_pgsql|pdo_mysql|zip'
k6 version
./tests/load/run.sh login
```

Or run a command without entering the shell:

```bash
nix develop -c ./tests/load/run.sh login
nix develop -c php artisan test
```

The runner sources `.env.loadtest` (gitignored) and calls `k6 run` with `tests/load/scenarios/<name>.js`. You can also pass a custom env file with `LOADTEST_ENV_FILE=/path/to/file ./tests/load/run.sh <scenario>`.

Required environment variables:

| Variable | Default | Notes |
| --- | --- | --- |
| `BASE_URL` | none | Required. Local or staging URL only. |
| `STUDENT_COUNT` | `1500` | Must match seeder value. |
| `PEGAWAI_COUNT` | `5` | Must match seeder value. |
| `ADMIN_COUNT` | `3` | Must match seeder value. |
| `BUILDING_LAT` / `BUILDING_LNG` | BPS Malang test coordinates | Must be within the seeded building radius. |
| `LOADTEST_PROFILE` | `load` | `smoke`, `load`, `stress`, `spike`, or `soak`. |
| `LOGBOOK_DATE` | today | Daily report date (`YYYY-MM-DD`). |
| `DASHBOARD_MONTH` / `DASHBOARD_DATE` | current month/day | Dashboard filter values. |

## Scenarios

| Scenario | Flow |
| --- | --- |
| `login` | GET `/login`, POST credentials, land on `/siswa/absen`, logout. |
| `attendance` | Login once per VU, POST `/siswa/absen-masuk` with GPS and a tiny JPEG data URI. |
| `daily-report` | Login once per VU, POST `/siswa/logbook` as an AJAX request for today's logbook. |
| `dashboard` | Login once per VU as pegawai/admin, then heavy reads: recap daily/monthly, logbook queue, quota calendar, activity log, occasional Excel export. |
| `registration` | Check username availability, GET `/register`, POST a unique fake account, then logout. |

Profiles:

```bash
# smoke: 1 VU for 30s
LOADTEST_PROFILE=smoke ./tests/load/run.sh login

# load: scenario default stages
./tests/load/run.sh attendance

# stress: ramp to 4x the load peak
LOADTEST_PROFILE=stress ./tests/load/run.sh login

# spike: sudden 2x peak jump
LOADTEST_PROFILE=spike ./tests/load/run.sh dashboard

# soak: 2 hours at load peak
LOADTEST_PROFILE=soak ./tests/load/run.sh daily-report
```

Save results to `tests/load/results/` (gitignored):

```bash
./tests/load/run.sh attendance --out json=tests/load/results/attendance-$(date +%F).json
```

## Notes

- The attendance endpoint uses PHP GD (`imagecreatefromstring`/`imagejpeg`) to compress the photo. If GD is missing, attendance posts fail validation on the server; enable GD or skip that scenario locally.
- Thresholds are `p(95)<1000ms`, error rate `<1%`, check rate `>99%`. The dashboard scenario relaxes `p(95)` to `1500ms` because it mixes heavy reads with Excel exports.
- Do not edit application middleware or disable CSRF/auth for tests. The scripts fetch and submit CSRF tokens like a browser.
- When reporting results, include scenario, target, date, load profile, p95/p99, error rate, throughput, observed bottlenecks, and recommended fixes.
