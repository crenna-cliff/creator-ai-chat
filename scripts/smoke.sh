#!/bin/sh
# Smoke test against any running instance: scripts/smoke.sh <base-url>
# Checks liveness, readiness and one core happy path; exits non-zero on the first failure.
set -eu

BASE_URL="${1:?usage: scripts/smoke.sh <base-url>}"
HEALTH_PATH="${HEALTH_PATH:-/up}"
READY_PATH="${READY_PATH-/ready}"      # empty to skip
SMOKE_PATH="${SMOKE_PATH-/}"            # the exported web shell must be served
WAIT_SECONDS="${WAIT_SECONDS:-30}"

fail() { echo "smoke: FAIL — $*" >&2; exit 1; }

i=0
until curl -fsS -o /dev/null "$BASE_URL$HEALTH_PATH" 2>/dev/null; do
  i=$((i + 2))
  [ "$i" -ge "$WAIT_SECONDS" ] && fail "$HEALTH_PATH not healthy after ${WAIT_SECONDS}s"
  sleep 2
done
echo "smoke: ok   $HEALTH_PATH"

if [ -n "$READY_PATH" ]; then
  curl -fsS -o /dev/null "$BASE_URL$READY_PATH" || fail "$READY_PATH not ready"
  echo "smoke: ok   $READY_PATH"
fi

happy_path() {
  [ -n "$SMOKE_PATH" ] || return 0
  curl -fsS -o /dev/null "$BASE_URL$SMOKE_PATH" || fail "$SMOKE_PATH"
  echo "smoke: ok   $SMOKE_PATH"
}
happy_path

echo "smoke: all checks passed against $BASE_URL"
