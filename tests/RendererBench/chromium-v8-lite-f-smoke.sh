#!/usr/bin/env bash
set -Eeuo pipefail
bash -n scripts/chromium-v8-lite-f-probe.sh
bash scripts/chromium-v8-lite-f-probe.sh --self-test | grep -qx 'lite_f_offline_config=passed'
python3 - <<'PY'
from pathlib import Path
w=Path('.github/workflows/chromium-v8-lite-f.yml').read_text()
s=Path('scripts/chromium-v8-lite-f-probe.sh').read_text()
for expected in ('needs: offline', 'runs-on: ubuntu-22.04', 'if: always()',
                 'chromium-v8-lite-f-probe.sh', 'cancel-in-progress: false'):
    assert expected in w, expected
for expected in ('v8_enable_lite_mode = true', 'gn gen "$out" --fail-on-unused-args',
                 'v8:run_mksnapshot_default', 'memory-before.txt',
                 "ccache --max-size 300M", 'timeout -s INT -k 90s 210m',
                 'test "$build_rc" -eq 0'):
    assert expected in s, expected
assert "chromium-complete-artifact-gn.sh\" A " not in s
assert '--no-sandbox' not in s and '--no-sandbox' not in w
assert 'chromium159-v8-lite-f-' in w
print('chromium_lite_f_offline_smoke=passed')
PY
