#!/usr/bin/env bash
set -Eeuo pipefail
bash -n scripts/chromium-low-va-combined-e-gn.sh
python3 scripts/chromium-compact-pa-patch.py --self-test | grep -qx 'compact_pa_source_smoke=passed'
python3 scripts/chromium-e-offline-raster.py --self-test | grep -qx 'chromium_E_png_probe_self_test=passed'
python3 - <<'PY'
from pathlib import Path
src = Path('scripts/chromium-low-va-combined-e-gn.sh').read_text()
for expected in (
    'v8_enable_concurrent_mksnapshot = false',
    'use_partition_alloc_as_malloc = false',
    'enable_backup_ref_ptr_support = false',
    'use_alloc_token = false',
    'v8_enable_sandbox = false',
    'v8_enable_pointer_compression = false',
    'v8_enable_external_code_space = false',
    'cppgc_enable_caged_heap = false',
    'cppgc_enable_pointer_compression = false',
    'cc_wrapper = "ccache"',
    'feb46ee808abee961e9321277b70b55697d3f8ad',
):
    assert expected in src, expected
workflow = Path('.github/workflows/chromium-low-va-combined-e.yml').read_text()
assert 'chromium-compact-pa-patch.py' in workflow
assert 'v8:run_mksnapshot_default' in workflow
assert 'autoninja -j "$workers" -C out/mcp-low-va-E headless_shell' in workflow
assert 'actions/cache/save@v4' in workflow
assert '--no-sandbox' not in workflow
assert 'timeout-minutes: 295' not in workflow
assert 'no browser executable' in workflow
assert 'chromium-e-offline-raster.py' in workflow
assert 'raster/results.csv' in workflow
assert 'raster/*.png' in workflow
assert '--no-sandbox' not in workflow
print('chromium_E_offline_smoke=passed')
PY
