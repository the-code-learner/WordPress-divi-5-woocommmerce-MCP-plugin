#!/usr/bin/env bash
# Classify fixed V8 d8 JavaScript initialization under bounded RLIMIT_AS.
# Always compare an unconstrained baseline first: without that, SIGTRAP at
# every ceiling is inconclusive (it may be a general binary startup failure).
# No user-supplied JavaScript, URLs, paths in report, or unsafe browser flags.
set -Eeuo pipefail
binary="${1:-}"
outfile="${2:-}"
test -n "$binary" && test -x "$binary" && test -n "$outfile" || exit 64
command -v timeout >/dev/null
command -v prlimit >/dev/null
scratch="$(mktemp -d)"
trap 'rm -rf "$scratch"' EXIT
printf 'virtual_as_mib,status\n' > "$outfile"
# MiB ceilings from 512MiB to 2TiB. These constrain virtual reservations,
# not physical RAM. A 2TiB process limit does not allocate 2TiB of memory.
for mib in unlimited 512 1024 2048 4096 8192 16384 32768 65536 131072 262144 524288 1048576 2097152; do
  set +e
  if test "$mib" = unlimited; then
    (ulimit -c 0; timeout -k 1s 8s "$binary" -e 'print(2+2)' >"$scratch/out" 2>"$scratch/err")
    status=$?
  else
    bytes=$((mib * 1048576))
    (ulimit -c 0; timeout -k 1s 8s prlimit --as="$bytes:$bytes" -- \
      "$binary" -e 'print(2+2)' >"$scratch/out" 2>"$scratch/err")
    status=$?
  fi
  set -e
  case "$status" in
    0)
      if test "$(cat "$scratch/out")" = 4; then result=passed; else result=unexpected_output; fi
      ;;
    124) result=timeout ;;
    133) result=sigtrap ;;
    134) result=sigabrt ;;
    137) result=killed ;;
    *) result=failed ;;
  esac
  printf '%s,%s\n' "$mib" "$result" >> "$outfile"
done
test "$(wc -l < "$outfile")" -eq 15
grep -Eq '^unlimited,(passed|unexpected_output|timeout|sigtrap|sigabrt|killed|failed)$' "$outfile"
echo 'Recorded V8 d8 unrestricted baseline and 13 fixed virtual-address ceilings.'
