#!/usr/bin/env bash
# Diagnostic-only V8 d8 builds pinned to Chromium 159's exact V8 revision.
# Never use these reduced-security variants to render real/untrusted pages.
set -Eeuo pipefail

variant="${1:-}"
outfile="${2:-}"
case "$variant" in
  ptr-off|ptr-cppgc-off) ;;
  *) echo 'Use ptr-off or ptr-cppgc-off' >&2; exit 64 ;;
esac
test -n "$outfile" && test -d "$(dirname "$outfile")" || {
  echo 'Expected existing GN output directory' >&2
  exit 64
}
# The two variants differ in exactly one experiment: whether CppGC's
# virtual-address cage is retained when V8 pointer compression is off.
# V8 heap sandbox is off ONLY to isolate the reservation mechanism in CI.
{
  printf 'is_debug = false\n'
  printf 'is_component_build = false\n'
  printf 'symbol_level = 0\n'
  printf 'v8_enable_sandbox = false\n'
  printf 'v8_enable_pointer_compression = false\n'
  printf 'v8_enable_external_code_space = false\n'
  if test "$variant" = ptr-cppgc-off; then
    printf 'cppgc_enable_caged_heap = false\n'
    printf 'cppgc_enable_pointer_compression = false\n'
  fi
} > "$outfile"
