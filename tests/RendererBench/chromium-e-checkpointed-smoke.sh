#!/usr/bin/env bash
set -Eeuo pipefail
bash -n scripts/chromium-e-checkpointed-build.sh
bash -n scripts/chromium-low-va-combined-e-gn.sh
bash scripts/chromium-e-checkpointed-build.sh --self-test | grep -Fxq \
  'chromium_E_full_ninja_checkpoint_self_test=passed'
python3 scripts/chromium-compact-pa-patch.py --self-test | grep -Fxq 'compact_pa_source_smoke=passed'
python3 scripts/chromium-e-offline-raster.py --self-test | grep -Fxq 'chromium_E_png_probe_self_test=passed'
python3 - <<'PY'
from pathlib import Path
w=Path('.github/workflows/chromium-e-checkpointed.yml').read_text()
s=Path('scripts/chromium-e-checkpointed-build.sh').read_text()
e=Path('scripts/chromium-low-va-combined-e-gn.sh').read_text()
for expected in (
    'chromium159-Ninja-E-1-', 'chromium159-Ninja-E-2-',
    'fail-on-cache-miss: true', 'cancel-in-progress: false',
    'chromium-e-checkpointed-build.sh 1 210',
    'chromium-e-checkpointed-build.sh 2 210',
    'chromium-e-checkpointed-build.sh 3 245',
    'raster/results.csv', 'raster/*.png', 'timeout-minutes: 345',
):
    assert expected in w, expected
for expected in (
    'case "$stage:$budget" in', 'sha256sum -c --status',
    'chromium-compact-pa-patch.py', 'chromium-low-va-combined-e-gn.sh',
    'gn gen "$out" --fail-on-unused-args',
    'chromium-e-offline-raster.py', 'chromium-low-va-matrix.sh',
    'test "$(git -C "$src" rev-parse HEAD)" = "$pin"',
    'compressed_checkpoint_bytes=', 'if test "$stage" != 3',
):
    assert expected in s, expected
assert 'v8_enable_sandbox = false' in e
assert 'use_partition_alloc_as_malloc = false' in e
assert 'enable_backup_ref_ptr_support = false' in e
assert 'use_alloc_token = false' in e
assert '--no-sandbox' not in w and '--no-sandbox' not in s
assert 'chromium159-E-complete-runtime.tar.gz' not in w
assert 'screenshot' in Path('scripts/chromium-e-offline-raster.py').read_text()
print('chromium_E_checkpointed_offline_smoke=passed')
PY
