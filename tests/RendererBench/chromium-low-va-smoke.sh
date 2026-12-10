#!/usr/bin/env bash
# No network, Chromium source checkout or RAM-heavy workload required.
set -Eeuo pipefail
bash -n scripts/chromium-low-va-build.sh
bash -n scripts/chromium-low-va-matrix.sh
d="$(mktemp -d)"
trap 'rm -rf "$d"' EXIT
bash scripts/chromium-low-va-matrix.sh /bin/true "$d/limits.csv"
test "$(wc -l < "$d/limits.csv")" -eq 9
grep -qx 'virtual_as_mib,status' "$d/limits.csv"
for mib in 512 1024 2048 4096 8192 16384 32768 65536; do
  grep -qx "$mib,passed" "$d/limits.csv"
done
! grep -Eq '(https?://|/home/|0x[0-9a-f]{12,})' "$d/limits.csv"
echo 'Verified fixed eight-limit experiment and source-build shell syntax.'
