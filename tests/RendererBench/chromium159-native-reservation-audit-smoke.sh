#!/usr/bin/env bash
# No Chromium build, no network and no WordPress. Audit-only pinned-browser probe.
set -Eeuo pipefail
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cc -std=c11 -O2 -Wall -Wextra -Werror -fno-omit-frame-pointer \
  -fPIC -shared -ldl scripts/chromium159-lowva-callsite-audit.c \
  -o "$tmp/liblowva_audit.so"
cat > "$tmp/mmap-selftest.c" <<'C'
#define _GNU_SOURCE
#include <errno.h>
#include <stdio.h>
#include <sys/mman.h>
#include <stddef.h>
int main(void) {
  size_t large = (size_t)32 * 1024 * 1024 * 1024ull;
  void *p = mmap(NULL, large, PROT_NONE,
                 MAP_PRIVATE | MAP_ANONYMOUS | MAP_NORESERVE, -1, 0);
  if (p != MAP_FAILED) { munmap(p, large); return 50; }
  if (errno != ENOMEM) return 51;
  puts("large_mapping_rejected_as_expected=passed");
  return 0;
}
C
cc -std=c11 -O2 -Wall -Wextra -Werror "$tmp/mmap-selftest.c" -o "$tmp/selftest"
# Interposition must preserve kernel memory-map semantics and errno.
env LD_PRELOAD="$tmp/liblowva_audit.so" \
  prlimit --as=268435456:268435456 -- "$tmp/selftest" \
  > "$tmp/stdout" 2> "$tmp/stderr"
grep -Fxq 'large_mapping_rejected_as_expected=passed' "$tmp/stdout"
grep -Eq '^lowva_audit event=mmap mib=32768 prot=0 flags=0x[0-9a-f]+ outcome=12 caller=(other|unknown) offset=0x[0-9a-f]+$' "$tmp/stderr"
python3 -m py_compile scripts/chromium159-native-reservation-disassemble.py
python3 scripts/chromium159-native-reservation-disassemble.py --self-test |
  grep -Fxq 'chromium159_native_reserve_disasm_self_test=passed'
python3 -m py_compile scripts/chromium159-native-reservation-audit.py
python3 scripts/chromium159-native-reservation-audit.py --self-test |
  grep -Fxq 'chromium159_native_reserve_audit_self_test=passed'
python3 - <<'PY'
from pathlib import Path
w = Path('.github/workflows/chromium159-native-reservation-audit.yml').read_text()
s = Path('scripts/chromium159-native-reservation-audit.py').read_text()
c = Path('scripts/chromium159-lowva-callsite-audit.c').read_text()
assert 'chromium159-native-reservation-audit.py' in w
assert 'chromium159-native-reservation-disassemble.py' in w
assert 'bounded-disassembly.txt' in w
assert 'timeout-minutes: 40' in w
assert 'chromium-prebuilt-hostinger-probe.py' in s
assert 'pinned().setup("official159"' in s
assert 'CAPS = (None, 2048, 4096)' in s
assert 'source_sha256' not in s or 'setup("official159"' in s
assert 'browser_executable_unmodified' in s
assert '"--version"' in s and '"--screenshot="' in s
assert 'MAP_FAILED' in c and 'SYS_mmap' in c and 'dladdr' in c
assert 'MAP_FIXED' not in c
assert not any('--' + 'no-sandbox' in line for line in s.splitlines() if 'cmd +=' in line)
print('chromium159_native_reservation_audit_offline_smoke=passed')
PY
