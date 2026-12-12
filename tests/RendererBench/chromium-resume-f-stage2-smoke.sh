#!/usr/bin/env bash
set -Eeuo pipefail
bash -n scripts/chromium-resume-f-stage2.sh
bash scripts/chromium-resume-f-stage2.sh --self-test |
  grep -qx 'chromium_F_full_ninja_checkpoint_self_test=passed'
python3 - <<'PY'
from pathlib import Path
w=Path('.github/workflows/chromium-resume-f-stage2.yml').read_text()
s=Path('scripts/chromium-resume-f-stage2.sh').read_text()
for expected in ('chromium159-Ninja-F-2-48898681271',
                 'chromium159-Ninja-F-rescue-3-', 'chromium159-Ninja-F-rescue-4-',
                 'resume-stage-3:', 'resume-stage-4:', 'finish-stage-5:',
                 'chromium-resume-f-stage2.sh 3 245',
                 'chromium-resume-f-stage2.sh 4 210',
                 'chromium-resume-f-stage2.sh 5 245', 'fail-on-cache-miss: true',
                 'cancel-in-progress: false'):
    assert expected in w, expected
for expected in ('case "$stage:$budget" in 3:245|4:210|5:245',
                 'sha256sum -c --status', 'chromium-complete-artifact-package.py',
                 'if test "$stage" != 5; then', 'gn gen "$out" --fail-on-unused-args'):
    assert expected in s, expected
assert '--no-sandbox' not in w and '--no-sandbox' not in s
print('chromium_F_rescue_stage2_offline_smoke=passed')
PY
