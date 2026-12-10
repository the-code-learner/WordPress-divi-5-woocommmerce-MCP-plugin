#!/usr/bin/env bash
# Offline, no-network smoke for bounded exported mmap/mmap64 interposition.
set -Eeuo pipefail
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cc -O2 -Wall -Wextra -Werror -fPIC -shared -fstack-protector-strong \
  -Wl,-z,relro,-z,now -o "$tmp/mcp-chromium-mmap-probe.so" \
  scripts/chromium-mmap-probe.c
cat > "$tmp/fixture.c" <<'C'
#define _GNU_SOURCE
#include <errno.h>
#include <stddef.h>
#include <sys/mman.h>
int main(void) {
    void *p = mmap64(NULL, 0x10000000ULL, PROT_NONE,
                    MAP_ANONYMOUS | MAP_PRIVATE, -1, 0);
    if (p == MAP_FAILED) return errno == ENOMEM ? 0 : 1;
    return munmap(p, 0x10000000ULL) == 0 ? 0 : 2;
}
C
cc -O0 -Wall -Wextra -Werror -o "$tmp/fixture" "$tmp/fixture.c"
loader=/lib64/ld-linux-x86-64.so.2
test -x "$loader"
"$loader" --preload "$tmp/mcp-chromium-mmap-probe.so" "$tmp/fixture" 2> "$tmp/log"
grep -Fxq 'MCPMMAP1 ready' "$tmp/log"
grep -Eq '^MCPMMAP1 mmap64 exact256m (ok|enomem)$' "$tmp/log"
! grep -Eq '(/home/|https://|0x[0-9a-f]{12,})' "$tmp/log"
echo 'Verified diagnostic-only mmap64 intercept and redacted finite output.'
