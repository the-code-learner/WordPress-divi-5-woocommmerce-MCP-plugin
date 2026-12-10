#!/usr/bin/env bash
# Offline-only tracer smoke. A temporary PIE fixture intentionally executes
# INT3; the tracer must report a FILE-relative ELF offset and no host paths.
set -Eeuo pipefail
scratch="$(mktemp -d)"
trap 'rm -rf "$scratch"' EXIT
mkdir -p "$scratch/runtime-libs"
cat > "$scratch/fixture.c" <<'STUB'
int main(void) {
    __asm__ __volatile__("int3");
    return 0;
}
STUB
cc -O0 -fPIE -pie -o "$scratch/chrome-headless-shell" "$scratch/fixture.c"
cc -O2 -Wall -Wextra -Werror -fPIE -pie -fstack-protector-strong \
  -Wl,-z,relro,-z,now -o "$scratch/runtime-libs/mcp-chromium-rip-probe" \
  scripts/chromium-rip-probe.c -ldl
loader="/lib64/ld-linux-x86-64.so.2"
test -x "$loader"
output="$(timeout 8 "$loader" --library-path "$scratch/runtime-libs" \
  "$scratch/runtime-libs/mcp-chromium-rip-probe")"
printf '%s\n' "$output"
[[ "$output" =~ ^MCPTRAP1[[:space:]]trap[[:space:]]chrome-headless-shell[[:space:]][a-f0-9]+[[:space:]]-?[[:digit:]]+[[:space:]]1$ ]]
if "$scratch/runtime-libs/mcp-chromium-rip-probe" 'any-other-program' >/dev/null 2>&1; then
  echo 'Diagnostic helper improperly accepted an arbitrary argument' >&2
  exit 1
fi
echo 'Verified own-child ptrace, fixed executable, private GNU loader, redacted ELF offset.'
