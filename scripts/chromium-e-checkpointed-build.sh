#!/usr/bin/env bash
# Research-only Chromium 159 E: resume a complete Ninja object tree across FREE runners.
# E intentionally weakens V8/allocator defenses. NEVER distribute to WordPress.
set -Eeuo pipefail

pin='feb46ee808abee961e9321277b70b55697d3f8ad'
name='mcp-low-va-E'
archive='chromium159-E-ninja-checkpoint.tar.zst'

pack() {
  local src="$1" output="$2" bytes
  test -s "$src/out/$name/build.ninja"
  tar -C "$src/out" -cf - "$name" | zstd -q -T2 -6 -o "$output"
  bytes="$(stat -c '%s' "$output")"
  printf 'compressed_checkpoint_bytes=%s\n' "$bytes"
  if test "$bytes" -gt 7516192768; then
    echo 'E checkpoint exceeds 7 GiB cache budget; refuse incomplete state' >&2
    return 66
  fi
  sha256sum "$output" | cut -d' ' -f1 > "$output.sha256"
}

unpack() {
  local src="$1" input="$2"
  test -s "$input" && test -s "$input.sha256"
  printf '%s  %s\n' "$(cat "$input.sha256")" "$input" | sha256sum -c --status || return 65
  mkdir -p "$src/out"
  zstd -d -q -c "$input" | tar --no-same-owner -C "$src/out" -xf - || return 65
  test -s "$src/out/$name/build.ninja"
}

if test "$1" = '--self-test'; then
  command -v zstd >/dev/null
  d="$(mktemp -d)"
  trap 'rm -rf "$d"' EXIT
  mkdir -p "$d/a/out/$name/gen" "$d/b/out"
  printf 'fake ninja\n' > "$d/a/out/$name/build.ninja"
  printf 'checkpoint content\n' > "$d/a/out/$name/gen/partial.o"
  pack "$d/a" "$d/checkpoint.tar.zst" >/dev/null
  unpack "$d/b" "$d/checkpoint.tar.zst"
  cmp "$d/a/out/$name/gen/partial.o" "$d/b/out/$name/gen/partial.o"
  printf 'tampered' >> "$d/checkpoint.tar.zst"
  if unpack "$d/b" "$d/checkpoint.tar.zst" 2>/dev/null; then exit 67; fi
  echo 'chromium_E_full_ninja_checkpoint_self_test=passed'
  exit 0
fi

stage="$1"
budget="$2"
case "$stage:$budget" in
  1:210|2:210|3:245) ;;
  *) echo 'Invalid E stage/budget' >&2; exit 64 ;;
esac
command -v zstd >/dev/null
mkdir -p "$RUNNER_TEMP/chromium159" "$RUNNER_TEMP/checkpoint-log"
status="$RUNNER_TEMP/checkpoint-log/E-stage-$stage.txt"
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

# Reapply ONLY the exact E source patch and GN options already validated in #124.
python3 "$GITHUB_WORKSPACE/scripts/chromium-compact-pa-patch.py" "$src"
bash "$GITHUB_WORKSPACE/scripts/chromium-low-va-combined-e-gn.sh" "$src"
bash "$GITHUB_WORKSPACE/scripts/chromium-depot-tools-bootstrap.sh" "$RUNNER_TEMP/depot_tools" --check-gn
out="out/$name"
gn gen "$out" --fail-on-unused-args
expected_args="$(sha256sum "$out/args.gn" | cut -d' ' -f1)"
echo "gn_args_sha256=$expected_args" >> "$status"

if test "$stage" != 1; then
  unpack "$src" "$RUNNER_TEMP/$archive"
  test "$(sha256sum "$out/args.gn" | cut -d' ' -f1)" = "$expected_args"
  # Identical pinned source and deterministic E patch on each disposable runner.
  # Normalize fresh checkout mtimes so already-compiled Ninja objects stay reusable.
  find "$src" -path "$src/out" -prune -o -type f -exec touch -m -d '2020-01-01 UTC' {} +
  rm -f "$RUNNER_TEMP/$archive" "$RUNNER_TEMP/$archive.sha256"
fi

export CCACHE_DIR="$RUNNER_TEMP/ccache-E"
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
  echo "chromium_E_stage_$stage=checkpointed" >> "$GITHUB_STEP_SUMMARY"
  cat "$status" >> "$GITHUB_STEP_SUMMARY"
  exit 0
fi

if test "$rc" -ne 0 || ! test -x "$out/headless_shell" || ! test -s "$out/icudtl.dat"; then
  echo 'E full browser has not finished by stage 3; do not claim screenshot success' >&2
  exit 68
fi
echo 'full_chromium_E=compiled' >> "$status"
bin="$src/$out/headless_shell"
bash "$GITHUB_WORKSPACE/scripts/chromium-low-va-matrix.sh" "$bin" \
  "$RUNNER_TEMP/checkpoint-log/rlimit-as-E.csv"
python3 "$GITHUB_WORKSPACE/scripts/chromium-e-offline-raster.py" "$bin" \
  "$RUNNER_TEMP/checkpoint-log/raster"
echo '### Chromium E experimental: isolated synthetic CSS/PNG/V8, NEVER distribute' >> "$GITHUB_STEP_SUMMARY"
cat "$status" "$RUNNER_TEMP/checkpoint-log/rlimit-as-E.csv" \
  "$RUNNER_TEMP/checkpoint-log/raster/results.csv" >> "$GITHUB_STEP_SUMMARY"
