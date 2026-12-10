#!/usr/bin/env bash
# Manual-only source-build experiment for Chromium 159, NEVER WordPress runtime.
# Requires a provisioned x86_64 Linux builder with >=100GiB free disk BEFORE fetching source,
# depot_tools GN/autoninja and a fully synced, exact-source-commit Chromium checkout.
# Does not fetch unknown source, alter host limits, change sandbox flags,
# or package binaries for WordPress distribution.
set -Eeuo pipefail

variant="$1"
src="$2"
case "$variant" in A|B|C) ;; *) echo "Use variant A, B or C" >&2; exit 64 ;; esac
test -n "$src" && test -d "$src" || { echo "Provide a full Chromium src checkout" >&2; exit 64; }
test "$(uname -m)" = x86_64 && test "$(uname -s)" = Linux || {
  echo "This experiment requires Linux x86_64" >&2; exit 65;
}
for tool in git gn autoninja sha256sum prlimit timeout; do
  command -v "$tool" >/dev/null || { echo "Missing builder tool: $tool" >&2; exit 66; }
done
src="$(cd "$src" && pwd -P)"
if test "$(git -C "$src" rev-parse HEAD)" != "feb46ee808abee961e9321277b70b55697d3f8ad"; then
  echo "Refusing source other than Chromium 159.0.8154.59 commit feb46ee8" >&2
  exit 67
fi
test -f "$src/headless/BUILD.gn" && test -f "$src/v8/BUILD.gn" || {
  echo "Chromium/V8 source checkout is incomplete" >&2; exit 68;
}
disk_kib="$(df -Pk "$src" | awk 'END {print $4}')"
if test "$disk_kib" -lt 20971520; then
  echo "Builder has less than 20GiB free AFTER source sync, refusing massive compile" >&2
  exit 69
fi
out="out/mcp-low-va-$variant"
mkdir -p "$src/$out"
case "$variant" in
 A)
  cat > "$src/$out/args.gn" <<'GN'
is_debug = false
is_component_build = false
symbol_level = 0
v8_enable_sandbox = false
GN
  ;;
 B)
  cat > "$src/$out/args.gn" <<'GN'
is_debug = false
is_component_build = false
symbol_level = 0
v8_enable_sandbox = false
use_partition_alloc_as_malloc = false
enable_backup_ref_ptr_support = false
use_alloc_token = false
GN
  ;;
 C)
  cat > "$src/$out/args.gn" <<'GN'
is_debug = false
is_component_build = false
symbol_level = 0
v8_enable_sandbox = false
v8_enable_pointer_compression = false
GN
  ;;
esac
cd "$src"
# If a flag is no longer accepted at this tag, GN fails CLOSED.
gn gen "$out" --fail-on-unused-args
# Build the actual headless-shell target, not a synthetic renderer.
autoninja -j 2 -C "$out" headless_shell
binary="$src/$out/headless_shell"
test -x "$binary"
# Standard startup only; Chromium sandbox flags are untouched.
timeout 15 "$binary" --version >/dev/null
echo "chromium_tag=159.0.8154.59"
echo "variant=$variant"
echo "gn_args_sha256=$(sha256sum "$src/$out/args.gn" | cut -d' ' -f1)"
echo "headless_shell_sha256=$(sha256sum "$binary" | cut -d' ' -f1)"
echo "version_status=passed"
echo "NOTE: no production release permitted without sandbox and Divi screenshot review."
