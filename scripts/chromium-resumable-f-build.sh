#!/usr/bin/env bash
# Full Chromium F (V8 Lite) Ninja checkpoint across three free GitHub runners.
# Research-only. F deliberately matches A with the V8 heap sandbox disabled; NEVER run website pages or distribute to WordPress.
set -Eeuo pipefail
pin='feb46ee808abee961e9321277b70b55697d3f8ad'
name='mcp-complete-F'
archive='chromium159-F-ninja-checkpoint.tar.zst'

pack() {
  local src="$1" output="$2"
  test -s "$src/out/$name/build.ninja"
  tar -C "$src/out" -cf - "$name" | zstd -q -T2 -6 -o "$output"
  bytes="$(stat -c '%s' "$output")"
  printf 'compressed_checkpoint_bytes=%s\n' "$bytes"
  test "$bytes" -le 7516192768 || {
    echo 'Refusing checkpoint above 7 GiB included cache budget' >&2
    return 66
  }
  sha256sum "$output" | cut -d' ' -f1 > "$output.sha256"
}
unpack() {
  local src="$1" input="$2"
  test -s "$input" && test -s "$input.sha256"
  echo "$(cat "$input.sha256")  $input" | sha256sum -c --status || return 65
  mkdir -p "$src/out"
  zstd -d -q -c "$input" | tar --no-same-owner -C "$src/out" -xf - || return 65
  test -s "$src/out/$name/build.ninja"
}
if test "$1" = --self-test; then
  command -v zstd >/dev/null
  d="$(mktemp -d)"
  trap 'rm -rf "$d"' EXIT
  mkdir -p "$d/a/out/$name/gen" "$d/b/out"
  printf 'fake ninja\n' > "$d/a/out/$name/build.ninja"
  printf 'object-file\n' > "$d/a/out/$name/gen/partial.o"
  pack "$d/a" "$d/state.tar.zst" >/dev/null
  unpack "$d/b" "$d/state.tar.zst"
  cmp "$d/a/out/$name/gen/partial.o" "$d/b/out/$name/gen/partial.o"
  printf 'tamper' >> "$d/state.tar.zst"
  if unpack "$d/b" "$d/state.tar.zst" 2>/dev/null; then exit 67; fi
  echo 'chromium_A_full_ninja_checkpoint_self_test=passed'
  exit 0
fi
stage="$1"
budget="$2"
case "$stage:$budget" in 1:210|2:210|3:245) ;; *) echo 'Invalid stage or budget' >&2; exit 64 ;; esac
command -v zstd >/dev/null
mkdir -p "$RUNNER_TEMP/chromium159" "$RUNNER_TEMP/checkpoint-log"
status="$RUNNER_TEMP/checkpoint-log/F-stage-$stage.txt"
printf 'stage=%s\nchromium_commit=%s\n' "$stage" "$pin" > "$status"
cd "$RUNNER_TEMP/chromium159"
git clone --depth=1 https://chromium.googlesource.com/chromium/tools/depot_tools.git "$RUNNER_TEMP/depot_tools"
export DEPOT_TOOLS_UPDATE=0 GCLIENT_PY3=1
export PATH="$RUNNER_TEMP/depot_tools:$PATH"
"$RUNNER_TEMP/depot_tools/ensure_bootstrap"
gclient config --name src https://chromium.googlesource.com/chromium/src.git
gclient sync --no-history --nohooks --jobs 4 --revision "src@$pin"
src="$RUNNER_TEMP/chromium159/src"
test "$(git -C "$src" rev-parse HEAD)" = "$pin"
cd "$src"
sudo ./build/install-build-deps.sh --no-prompt
sudo apt-get update -qq
sudo apt-get install -y -qq ccache zstd
cd ..
gclient runhooks
cd "$src"
bash "$GITHUB_WORKSPACE/scripts/chromium-depot-tools-bootstrap.sh" "$RUNNER_TEMP/depot_tools" --check-gn
# F isolates Lite Mode while keeping the proven A baseline unchanged.
bash "$GITHUB_WORKSPACE/scripts/chromium-complete-artifact-gn.sh" A "$src"
mkdir -p out/mcp-complete-F
cp out/mcp-complete-A/args.gn out/mcp-complete-F/args.gn
printf '\nv8_enable_lite_mode = true\n' >> out/mcp-complete-F/args.gn
out="out/$name"
gn gen "$out" --fail-on-unused-args
expected_args="$(sha256sum "$out/args.gn" | cut -d' ' -f1)"

if test "$stage" != 1; then
  unpack "$src" "$RUNNER_TEMP/$archive"
  test "$(sha256sum "$out/args.gn" | cut -d' ' -f1)" = "$expected_args"
  # Only safe because source commit is byte-identical across runners:
  # make all fresh source mtimes older than preserved compiled objects.
  find "$src" -path "$src/out" -prune -o -type f -exec touch -m -d '2020-01-01 UTC' {} +
  rm -f "$RUNNER_TEMP/$archive" "$RUNNER_TEMP/$archive.sha256"
fi
export CCACHE_DIR="$RUNNER_TEMP/ccache-F"
export CCACHE_COMPRESS=true CCACHE_MAXSIZE=300M CCACHE_COMPILERCHECK=content
ccache --max-size 300M
workers="$(nproc)"
test "$workers" -le 4 || workers=4
ram="$(awk '/MemTotal:/ {printf "%d",$2/1024}' /proc/meminfo)"
test "$ram" -ge 12000 || workers=2
echo "workers=$workers" >> "$status"
ulimit -c 0
set +e
timeout -s INT -k 90s "$budget"m autoninja -j "$workers" -C "$out" headless_shell
rc=$?
set -e
echo "build_exit=$rc" >> "$status"
case "$rc" in 0|124) ;; *) exit "$rc" ;; esac
if test "$stage" != 3; then
  pack "$src" "$RUNNER_TEMP/$archive" | tee -a "$status"
  echo "stage_$stage=checkpointed" >> "$GITHUB_STEP_SUMMARY"
  cat "$status" >> "$GITHUB_STEP_SUMMARY"
  exit 0
fi
test "$rc" -eq 0 && test -x "$out/headless_shell" && test -s "$out/icudtl.dat" || {
  echo 'Full Chromium did not complete within three stages' >&2; exit 68;
}
bash "$GITHUB_WORKSPACE/scripts/chromium-low-va-matrix.sh" "$src/$out/headless_shell" \
  "$RUNNER_TEMP/checkpoint-log/rlimit-as-F.csv"
python3 "$GITHUB_WORKSPACE/scripts/chromium-complete-artifact-package.py" \
  --variant F --src "$src" --destination "$RUNNER_TEMP/checkpoint-log/package-work" \
  > "$RUNNER_TEMP/checkpoint-log/package-F.txt"
(cd "$RUNNER_TEMP/checkpoint-log/package-work" && sha256sum --check chromium159-F-complete-runtime.tar.gz.sha256)
echo 'full_binary_archived=passed' >> "$GITHUB_STEP_SUMMARY"
cat "$status" >> "$GITHUB_STEP_SUMMARY"
cat "$RUNNER_TEMP/checkpoint-log/rlimit-as-F.csv" >> "$GITHUB_STEP_SUMMARY"
