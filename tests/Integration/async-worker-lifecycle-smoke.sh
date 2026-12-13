#!/usr/bin/env bash
# Assert an inert background process outlives the PHP process that launched it.
set -Eeuo pipefail
tmp="$(mktemp -d)"
chmod 700 "$tmp"
trap 'rm -rf "$tmp"' EXIT
export MCP_ASYNC_TEST_STATE="$tmp"
start_ns="$(date +%s%N)"
job="$(php tests/Integration/async-worker-lifecycle-smoke.php start)"
elapsed_ms="$(( ( $(date +%s%N) - start_ns ) / 1000000 ))"
[[ "$job" =~ ^[a-f0-9]{32}$ ]] || { echo 'INVALID_ASYNC_JOB_ID'; exit 1; }
# The child sleeps three seconds; the MCP-equivalent start MUST return sooner.
(( elapsed_ms < 2500 )) || { echo "DETACHED_START_BLOCKED"; exit 1; }
state=""
for attempt in $(seq 1 12); do
  state="$(php tests/Integration/async-worker-lifecycle-smoke.php status "$job")"
  [[ "$state" == completed ]] && break
  [[ "$state" == pending ]] || { echo "INVALID_ASYNC_STATE"; exit 1; }
  sleep 0.5
done
[[ "$state" == completed ]] || { echo "DETACHED_WORKER_DID_NOT_SURVIVE"; exit 1; }
# Consumed results must never be readable again, and no content was produced.
if php tests/Integration/async-worker-lifecycle-smoke.php status "$job" >/dev/null 2>&1; then
  echo 'ONE_SHOT_STATUS_REUSED'; exit 1
fi
echo 'ASYNC_WORKER_DETACHED_PERSISTENCE_PASS'
