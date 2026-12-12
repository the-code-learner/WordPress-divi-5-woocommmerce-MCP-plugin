#!/usr/bin/env bash
# Diagnostic-only helper: rebootstrap the exact depot_tools checkout in the
# disposable CI runner after gclient sync/runhooks, before GN is invoked.
# No source download, package install, browser startup or WordPress changes.
set -Eeuo pipefail

depot_dir="${1:-}"
mode="${2:-}"
case "$mode" in ''|--check-gn) ;; *) echo 'Invalid bootstrap mode' >&2; exit 64 ;; esac
test -n "$depot_dir" && test -d "$depot_dir/.git" && test -x "$depot_dir/ensure_bootstrap" || {
  echo 'Missing depot_tools checkout/bootstrap helper' >&2
  exit 65
}
test -x "$depot_dir/gn" || { echo 'Missing GN wrapper' >&2; exit 65; }
# depot_tools explicitly supports reinitialization with ensure_bootstrap.
# Running it AFTER runhooks repairs a missing python3_bin_reldir.txt that
# earlier workflows encountered despite their successful source sync.
export DEPOT_TOOLS_UPDATE=0
"$depot_dir/ensure_bootstrap"
test -s "$depot_dir/python3_bin_reldir.txt" || {
  echo 'depot_tools bootstrap did not create its Python marker' >&2
  exit 66
}
if test "$mode" = --check-gn; then
  # The caller runs this from the already-synced chromium/src directory.
  "$depot_dir/gn" --version >/dev/null || {
    echo 'depot_tools GN wrapper unusable after bootstrap' >&2
    exit 67
  }
fi
printf 'depot_tools_bootstrap=passed\n'
