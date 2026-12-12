#!/usr/bin/env bash
# Synthetic, offline Linux mmap-vs-disk-window test. No browser executable or site data.
set -Eeuo pipefail
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cc -std=c11 -O2 -Wall -Wextra -Werror \
  scripts/chromium-disk-window-mmap-probe.c -o "$tmp/probe"
command -v prlimit >/dev/null
command -v timeout >/dev/null
for ceiling_mib in 64 256; do
  for logical_gib in 1 8 32; do
    bytes=$((ceiling_mib * 1048576))
    result="$(timeout -k 2s 20s prlimit --as="$bytes:$bytes" -- \
      "$tmp/probe" "$logical_gib")"
    printf '%s\n' "$result"
    printf '%s\n' "$result" | grep -Eq \
      "^logical_gib=$logical_gib,rlimit_as_mib=$ceiling_mib,direct_mmap=ENOMEM,windowed_paged_io=passed,fixed_address_reused=passed,window_kib=64,checkpoints=5,"
    printf '%s\n' "$result" | awk -F',' -v cap="$ceiling_mib" '
      {
        split($7, peak, "=");
        split($8, blocks, "=");
        if (peak[2] == "" || peak[2] + 0 >= cap * 1024) exit 1;
        if (blocks[2] == "" || blocks[2] + 0 >= 10240) exit 1;
      }'
  done
done
# This tests application-level translation, never native pointer compatibility.
grep -Fq 'not native C pointers' scripts/chromium-disk-window-mmap-probe.c
grep -Fq 'MAP_NORESERVE' scripts/chromium-disk-window-mmap-probe.c
grep -Fq 'MAP_SHARED | MAP_FIXED' scripts/chromium-disk-window-mmap-probe.c
echo 'chromium_disk_window_mmap_offline_smoke=passed'
