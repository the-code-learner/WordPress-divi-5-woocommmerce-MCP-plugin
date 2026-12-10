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
printf '%s\n' "$output" | grep -Eq '^MCPSTEP4 [a-f0-9]+ objopen libcrash\\.so
[[ "$output" != *"$scratch"* ]]
# Second fixture: SIGTRAP in main(), after la_preinit. Its executable
# is deliberately not in the callback's tracked PT_LOAD table, so the
# bounded signal-time /proc/self/maps lookup must identify that image.
cat > "$scratch/maintrap.c" <<'STUB'
int main(void) {
    __asm__ __volatile__("int3");
    return 0;
}
STUB
cc -fPIE -pie -o "$scratch/maintrap" "$scratch/maintrap.c"
set +e
main_output="$(timeout 8 "$loader" --audit "$scratch/mcp-chromium-audit-probe.so" \
  --library-path "$scratch" "$scratch/maintrap" 2>&1)"
main_status=$?
set -e
printf '%s\n' "$main_output"
test "$main_status" = 79
printf '%s\n' "$main_output" | grep -Eq '^MCPSTEP4 [a-f0-9]+ preinit reached

printf '%s\n' "$output" | grep -Eq '^MCPFAULT4 trap libcrash\\.so [a-f0-9]+ (kernel|breakpoint|single_step|user|other) [a-f0-9]+ [a-zA-Z0-9._+~-]+ file libcrash\\.so [a-f0-9]+ before_preinit
[[ "$output" != *"$scratch"* ]]
echo 'Verified no-ptrace LD_AUDIT SIGTRAP interception before DSO constructor completes.'

test "$(printf '%s\n' "$output" | grep -c '^MCPSTEP4 ')" -le 24
[[ "$output" != *"$scratch"* ]]
echo 'Verified no-ptrace LD_AUDIT SIGTRAP interception before DSO constructor completes.'

printf '%s\n' "$main_output" | grep -Eq '^MCPFAULT4 trap unknown 0 (kernel|breakpoint|single_step|user|other) [a-f0-9]+ [a-zA-Z0-9._+~-]+ file maintrap [a-f0-9]+ preinit

printf '%s\n' "$output" | grep -Eq '^MCPFAULT4 trap libcrash\\.so [a-f0-9]+ (kernel|breakpoint|single_step|user|other) [a-f0-9]+ [a-zA-Z0-9._+~-]+ file libcrash\\.so [a-f0-9]+ before_preinit
[[ "$output" != *"$scratch"* ]]
echo 'Verified no-ptrace LD_AUDIT SIGTRAP interception before DSO constructor completes.'

test "$(printf '%s\n' "$output" | grep -c '^MCPSTEP4 ')" -le 24
[[ "$output" != *"$scratch"* ]]
echo 'Verified no-ptrace LD_AUDIT SIGTRAP interception before DSO constructor completes.'

[[ "$main_output" != *"$scratch"* ]]
echo 'Verified bounded loader chronology, before/after preinit, and no-ptrace faulting /proc mapping.'

printf '%s\n' "$output" | grep -Eq '^MCPFAULT4 trap libcrash\\.so [a-f0-9]+ (kernel|breakpoint|single_step|user|other) [a-f0-9]+ [a-zA-Z0-9._+~-]+ file libcrash\\.so [a-f0-9]+ before_preinit
[[ "$output" != *"$scratch"* ]]
echo 'Verified no-ptrace LD_AUDIT SIGTRAP interception before DSO constructor completes.'

test "$(printf '%s\n' "$output" | grep -c '^MCPSTEP4 ')" -le 24
[[ "$output" != *"$scratch"* ]]
echo 'Verified no-ptrace LD_AUDIT SIGTRAP interception before DSO constructor completes.'
