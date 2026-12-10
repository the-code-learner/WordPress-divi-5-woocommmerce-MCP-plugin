#!/usr/bin/env bash
# Classify fixed V8 d8 JavaScript initialization under bounded RLIMIT_AS.
# No user-supplied JavaScript, URLs, paths in report, or unsafe browser flags.
set -Eeuo pipefail
binary="$1"
outfile="$2"
test -n "$binary" && test -x "$binary" && test -n "$outfile" || exit 64
command -v timeout >/dev/null
command -v prlimit >/dev/null
scratch="$(mktemp -d)"
trap 'rm -rf "$scratch"' EXIT
printf 'virtual_as_mib,status\n' > "$outfile"
for mib in 512 1024 2048 4096 8192 16384 32768 65536; do
  bytes=$((mib * 1048576))
  set +e
  (ulimit -c 0; timeout -k 1s 8s prlimit --as="$bytes:$bytes" -- \
    "$binary" -e 'print(2+2)' >"$scratch/out" 2>"$scratch/err")
  status=$?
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
test "$(wc -l < "$outfile")" -eq 9
echo 'Completed bounded d8 JavaScript initialization checks.'
