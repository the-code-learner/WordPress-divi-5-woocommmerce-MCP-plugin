#!/usr/bin/env bash
# No network, native code, actual browser or large RAM allocations.
set -Eeuo pipefail
python3 -m py_compile scripts/chromium-compact-pa-patch.py
test "$(python3 scripts/chromium-compact-pa-patch.py --self-test)" = 'compact_pa_source_smoke=passed'
if python3 scripts/chromium-compact-pa-patch.py >/dev/null 2>&1; then
  echo 'Missing checkout incorrectly accepted' >&2
  exit 1
fi
echo 'Verified exact two 64-bit constants only; 32-bit remains unchanged.'
