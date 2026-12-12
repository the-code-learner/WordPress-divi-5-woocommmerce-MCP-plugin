#!/usr/bin/env bash
# Offline-only ELF64 translator smoke, never downloads nor runs Chromium.
set -Eeuo pipefail
python3 -m py_compile scripts/chromium159-direct-immediate-probe.py
python3 scripts/chromium159-direct-immediate-probe.py --self-test |
  grep -Fxq 'chromium159_direct_imm_patch_self_test=passed'
python3 - <<'PY'
import importlib.util
import struct
from pathlib import Path
src = Path('scripts/chromium159-direct-immediate-probe.py')
spec = importlib.util.spec_from_file_location('probe', src)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)
elf = bytearray(8192)
elf[:6] = b'\x7fELF\x02\x01'
struct.pack_into('<Q', elf, 32, 64)
struct.pack_into('<HH', elf, 54, 56, 1)
struct.pack_into('<IIQQQQQQ', elf, 64, 1, 5, 4096, 0x400000, 0, 1024, 1024, 4096)
assert mod.file_offset_for_va(elf, 0x400100) == 4352
try:
    mod.file_offset_for_va(elf, 0x500000)
except ValueError:
    pass
else:
    raise AssertionError('Accepted unmapped ELF virtual address')
workflow = Path('.github/workflows/chromium159-direct-immediate.yml').read_text()
assert 'chromium159-direct-immediate-probe.py' in workflow
assert 'timeout-minutes: 30' in workflow
assert 'results.json' in workflow
assert 'no-executable-uploads' in workflow
s = src.read_text()
assert 'ORIGINAL_HASH' in s and 'VA_IMMEDIATE = 0x48DF468' in s
assert 'SIZES_MIB = (256, 512, 1024)' in s
assert 'CAPS_MIB = (2048, 4096)' in s
assert 'no-sandbox' not in s
print('chromium159_direct_immediate_offline_smoke=passed')
PY
