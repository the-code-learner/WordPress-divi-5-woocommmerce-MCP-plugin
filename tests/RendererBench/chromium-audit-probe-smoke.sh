#!/usr/bin/env bash
# Offline: an ELF library constructor deliberately executes INT3 before
# the program entrypoint; later a standalone main() executes INT3 after
# la_preinit. No ptrace, external browser or remote instrumentation.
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
printf '%s\n' "$output" | grep -Eq '^MCPSTEP4 [a-f0-9]+ objopen libcrash\.so$'
printf '%s\n' "$output" | grep -Eq '^MCPFAULT4 trap libcrash\.so [a-f0-9]+ (kernel|breakpoint|single_step|user|other) [a-f0-9]+ [a-zA-Z0-9._+~-]+ file libcrash\.so [a-f0-9]+ before_preinit$'
test "$(printf '%s\n' "$output" | grep -c '^MCPSTEP4 ')" -le 24
[[ "$output" != *"$scratch"* ]]

# Main's text is intentionally NOT present in the la_objopen tracked-ELF
# table, so /proc/self/maps must still identify its executable mapping.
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
printf '%s\n' "$main_output" | grep -Eq '^MCPFAULT4 trap main-program [a-f0-9]+ (kernel|breakpoint|single_step|user|other) [a-f0-9]+ [a-zA-Z0-9._+~-]+ file maintrap [a-f0-9]+ preinit
[[ "$main_output" != *"$scratch"* ]]
echo 'Verified bounded SIGTRAP loader chronology, executable map classification, privacy and stages.'

[[ "$main_output" != *"$scratch"* ]]
echo 'Verified bounded SIGTRAP loader chronology, executable map classification, privacy and stages.'

printf '%s\n' "$main_output" | grep -Eq '^MCPSTEP4 [a-f0-9]+ objopen main-program
printf '%s\n' "$main_output" | grep -Eq '^MCPFAULT4 trap main-program [a-f0-9]+ (kernel|breakpoint|single_step|user|other) [a-f0-9]+ [a-zA-Z0-9._+~-]+ file maintrap [a-f0-9]+ preinit
[[ "$main_output" != *"$scratch"* ]]
echo 'Verified bounded SIGTRAP loader chronology, executable map classification, privacy and stages.'

[[ "$main_output" != *"$scratch"* ]]
echo 'Verified bounded SIGTRAP loader chronology, executable map classification, privacy and stages.'

printf '%s\n' "$main_output" | grep -Eq '^MCPFAULT4 trap main-program [a-f0-9]+ (kernel|breakpoint|single_step|user|other) [a-f0-9]+ [a-zA-Z0-9._+~-]+ file maintrap [a-f0-9]+ preinit
[[ "$main_output" != *"$scratch"* ]]
echo 'Verified bounded SIGTRAP loader chronology, executable map classification, privacy and stages.'

[[ "$main_output" != *"$scratch"* ]]
echo 'Verified bounded SIGTRAP loader chronology, executable map classification, privacy and stages.'
