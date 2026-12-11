#!/usr/bin/env bash
# Chromium 159 ONLY: diagnostic E. Weakens V8 mitigations and allocator layout.
# Do NOT use E to render untrusted URLs or distribute through WordPress.
set -Eeuo pipefail
src="${1:-}"
test -n "$src" && test -d "$src" || exit 64
test "$(git -C "$src" rev-parse HEAD)" = feb46ee808abee961e9321277b70b55697d3f8ad || exit 65
test -f "$src/headless/BUILD.gn" && test -f "$src/v8/BUILD.gn" || exit 66
out="$src/out/mcp-low-va-E"
mkdir -p "$out"
cat > "$out/args.gn" <<'GN'
is_debug = false
is_component_build = false
symbol_level = 0
cc_wrapper = "ccache"
v8_enable_concurrent_mksnapshot = false
# Separate too-small PA core pools from malloc routing during V8 codegen.
# Mirrors known GN-supported configuration B on the pinned Chromium source.
use_partition_alloc_as_malloc = false
enable_backup_ref_ptr_support = false
use_alloc_token = false
v8_enable_sandbox = false
v8_enable_pointer_compression = false
v8_enable_external_code_space = false
cppgc_enable_caged_heap = false
cppgc_enable_pointer_compression = false
GN
echo "research_only=YES"
echo "experiment=E-v8-and-partitionalloc-low-VA"
echo "gn_args_sha256=$(sha256sum "$out/args.gn" | cut -d' ' -f1)"
