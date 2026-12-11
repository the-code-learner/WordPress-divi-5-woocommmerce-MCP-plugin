#!/usr/bin/env bash
# No network, Chromium source checkout or RAM-heavy workload required.
set -Eeuo pipefail
bash -n scripts/chromium-low-va-build.sh
bash -n scripts/chromium-low-va-matrix.sh
d="$(mktemp -d)"
trap 'rm -rf "$d"' EXIT

bash scripts/chromium-low-va-matrix.sh /bin/true "$d/limits.csv"
test "$(wc -l < "$d/limits.csv")" -eq 12
grep -qx 'virtual_as_mib,status' "$d/limits.csv"
for mib in unlimited 512 1024 2048 4096 8192 16384 32768 65536 131072 2097152; do
  grep -qx "$mib,passed" "$d/limits.csv"
done
! grep -Eq '(https?://|/home/|0x[0-9a-f]{12,})' "$d/limits.csv"

# A failed unconstrained process must be labeled as a failure, never mistaken
# for a purely virtual-memory ceiling condition.
set +e
bash scripts/chromium-low-va-matrix.sh /bin/false "$d/failed.csv"
result=$?
set -e
test "$result" -eq 0
grep -qx 'unlimited,failed' "$d/failed.csv"
grep -qx '2097152,failed' "$d/failed.csv"

echo 'Verified unrestricted baseline, 10 limits and non-memory-failure classification.'
