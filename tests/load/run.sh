#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"
ENV_FILE="${LOADTEST_ENV_FILE:-$REPO_ROOT/.env.loadtest}"

if [[ -f "$ENV_FILE" ]]; then
  set -a
  # shellcheck disable=SC1090
  source "$ENV_FILE"
  set +a
fi

if [[ $# -lt 1 ]]; then
  echo "Usage: $0 <login|attendance|daily-report|dashboard|registration> [k6 run options...]" >&2
  exit 1
fi

SCENARIO="$1"
shift
SCENARIO_FILE="$SCRIPT_DIR/scenarios/$SCENARIO.js"

if [[ ! -f "$SCENARIO_FILE" ]]; then
  echo "Unknown scenario: $SCENARIO" >&2
  exit 1
fi

if [[ -z "${BASE_URL:-}" ]]; then
  echo "BASE_URL is not set. Add it to .env.loadtest or export it first." >&2
  exit 1
fi

if ! command -v k6 >/dev/null 2>&1; then
  echo "k6 is not installed or not on PATH." >&2
  exit 1
fi

mkdir -p "$SCRIPT_DIR/results"
echo "Scenario: $SCENARIO"
echo "Target:   $BASE_URL"
exec k6 run "$SCENARIO_FILE" "$@"
