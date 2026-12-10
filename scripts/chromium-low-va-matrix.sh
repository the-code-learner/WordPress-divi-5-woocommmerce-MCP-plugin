#!/usr/bin/env bash
# Read-only classification of --version under fixed RLIMIT_AS ceilings.
# Restricts only each disposable subprocess; does not change host or WP limits.
# No user URL, page content, stderr or private command-line arguments logged.
set -Eeuo pipefail
binary="$1"
outfile="$2"
test -x "$binary" || { echo "Expected executable" >&2; exit 64; }
test -n "$outfile" || { echo "Expected a private output file" >&2; exit 64; }
command -v prlimit >/dev/null
command -v timeout >/dev/null
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
printf 'virtual_as_mib,status\n' > "$outfile"
for mib in 512 1024 2048 4096 8192 16384 32768 65536; do
  bytes=$((mib * 1048576))
  set +e
  (ulimit -c 0; timeout -k 1s 6s prlimit --as="$bytes:$bytes" -- "$binary" --version > "$tmp/stdout" 2> "$tmp/stderr")
  code=$?
  set -e
  case "$code" in
    0) state=passed ;;
    124) state=timeout ;;
    133) state=sigtrap ;;
    134) state=sigabrt ;;
    137) state=killed ;;
    *) state=failed ;;
  esac
  printf '%s,%s\n' "$mib" "$state" >> "$outfile"
done
test "$(wc -l < "$outfile")" -eq 9
grep -Eq '^512,(passed|timeout|sigtrap|sigabrt|killed|failed)$' "$outfile"
echo 'Recorded 8 fixed RLIMIT_AS startup outcomes without browser raster or sandbox bypass.'
