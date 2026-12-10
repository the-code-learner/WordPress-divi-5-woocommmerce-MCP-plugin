#!/usr/bin/env bash
# Offline-only GN argument generator smoke test. No network or browser needed.
set -Eeuo pipefail
bash -n scripts/v8-pointer-cage-gn-args.sh
bash -n scripts/v8-low-va-d8-matrix.sh
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
bash scripts/v8-pointer-cage-gn-args.sh ptr-off "$work/off.gn"
bash scripts/v8-pointer-cage-gn-args.sh ptr-cppgc-off "$work/cppgc.gn"
for f in "$work/off.gn" "$work/cppgc.gn"; do
  grep -qx 'v8_enable_sandbox = false' "$f"
  grep -qx 'v8_enable_pointer_compression = false' "$f"
  grep -qx 'v8_enable_external_code_space = false' "$f"
  ! grep -Eq '(^|[[:space:]])(--no-sandbox|https?://|/home/)' "$f"
done
! grep -q '^cppgc_enable_caged_heap' "$work/off.gn"
grep -qx 'cppgc_enable_caged_heap = false' "$work/cppgc.gn"
grep -qx 'cppgc_enable_pointer_compression = false' "$work/cppgc.gn"
if bash scripts/v8-pointer-cage-gn-args.sh unknown "$work/invalid.gn" >/dev/null 2>&1; then
  echo 'Unknown variant was incorrectly accepted' >&2
  exit 1
fi
test ! -e "$work/invalid.gn"
echo 'Verified two finite GN variants and failed-closed unknown variant.'
