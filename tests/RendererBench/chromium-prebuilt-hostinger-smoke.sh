#!/usr/bin/env bash
set -Eeuo pipefail
python3 -m py_compile scripts/chromium-prebuilt-hostinger-probe.py
python3 scripts/chromium-prebuilt-hostinger-probe.py --self-test | grep -Fxq 'prebuilt_hostinger_offline_smoke=passed'
python3 - <<'PY'
from pathlib import Path
w=Path('.github/workflows/chromium-prebuilt-hostinger.yml').read_text()
s=Path('scripts/chromium-prebuilt-hostinger-probe.py').read_text()
assert 'matrix:' in w and 'official159, chromedp159, gabion157' in w
assert 'timeout-minutes: 40' in w and 'cancel-in-progress: false' in w
assert '175781202ddace36fc99c5f7ea3d610bb43a6e0bebe318ac61fd4480b0d3f693' in s
assert 'chromedp/headless-shell:159.0.8154.59' in s
assert 'chromedp-157.0.8103.27' in s
assert '(2048, 3072, 4096, 8192, 16384, 32768, 65536)' in s
assert 'data:text/html,' in s
assert '"hostinger_test": False' in s
assert '--no-sandbox' not in s and '--no-sandbox' not in w
assert '"--version"' in s
print('chromium_prebuilt_hostinger_config_smoke=passed')
PY
