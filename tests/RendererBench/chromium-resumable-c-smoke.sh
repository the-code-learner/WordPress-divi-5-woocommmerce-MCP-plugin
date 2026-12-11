#!/usr/bin/env bash
set -Eeuo pipefail
bash -n scripts/chromium-resumable-c-build.sh
bash scripts/chromium-resumable-c-build.sh --self-test |
  grep -qx 'chromium_A_full_ninja_checkpoint_self_test=passed'
python3 - <<'PY'
from pathlib import Path
w=Path('.github/workflows/chromium-resumable-c.yml').read_text()
s=Path('scripts/chromium-resumable-c-build.sh').read_text()
for expected in ('chunk-one:', 'chunk-two:', 'finish:', 'actions/cache/save@v4',
                 'actions/cache/restore@v4', 'fail-on-cache-miss: true',
                 'chromium-resumable-c-build.sh 1 210',
                 'chromium-resumable-c-build.sh 2 210',
                 'chromium-resumable-c-build.sh 3 245'):
    assert expected in w, expected
for expected in ('chromium159-C-ninja-checkpoint.tar.zst', 'sha256sum -c --status',
                 'gn gen "$out" --fail-on-unused-args', 'timeout -s INT -k 90s',
                 'chromium-complete-artifact-package.py'):
    assert expected in s, expected
assert '--no-sandbox' not in s and '--no-sandbox' not in w
print('chromium_A_resumable_offline_smoke=passed')
PY
