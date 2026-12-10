#!/usr/bin/env bash
# Offline GNU loader audit diagnostic acceptance: synthetic DSO constructor
# performs INT3 before main, and the audited loader must report only its
# library basename plus an ELF virtual address without ptrace.
set -Eeuo pipefail
scratch="$(mktemp -d)"
trap 'rm -rf "$scratch"' EXIT
cat > "$scratch/constructor.c" <<'STUB'
__attribute__((constructor))
static void constructor_trap(void) {
    __asm__ __volatile__("int3");
}
void mcp_dummy(void) {}
STUB
cat > "$scratch/main.c" <<'MAIN'
void mcp_dummy(void);
int main(void) {
    mcp_dummy();
    return 0;
}
MAIN
cc -fPIC -shared -o "$scratch/libcrash.so" "$scratch/constructor.c"
cc -fPIE -pie -Wl,-rpath,"$scratch" -o "$scratch/main" "$scratch/main.c" -L"$scratch" -lcrash
cc -O2 -Wall -Wextra -Werror -fPIC -shared -fstack-protector-strong \
  -Wl,-z,relro,-z,now -o "$scratch/mcp-chromium-audit-probe.so" \
  scripts/chromium-audit-probe.c -ldl
loader="/lib64/ld-linux-x86-64.so.2"
test -x "$loader"
set +e
output="$(timeout 8 "$loader" --audit "$scratch/mcp-chromium-audit-probe.so" \
  --library-path "$scratch" "$scratch/main" 2>&1)"
exit_code=$?
set -e
printf '%s\n' "$output"
test "$exit_code" = 79
[[ "$output" =~ ^MCPAUDIT2[[:space:]]trap[[:space:]]libcrash\.so[[:space:]][a-f0-9]+[[:space:]](kernel|breakpoint|single_step|user|other)[[:space:]][a-f0-9]+[[:space:]][a-zA-Z0-9._+~-]+$ ]]
[[ "$output" != *"$scratch"* ]]
echo 'Verified no-ptrace LD_AUDIT SIGTRAP interception before DSO constructor completes.'
