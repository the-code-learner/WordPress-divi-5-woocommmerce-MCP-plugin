#!/usr/bin/env bash
# F is research only: V8 sandbox disabled in A baseline. No WordPress deployment.
set -Eeuo pipefail
bash -n scripts/chromium-resumable-f-build.sh
bash scripts/chromium-resumable-f-build.sh --self-test |
  grep -qx 'chromium_F_full_ninja_checkpoint_self_test=passed'
python3 scripts/chromium-complete-artifact-package.py --self-test |
  grep -qx 'complete_chromium_packaging_self_test=passed'
python3 - <<'PY'
from pathlib import Path
w=Path('.github/workflows/chromium-resumable-f.yml').read_text()
s=Path('scripts/chromium-resumable-f-build.sh').read_text()
pkg=Path('scripts/chromium-complete-artifact-package.py').read_text()
for expected in ('chunk-one:', 'chunk-two:', 'finish:', 'fail-on-cache-miss: true',
                 'chromium-resumable-f-build.sh 1 210',
                 'chromium-resumable-f-build.sh 2 210',
                 'chromium-resumable-f-build.sh 3 245'):
    assert expected in w, expected
for expected in ('chromium159-F-ninja-checkpoint.tar.zst', 'sha256sum -c --status',
                 'v8_enable_lite_mode = true', 'chromium-complete-artifact-gn.sh" A',
                 'gn gen "$out" --fail-on-unused-args', 'chromium-complete-artifact-package.py',
                 '--variant F'):
    assert expected in s, expected
assert '("A", "B", "C", "D", "F")' in pkg
assert 'v8_lite_mode_enabled' in pkg
assert 'chromium159-resumable-f-' in w
assert '--no-sandbox' not in w and '--no-sandbox' not in s
print('chromium_F_full_checkpoint_offline_smoke=passed')
PY
