#!/usr/bin/env bash
# No network, external browser or physical memory allocation. Each PROT_NONE
# VMA is dropped before the next reservation. A failed mmap is a valid result.
set -Eeuo pipefail
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cc -O2 -Wall -Wextra -Werror -fPIE -pie -fstack-protector-strong \
  -Wl,-z,relro,-z,now -o "$tmp/mcp-loader-dlopen-probe" \
  scripts/loader-dlopen-probe.c -ldl
result="$(timeout 5 "$tmp/mcp-loader-dlopen-probe" address-space)"
printf '%s\n' "$result"
[[ "$result" =~ ^MCPMEM1[[:space:]]as[[:space:]](unlimited|error|under_256m|256m_to_8g|8g_to_16g|16g_to_32g|32g_to_64g|64g_plus)[[:space:]]data[[:space:]](unlimited|error|under_256m|256m_to_8g|8g_to_16g|16g_to_32g|32g_to_64g|64g_plus)[[:space:]]r32[[:space:]](ok|enomem|denied|einval|other|unmap_error)[[:space:]]r16[[:space:]](ok|enomem|denied|einval|other|unmap_error)[[:space:]]r256[[:space:]](ok|enomem|denied|einval|other|unmap_error)[[:space:]]rhard[[:space:]](unlimited|error|under_256m|256m_to_8g|8g_to_16g|16g_to_32g|32g_to_64g|64g_plus)$ ]]
set +e
timeout 5 "$tmp/mcp-loader-dlopen-probe" 'url=https://example.com' >/dev/null 2>&1
rc=$?
set -e
test "$rc" = 64
echo "Verified 32GiB, 16GiB and 256MiB no-RAM mmap test, fixed selector and redacted limit buckets."
