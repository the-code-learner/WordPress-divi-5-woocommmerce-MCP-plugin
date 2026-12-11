#!/usr/bin/env bash
# Fast, offline fail-closed checks before the 100GiB checkout and full build.
set -Eeuo pipefail
bash -n scripts/chromium-complete-artifact-gn.sh
python3 -m py_compile scripts/chromium-complete-artifact-package.py
python3 scripts/chromium-complete-artifact-package.py --self-test |
  grep -qx 'complete_chromium_packaging_self_test=passed'
python3 scripts/chromium-compact-pa-patch.py --self-test |
  grep -qx 'compact_pa_source_smoke=passed'
bash tests/RendererBench/chromium-depot-tools-bootstrap-smoke.sh
# Confirm exact GN options inherited from the earlier A/B/C experiments.
python3 - <<'PY'
from pathlib import Path
src = Path("scripts/chromium-complete-artifact-gn.sh").read_text()
for expected in ("v8_enable_sandbox = false",
                 "use_partition_alloc_as_malloc = false",
                 "enable_backup_ref_ptr_support = false",
                 "use_alloc_token = false",
                 "v8_enable_pointer_compression = false"):
    assert expected in src
assert 'case "$variant" in A|B|C|D)' in src
assert src.count('cc_wrapper = "ccache"') == 4
workflow = Path(".github/workflows/chromium-complete-binaries.yml").read_text()
assert 'timeout-minutes: 295' not in workflow
assert 'autoninja -j "$workers" -C "$out" headless_shell' in workflow
assert 'v8:run_mksnapshot_default' in workflow
assert 'actions/cache/save@v4' in workflow
assert 'v8-snapshot-D-gdb.log' in workflow
print("complete_artifacts_gn_smoke=passed")
PY
