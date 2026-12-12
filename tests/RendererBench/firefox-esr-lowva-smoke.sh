#!/usr/bin/env bash
set -Eeuo pipefail
python3 -m py_compile scripts/firefox-esr-lowva-probe.py
python3 scripts/firefox-esr-lowva-probe.py --self-test | grep -Fxq 'firefox_esr_lowva_self_test=passed'
python3 - <<'PY'
from pathlib import Path
w=Path('.github/workflows/firefox-esr-lowva.yml').read_text()
s=Path('scripts/firefox-esr-lowva-probe.py').read_text()
assert 'matrix:' in w and 'esr140, esr128' in w
assert '140.17.0esr' in s and '128.14.0esr' in s
assert 'SHA256SUMS' in s and 'official Mozilla checksum mismatch' in s
assert '3072' in s and '4096' in s and '8192' in s
assert 'sandbox_bypass' in s and '"hostinger_test":False' in s
assert 'page.as_uri()' in s and '"--screenshot"' in s
assert '"--headless"' in s and '"--no-remote"' in s
assert '--no-sandbox' not in s and '--no-sandbox' not in w
assert 'http://' not in s
print('firefox_esr_lowva_config_smoke=passed')
PY
