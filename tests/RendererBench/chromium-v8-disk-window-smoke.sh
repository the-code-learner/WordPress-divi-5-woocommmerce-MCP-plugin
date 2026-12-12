#!/usr/bin/env bash
# Real V8 JavaScript TypedArrays backed by one 64 KiB remappable native VMA.
# Node is the V8 embedder; this does NOT patch Chromium's GC or PartitionAlloc.
set -Eeuo pipefail
command -v node >/dev/null
command -v cc >/dev/null
command -v prlimit >/dev/null
command -v timeout >/dev/null
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
node_include="$(node -p "require('node:path').resolve(process.execPath, '../../include/node')")"
if ! test -f "$node_include/node_api.h"; then node_include="/usr/include/node"; fi
test -f "$node_include/node_api.h"
cc -std=c11 -O2 -Wall -Wextra -Werror -fPIC -shared \
  -I"$node_include" scripts/chromium-v8-disk-window-addon.c \
  -o "$tmp/pager_addon.node"
ulimit -c 0
for cap in 2048 4096; do
  for logical in 1 8 32; do
    bytes=$((cap * 1048576))
    result="$(timeout -k 2s 20s prlimit --as="$bytes:$bytes" -- \
      node --no-warnings \
      tests/RendererBench/chromium-v8-disk-window-test.js \
      "$tmp/pager_addon.node" "$logical")"
    printf 'rlimit_as_mib=%s %s\n' "$cap" "$result"
    printf '%s\n' "$result" | grep -Eq \
      "^v8_actual_typed_arrays=passed logical_gib=$logical window_kib=64 vm_kib=[0-9]+ disk_blocks_kib=[0-9]+$"
    printf '%s\n' "$result" | grep '^v8_actual_typed_arrays=passed ' | awk -v limit="$cap" -v limit_kib="$((cap * 1024))" '{
      split($4, vm, "="); split($5, disk, "=");
      if (vm[2] == "" || vm[2] + 0 >= limit_kib) exit 1;
      if (disk[2] == "" || disk[2] + 0 >= 10240) exit 1;
    }'
  done
done
grep -Fq 'napi_detach_arraybuffer' scripts/chromium-v8-disk-window-addon.c
grep -Fq 'MAP_SHARED | MAP_FIXED' scripts/chromium-v8-disk-window-addon.c
grep -Fq 'napi_create_external_arraybuffer' scripts/chromium-v8-disk-window-addon.c
echo 'chromium_v8_disk_window_offline_smoke=passed'
