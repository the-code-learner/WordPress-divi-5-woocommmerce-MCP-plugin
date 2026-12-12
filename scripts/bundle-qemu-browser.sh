#!/usr/bin/env bash
# Build the portable Chromium microvm entirely on a trusted GitHub runner.
# Browser, QEMU, kernel and tiny guest are shipped together; no Hostinger download.
set -Eeuo pipefail
ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
STAGE_DIR="$1"
test -n "$STAGE_DIR"
for tool in python3 qemu-img qemu-system-x86_64 busybox cpio mkfs.ext4 cc sudo; do
  command -v "$tool" >/dev/null || { echo "Missing QEMU packaging prerequisite: $tool" >&2; exit 1; }
done
: "${RUNNER_TEMP:?QEMU packaging is only enabled on a trusted CI runner}"
QEMU_BUILD="$RUNNER_TEMP/lowva-qemu-hostinger-build"
if test -e "$QEMU_BUILD"; then
  echo "Refusing pre-existing QEMU build path" >&2
  exit 1
fi
python3 "$ROOT_DIR/scripts/package-lowva-qemu-runtime.py" \
  "$QEMU_BUILD" "$RUNNER_TEMP/lowva-qemu-hostinger-package.json"
export CHROMIUM_QEMU_LAUNCHER="$QEMU_BUILD/run-qemu"
export CHROMIUM_QEMU_DISTRIBUTION_SMOKE=1
python3 "$ROOT_DIR/scripts/lowva-qemu-chromium159.py"
RESEARCH_ROOT="$RUNNER_TEMP/lowva-qemu-chromium159"
python3 - "$RESEARCH_ROOT/report/results.json" <<'PY'
import json,sys
report=json.load(open(sys.argv[1]))
rows=[r for r in report["results"] if r["host_rlimit_as_mib"]==2048]
if not rows or not all(r["full_acceptance_pass"] for r in rows):
    raise SystemExit("Cannot distribute QEMU runtime: 2-GiB real Chromium acceptance failed")
PY
OUT="$STAGE_DIR/browser/qemu-chromium159"
mkdir -p "$OUT"
cp -a "$QEMU_BUILD" "$OUT/qemu"
install -m 0644 "$RESEARCH_ROOT/guest-vmlinuz" "$OUT/guest-vmlinuz"
install -m 0644 "$RESEARCH_ROOT/guest-small.cpio.gz" "$OUT/guest-small.cpio.gz"
qemu-img convert -f raw -O qcow2 -c "$RESEARCH_ROOT/guest-root.ext4" "$OUT/guest-root.qcow2"
test -s "$OUT/guest-root.qcow2"
# Test the EXACT distributable compressed disk and private loader, not the
# research-only raw image, with the same flags as the on-host PHP probe.
CONSOLE="$RUNNER_TEMP/qemu-distribution-smoke-console.txt"
set +e
timeout 110 prlimit --as=2147483648:2147483648 --stack=2097152:2097152 -- "$OUT/qemu/run-qemu" \
  -machine microvm -accel tcg,thread=single,tb-size=128 \
  -cpu max -smp 1 -m 896M -nodefaults -nic none \
  -display none -serial stdio -monitor none -no-reboot -snapshot \
  -drive "if=none,id=rootdisk,format=qcow2,cache=writeback,file=$OUT/guest-root.qcow2" \
  -device virtio-blk-device,drive=rootdisk \
  -kernel "$OUT/guest-vmlinuz" -initrd "$OUT/guest-small.cpio.gz" \
  -append 'console=ttyS0,115200 rdinit=/init loglevel=6 panic=5' >"$CONSOLE" 2>&1
rc=$?
set -e
if test "$rc" -ne 0; then
  echo "Compressed QEMU distribution acceptance failed, exit=$rc" >&2
  exit 1
fi
for marker in GUEST_CHROME_BOOTED GUEST_CHROMIUM_VERSION_EXIT=0 \
  GUEST_CHROMIUM_RASTER_EXIT=0 GUEST_CHROMIUM_VALID_PNG \
  GUEST_CHROMIUM_JS_EXIT=0 GUEST_CHROMIUM_JS_DOM_PASS \
  GUEST_CHROMIUM_TESTS_DONE; do
  grep -Fq "$marker" "$CONSOLE" || { echo "Missing QEMU acceptance marker: $marker" >&2; exit 1; }
done
# No raw logs or content are uploaded. Require a small enough compressed image
# to fit update packages without forcing 1.5-GiB sparse image extraction.
size=$(stat -c '%s' "$OUT/guest-root.qcow2")
if (( size < 10485760 || size > 750000000 )); then
  echo "Compressed QEMU browser image is too large: $size" >&2
  exit 1
fi
echo "QEMU_CHROMIUM159_DISTRIBUTION_SMOKE_PASS qcow2_bytes=$size"
