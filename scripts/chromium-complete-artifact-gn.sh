#!/usr/bin/env bash
# Exact Chromium 159 research configurations A/B/C/D. Build artifacts only.
# No production release and no executable downloaded at WordPress runtime.
set -Eeuo pipefail

variant="${1:-}"
src="${2:-}"
case "$variant" in A|B|C|D) ;; *) echo "Use variant A, B, C or D" >&2; exit 64 ;; esac
test -n "$src" && test -d "$src" || { echo "Missing Chromium source directory" >&2; exit 65; }
src="$(cd "$src" && pwd -P)"
test "$(git -C "$src" rev-parse HEAD)" = feb46ee808abee961e9321277b70b55697d3f8ad || {
  echo "Refusing anything but exact Chromium 159.0.8154.59" >&2; exit 66;
}
test -f "$src/headless/BUILD.gn" && test -f "$src/v8/BUILD.gn" || {
  echo "Chromium source checkout incomplete" >&2; exit 67;
}
out="$src/out/mcp-complete-$variant"
mkdir -p "$out"
case "$variant" in
 A)
  cat > "$out/args.gn" <<'GN'
is_debug = false
is_component_build = false
symbol_level = 0
cc_wrapper = "ccache"
v8_enable_sandbox = false
GN
  ;;
 B)
  cat > "$out/args.gn" <<'GN'
is_debug = false
is_component_build = false
symbol_level = 0
cc_wrapper = "ccache"
v8_enable_sandbox = false
use_partition_alloc_as_malloc = false
enable_backup_ref_ptr_support = false
use_alloc_token = false
GN
  ;;
 C)
  cat > "$out/args.gn" <<'GN'
is_debug = false
is_component_build = false
symbol_level = 0
cc_wrapper = "ccache"
v8_enable_sandbox = false
v8_enable_pointer_compression = false
GN
  ;;
 D)
  cat > "$out/args.gn" <<'GN'
is_debug = false
is_component_build = false
symbol_level = 0
cc_wrapper = "ccache"
GN
  ;;
esac
test -s "$out/args.gn"
echo "gn_variant=$variant"
echo "gn_args_sha256=$(sha256sum "$out/args.gn" | cut -d' ' -f1)"
echo "gn_output=out/mcp-complete-$variant"
