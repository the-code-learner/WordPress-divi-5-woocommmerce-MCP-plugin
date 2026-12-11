#!/usr/bin/env bash
# Read-only classification of --version under RLIMIT_AS ceilings.
# The unrestricted baseline is essential to separate general startup failures
# from virtual-address reservation failures on GitHub Actions / Hostinger.
# Restricts disposable subprocesses only; never changes host or WP settings.
# No user URL, page content, stderr or private command-line arguments logged.
set -Eeuo pipefail

binary="${1:-}"
outfile="${2:-}"
test -n "$binary" && test -x "$binary" || { echo "Expected executable" >&2; exit 64; }
test -n "$outfile" || { echo "Expected a private output file" >&2; exit 64; }
command -v prlimit >/dev/null
command -v timeout >/dev/null

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

printf 'virtual_as_mib,status\n' > "$outfile"
for mib in unlimited 512 1024 2048 4096 8192 16384 32768 65536 131072 2097152; do
  set +e
  if test "$mib" = unlimited; then
    ( ulimit -c 0; timeout -k 1s 6s "$binary" --version \
      > "$tmp/stdout" 2> "$tmp/stderr" )
    code=$?
  else
    bytes=$((mib * 1048576))
    ( ulimit -c 0; timeout -k 1s 6s prlimit --as="$bytes:$bytes" -- \
      "$binary" --version > "$tmp/stdout" 2> "$tmp/stderr" )
    code=$?
  fi
  set -e
  case "$code" in
    0) state=passed ;;
    124) state=timeout ;;
    133) state=sigtrap ;;
    134) state=sigabrt ;;
    137) state=killed ;;
    139) state=sigsegv ;;
    *) state=failed ;;
  esac
  printf '%s,%s\n' "$mib" "$state" >> "$outfile"
done
test "$(wc -l < "$outfile")" -eq 12
grep -Eq '^unlimited,(passed|timeout|sigtrap|sigabrt|killed|sigsegv|failed)$' "$outfile"
echo 'Recorded an unrestricted startup baseline plus 10 fixed RLIMIT_AS limits (up to 2 TiB).'
