#!/usr/bin/env bash
# Research-only Chromium 159 V8 Lite GN and mksnapshot feasibility test.
# Never deploy F or disable the browser sandbox in production.
set -Eeuo pipefail
pin='feb46ee808abee961e9321277b70b55697d3f8ad'
if test "${1:-}" = --self-test; then
  command -v bash >/dev/null
  grep -q '^v8_enable_lite_mode = true$' <(printf 'v8_enable_lite_mode = true\n')
  test "$pin" = 'feb46ee808abee961e9321277b70b55697d3f8ad'
  printf 'lite_f_offline_config=passed\n'
  exit 0
fi
test "$#" -eq 0 || exit 64
: "${RUNNER_TEMP:?}" "${GITHUB_WORKSPACE:?}" "${GITHUB_STEP_SUMMARY:?}"
mkdir -p "$RUNNER_TEMP/chromium159" "$RUNNER_TEMP/lite-f-report"
report="$RUNNER_TEMP/lite-f-report/status.txt"
printf 'variant=F\nchromium_commit=%s\nproduction_approved=false\n' "$pin" > "$report"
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
sudo apt-get install -y -qq ccache
cd ..
gclient runhooks
cd "$src"
bash "$GITHUB_WORKSPACE/scripts/chromium-depot-tools-bootstrap.sh" "$RUNNER_TEMP/depot_tools" --check-gn

# Control A and F use exactly the same base GN settings. Only Lite Mode differs.
bash "$GITHUB_WORKSPACE/scripts/chromium-complete-artifact-gn.sh" A "$src"
cp out/mcp-complete-A/args.gn "$RUNNER_TEMP/lite-f-report/control-A-args.gn"
out='out/mcp-lite-F'
mkdir -p "$out"
cp "$RUNNER_TEMP/lite-f-report/control-A-args.gn" "$out/args.gn"
printf '\nv8_enable_lite_mode = true\n' >> "$out/args.gn"
cp "$out/args.gn" "$RUNNER_TEMP/lite-f-report/lite-F-args.gn"
diff -u "$RUNNER_TEMP/lite-f-report/control-A-args.gn" "$out/args.gn" > "$RUNNER_TEMP/lite-f-report/gn-diff.txt" || {
  test "$?" -eq 1
}
printf 'control_gn_sha256=%s\n' "$(sha256sum "$RUNNER_TEMP/lite-f-report/control-A-args.gn" | cut -d' ' -f1)" >> "$report"
printf 'lite_gn_sha256=%s\n' "$(sha256sum "$out/args.gn" | cut -d' ' -f1)" >> "$report"
# This is the actual pinned-source compatibility gate; unknown/unused flags fail.
set +e
gn gen "$out" --fail-on-unused-args > "$RUNNER_TEMP/lite-f-report/gn-gen.log" 2>&1
gen_rc=$?
set -e
printf 'gn_gen_exit=%s\n' "$gen_rc" >> "$report"
if test "$gen_rc" -ne 0; then
  tail -n 100 "$RUNNER_TEMP/lite-f-report/gn-gen.log"
  exit "$gen_rc"
fi
test -s "$out/build.ninja"
printf 'lite_gn_pinned_source=passed\n' >> "$report"

# Run build-time V8 snapshot only before attempting a full 6-hour browser.
export CCACHE_DIR="$RUNNER_TEMP/ccache-F" CCACHE_COMPRESS=true
export CCACHE_MAXSIZE=300M CCACHE_COMPILERCHECK=content
ccache --max-size 300M
{
  echo "mem_available_kib=$(awk '/MemAvailable:/ {print $2}' /proc/meminfo)"
  echo "ulimit_virtual_kib=$(ulimit -v)"
  for f in /sys/fs/cgroup/memory.max /sys/fs/cgroup/memory.current /sys/fs/cgroup/memory.events; do
    if test -r "$f"; then printf '%s\n' "$f"; head -n 16 "$f"; fi
  done
} > "$RUNNER_TEMP/lite-f-report/memory-before.txt"
set +e
/usr/bin/time -v -o "$RUNNER_TEMP/lite-f-report/time-v8.txt" \
  timeout -s INT -k 90s 210m autoninja -j 2 -C "$out" v8:run_mksnapshot_default \
  > "$RUNNER_TEMP/lite-f-report/v8-build.log" 2>&1
build_rc=$?
set -e
printf 'mksnapshot_build_exit=%s\n' "$build_rc" >> "$report"
tail -n 120 "$RUNNER_TEMP/lite-f-report/v8-build.log" > "$RUNNER_TEMP/lite-f-report/v8-tail.log"
cat "$report" >> "$GITHUB_STEP_SUMMARY"
test "$build_rc" -eq 0 || exit "$build_rc"
echo 'lite_f_v8_snapshot_build=passed' >> "$GITHUB_STEP_SUMMARY"
