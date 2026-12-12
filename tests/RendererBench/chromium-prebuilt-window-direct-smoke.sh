#!/usr/bin/env bash
# Does not fetch, build or execute Chromium. Tests ONLY our small diagnostic shim.
set -Eeuo pipefail
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cc -std=c11 -O2 -Wall -Wextra -Werror -fPIC -shared -pthread \
  scripts/chromium-prebuilt-mmap-window-shim.c -o "$tmp/window.so"
cat > "$tmp/mmap-selftest.c" <<'C'
#define _GNU_SOURCE
#include <errno.h>
#include <stdio.h>
#include <sys/mman.h>
#include <stdint.h>
int main(void) {
  size_t large = (size_t)32 * 1024 * 1024 * 1024ull;
  void *p = mmap(NULL, large, PROT_NONE,
                 MAP_PRIVATE | MAP_ANONYMOUS | MAP_NORESERVE, -1, 0);
  if (p == MAP_FAILED) { printf("direct_mmap_errno=%d\n", errno); return 42; }
  int write_to_absent_offset = mprotect((char *)p + 1024 * 1024, 4096, PROT_READ);
  printf("32g_64k_window=%s\n", write_to_absent_offset == -1 ?
         "mapped_but_native_pointer_denied" : "unsafe");
  if (munmap(p, large) != 0) return 50;
  return write_to_absent_offset == -1 ? 0 : 51;
}
C
cc -std=c11 -O2 -Wall -Wextra -Werror "$tmp/mmap-selftest.c" -o "$tmp/mmap-selftest"
if prlimit --as=268435456:268435456 -- "$tmp/mmap-selftest" > "$tmp/control"; then
  echo 'Unexpected native 32 GiB reservation under 256 MiB RLIMIT_AS' >&2
  exit 60
fi
grep -Fxq 'direct_mmap_errno=12' "$tmp/control"
DIVI_LOVA_WINDOW_MODE=window LD_PRELOAD="$tmp/window.so" \
  prlimit --as=268435456:268435456 -- "$tmp/mmap-selftest" \
  > "$tmp/with-window" 2> "$tmp/shim-log"
grep -Fxq '32g_64k_window=mapped_but_native_pointer_denied' "$tmp/with-window"
grep -Fq 'divi_window_event=virtual_window requested_mib=32768 result=1' "$tmp/shim-log"
python3 -m py_compile scripts/chromium-prebuilt-window-direct-probe.py
python3 scripts/chromium-prebuilt-window-direct-probe.py --self-test \
  | grep -Fxq 'chromium_prebuilt_window_direct_smoke=passed'
python3 - <<'PY'
from pathlib import Path
w = Path('.github/workflows/chromium-prebuilt-window-direct.yml').read_text()
s = Path('scripts/chromium-prebuilt-window-direct-probe.py').read_text()
assert 'chromium-prebuilt-hostinger-probe.py' in s
assert 'source.setup("official159"' in s
assert 'run_browser(binary' in s
assert 'kind in ("version", "raster")' in s
assert 'MODES = ("audit", "window")' in s
assert 'CAPS = (2048, 4096)' in s
assert 'browser_executable_unmodified' in s
assert 'Real prebuilt Chromium 159' in w
assert 'no-sandbox' not in w and 'no-sandbox' not in s
print('chromium_prebuilt_mmap_window_smoke=passed')
PY
