#!/usr/bin/env bash
set -Eeuo pipefail
python3 -m py_compile scripts/wpe-webkit-lowva-probe.py
python3 scripts/wpe-webkit-lowva-probe.py --self-test | grep -Fxq 'wpe_webkit_lowva_offline_smoke=passed'
python3 - <<'PY'
from pathlib import Path
w=Path('.github/workflows/wpe-webkit-lowva.yml').read_text()
s=Path('scripts/wpe-webkit-lowva-probe.py').read_text()
d=Path('tests/RendererBench/wpe-webkit.Dockerfile').read_text()
for p in ('WPE_PLATFORM=headless','libwpewebkit-2.0-1','wpewebkit-webdriver','USER 10001:10001'):
    assert p in d,p
for p in ('--network=none','--ulimit core=0:0','baseline 2048 3072 4096 8192 16384',
          'wpe-webkit-lowva-probe.py','--cap-drop=ALL','--security-opt=no-new-privileges'):
    assert p in w,p
for p in ('"browserName":"MiniBrowser"','"session_capabilities"','wpe_explicit_automation_headless','/screenshot','fixture.as_uri()',
          'hostinger_test','WPE_PLATFORM','"sandbox_bypassed":False'):
    assert p in s,p
assert '"wpe:browserOptions":{"args":["--automation","--headless"]}' in s
assert '"minibrowser_exit_code"' in s
assert '--no-sandbox' not in s and '--no-sandbox' not in w
assert 'WEBKIT_DISABLE_SANDBOX' not in s
assert 'resource.setrlimit(resource.RLIMIT_AS' in s
assert '--ulimit "as=' not in w
print('wpe_webkit_lowva_pipeline_smoke=passed')
PY
