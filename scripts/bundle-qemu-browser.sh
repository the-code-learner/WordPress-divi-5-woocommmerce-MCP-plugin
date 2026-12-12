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
# The two-GiB acceptance must have at least one genuine success (real
# Chromium version, raster, JavaScript pixel, and QEMU exit 0). Transient
# runner SIGABRT/timeout attempts never count as a successful boot.
if not rows or not any(r["full_acceptance_pass"] for r in rows):
    raise SystemExit("Cannot distribute QEMU runtime: no 2-GiB Chromium acceptance passed")
print("QEMU_CHROMIUM159_RAW_ACCEPTANCE_PASS samples=%d green=%d" %
      (len(rows), sum(bool(r["full_acceptance_pass"]) for r in rows)))
PY
OUT="$STAGE_DIR/browser/qemu-chromium159"
mkdir -p "$OUT"
cp -a "$QEMU_BUILD" "$OUT/qemu"
install -m 0644 "$RESEARCH_ROOT/guest-vmlinuz" "$OUT/guest-vmlinuz"
install -m 0644 "$RESEARCH_ROOT/guest-small.cpio.gz" "$OUT/guest-small.cpio.gz"
qemu-img convert -f raw -O qcow2 -c "$RESEARCH_ROOT/guest-root.ext4" "$OUT/guest-root.qcow2"
test -s "$OUT/guest-root.qcow2"
# A tiny fixed native helper distinguishes host syscall/thread restrictions
# from QEMU-specific CPU, TCG, machine and disk initialization failures.
# It creates one thread, no sockets, no external traffic, no host file writes.
cc -static -pthread -O2 -Wall -Wextra -Werror \
  "$ROOT_DIR/scripts/qemu-host-capability-probe.c" -o "$OUT/host-capabilities"
chmod 0755 "$OUT/host-capabilities"
CAP_RESULT="$RUNNER_TEMP/qemu-host-capability-smoke.txt"
"$OUT/host-capabilities" >"$CAP_RESULT"
for flag in pthread eventfd epoll timerfd mmap16m; do
  grep -Fqx "$flag=ok" "$CAP_RESULT" || {
    echo "Missing native host syscall probe acceptance: $flag" >&2
    exit 1
  }
done
grep -Eq '^membarrier=(ok|eagain|eperm|enomem|enosys|fd_limit|other)
# Test the EXACT distributable compressed disk and private loader, not the
# research-only raw image, with the same flags as the on-host PHP probe.
CONSOLE="$RUNNER_TEMP/qemu-distribution-smoke-console.txt"
# Shared runners occasionally fail to create another QEMU/GLib thread after
# the first real Chromium raster test (SIGABRT 134), or become CPU-starved and
# hit the watchdog (124). Verify actual guest completion each time; retry only
# those transient failures, never pass a VM that did not exit successfully.
# The same packaged QCOW2, kernel, launcher and strict 2GiB VA cap are used.
markers=(
  GUEST_CHROME_BOOTED GUEST_CHROMIUM_VERSION_EXIT=0
  GUEST_CHROMIUM_RASTER_EXIT=0 GUEST_CHROMIUM_VALID_PNG
  GUEST_CHROMIUM_JS_EXIT=0 GUEST_CHROMIUM_JS_DOM_PASS
  GUEST_CHROMIUM_TESTS_DONE
)
accepted=0
for attempt in 1 2 3; do
  set +e
  timeout --signal=TERM --kill-after=8s 180s \
    prlimit --as=2147483648:2147483648 --stack=2097152:2097152 -- \
    "$OUT/qemu/run-qemu" \
      -machine microvm -accel tcg,thread=single,tb-size=128 \
      -cpu max -smp 1 -m 896M -nodefaults -nic none \
      -display none -serial stdio -monitor none -no-reboot -snapshot \
      -drive "if=none,id=rootdisk,format=qcow2,cache=writeback,file=$OUT/guest-root.qcow2" \
      -device virtio-blk-device,drive=rootdisk \
      -kernel "$OUT/guest-vmlinuz" -initrd "$OUT/guest-small.cpio.gz" \
      -append 'console=ttyS0,115200 rdinit=/init loglevel=6 panic=5' >"$CONSOLE" 2>&1
  rc=$?
  set -e
  marker_count=0
  for marker in "${markers[@]}"; do
    if grep -Fq "$marker" "$CONSOLE"; then
      marker_count=$((marker_count + 1))
    fi
  done
  if [[ "$rc" -eq 0 && "$marker_count" -eq "${#markers[@]}" ]]; then
    echo "QEMU_CHROMIUM159_DISTRIBUTION_SMOKE_PASS attempt=$attempt markers=$marker_count"
    accepted=1
    break
  fi
  if grep -Eq 'qemu_thread_create|pthread_create|Resource temporarily unavailable' "$CONSOLE"; then
    failure_class="host_thread_creation"
  elif [[ "$rc" -eq 124 ]]; then
    failure_class="watchdog_timeout"
  elif [[ "$rc" -eq 134 ]]; then
    failure_class="host_sigabrt"
  else
    failure_class="guest_or_qemu_error"
  fi
  echo "QEMU_CHROMIUM159_DISTRIBUTION_RETRY attempt=$attempt exit=$rc marker_count=$marker_count failure_class=$failure_class" >&2
  # A non-transient failure is never hidden by a subsequent green run.
  if [[ "$attempt" -eq 3 || ( "$rc" -ne 124 && "$rc" -ne 134 ) ]]; then
    break
  fi
  sleep $((attempt * 4))
done
if [[ "$accepted" -ne 1 ]]; then
  echo "Compressed QEMU distribution acceptance failed after bounded real-browser verification" >&2
  exit 1
fi
# Raw guest console is never printed or uploaded (privacy and address safety).
rm -f -- "$CONSOLE"
# No raw logs or content are uploaded. Require a small enough compressed image
# to fit update packages without forcing 1.5-GiB sparse image extraction.
size=$(stat -c '%s' "$OUT/guest-root.qcow2")
if (( size < 10485760 || size > 750000000 )); then
  echo "Compressed QEMU browser image is too large: $size" >&2
  exit 1
fi
echo "QEMU_CHROMIUM159_DISTRIBUTION_SMOKE_PASS qcow2_bytes=$size"
 "$CAP_RESULT"
grep -Eq '^membarrier_global=(supported|not_supported)
# Test the EXACT distributable compressed disk and private loader, not the
# research-only raw image, with the same flags as the on-host PHP probe.
CONSOLE="$RUNNER_TEMP/qemu-distribution-smoke-console.txt"
# Shared runners occasionally fail to create another QEMU/GLib thread after
# the first real Chromium raster test (SIGABRT 134), or become CPU-starved and
# hit the watchdog (124). Verify actual guest completion each time; retry only
# those transient failures, never pass a VM that did not exit successfully.
# The same packaged QCOW2, kernel, launcher and strict 2GiB VA cap are used.
markers=(
  GUEST_CHROME_BOOTED GUEST_CHROMIUM_VERSION_EXIT=0
  GUEST_CHROMIUM_RASTER_EXIT=0 GUEST_CHROMIUM_VALID_PNG
  GUEST_CHROMIUM_JS_EXIT=0 GUEST_CHROMIUM_JS_DOM_PASS
  GUEST_CHROMIUM_TESTS_DONE
)
accepted=0
for attempt in 1 2 3; do
  set +e
  timeout --signal=TERM --kill-after=8s 180s \
    prlimit --as=2147483648:2147483648 --stack=2097152:2097152 -- \
    "$OUT/qemu/run-qemu" \
      -machine microvm -accel tcg,thread=single,tb-size=128 \
      -cpu max -smp 1 -m 896M -nodefaults -nic none \
      -display none -serial stdio -monitor none -no-reboot -snapshot \
      -drive "if=none,id=rootdisk,format=qcow2,cache=writeback,file=$OUT/guest-root.qcow2" \
      -device virtio-blk-device,drive=rootdisk \
      -kernel "$OUT/guest-vmlinuz" -initrd "$OUT/guest-small.cpio.gz" \
      -append 'console=ttyS0,115200 rdinit=/init loglevel=6 panic=5' >"$CONSOLE" 2>&1
  rc=$?
  set -e
  marker_count=0
  for marker in "${markers[@]}"; do
    if grep -Fq "$marker" "$CONSOLE"; then
      marker_count=$((marker_count + 1))
    fi
  done
  if [[ "$rc" -eq 0 && "$marker_count" -eq "${#markers[@]}" ]]; then
    echo "QEMU_CHROMIUM159_DISTRIBUTION_SMOKE_PASS attempt=$attempt markers=$marker_count"
    accepted=1
    break
  fi
  if grep -Eq 'qemu_thread_create|pthread_create|Resource temporarily unavailable' "$CONSOLE"; then
    failure_class="host_thread_creation"
  elif [[ "$rc" -eq 124 ]]; then
    failure_class="watchdog_timeout"
  elif [[ "$rc" -eq 134 ]]; then
    failure_class="host_sigabrt"
  else
    failure_class="guest_or_qemu_error"
  fi
  echo "QEMU_CHROMIUM159_DISTRIBUTION_RETRY attempt=$attempt exit=$rc marker_count=$marker_count failure_class=$failure_class" >&2
  # A non-transient failure is never hidden by a subsequent green run.
  if [[ "$attempt" -eq 3 || ( "$rc" -ne 124 && "$rc" -ne 134 ) ]]; then
    break
  fi
  sleep $((attempt * 4))
done
if [[ "$accepted" -ne 1 ]]; then
  echo "Compressed QEMU distribution acceptance failed after bounded real-browser verification" >&2
  exit 1
fi
# Raw guest console is never printed or uploaded (privacy and address safety).
rm -f -- "$CONSOLE"
# No raw logs or content are uploaded. Require a small enough compressed image
# to fit update packages without forcing 1.5-GiB sparse image extraction.
size=$(stat -c '%s' "$OUT/guest-root.qcow2")
if (( size < 10485760 || size > 750000000 )); then
  echo "Compressed QEMU browser image is too large: $size" >&2
  exit 1
fi
echo "QEMU_CHROMIUM159_DISTRIBUTION_SMOKE_PASS qcow2_bytes=$size"
 "$CAP_RESULT"
grep -Eq '^membarrier_private=(supported|not_supported)
# Test the EXACT distributable compressed disk and private loader, not the
# research-only raw image, with the same flags as the on-host PHP probe.
CONSOLE="$RUNNER_TEMP/qemu-distribution-smoke-console.txt"
# Shared runners occasionally fail to create another QEMU/GLib thread after
# the first real Chromium raster test (SIGABRT 134), or become CPU-starved and
# hit the watchdog (124). Verify actual guest completion each time; retry only
# those transient failures, never pass a VM that did not exit successfully.
# The same packaged QCOW2, kernel, launcher and strict 2GiB VA cap are used.
markers=(
  GUEST_CHROME_BOOTED GUEST_CHROMIUM_VERSION_EXIT=0
  GUEST_CHROMIUM_RASTER_EXIT=0 GUEST_CHROMIUM_VALID_PNG
  GUEST_CHROMIUM_JS_EXIT=0 GUEST_CHROMIUM_JS_DOM_PASS
  GUEST_CHROMIUM_TESTS_DONE
)
accepted=0
for attempt in 1 2 3; do
  set +e
  timeout --signal=TERM --kill-after=8s 180s \
    prlimit --as=2147483648:2147483648 --stack=2097152:2097152 -- \
    "$OUT/qemu/run-qemu" \
      -machine microvm -accel tcg,thread=single,tb-size=128 \
      -cpu max -smp 1 -m 896M -nodefaults -nic none \
      -display none -serial stdio -monitor none -no-reboot -snapshot \
      -drive "if=none,id=rootdisk,format=qcow2,cache=writeback,file=$OUT/guest-root.qcow2" \
      -device virtio-blk-device,drive=rootdisk \
      -kernel "$OUT/guest-vmlinuz" -initrd "$OUT/guest-small.cpio.gz" \
      -append 'console=ttyS0,115200 rdinit=/init loglevel=6 panic=5' >"$CONSOLE" 2>&1
  rc=$?
  set -e
  marker_count=0
  for marker in "${markers[@]}"; do
    if grep -Fq "$marker" "$CONSOLE"; then
      marker_count=$((marker_count + 1))
    fi
  done
  if [[ "$rc" -eq 0 && "$marker_count" -eq "${#markers[@]}" ]]; then
    echo "QEMU_CHROMIUM159_DISTRIBUTION_SMOKE_PASS attempt=$attempt markers=$marker_count"
    accepted=1
    break
  fi
  if grep -Eq 'qemu_thread_create|pthread_create|Resource temporarily unavailable' "$CONSOLE"; then
    failure_class="host_thread_creation"
  elif [[ "$rc" -eq 124 ]]; then
    failure_class="watchdog_timeout"
  elif [[ "$rc" -eq 134 ]]; then
    failure_class="host_sigabrt"
  else
    failure_class="guest_or_qemu_error"
  fi
  echo "QEMU_CHROMIUM159_DISTRIBUTION_RETRY attempt=$attempt exit=$rc marker_count=$marker_count failure_class=$failure_class" >&2
  # A non-transient failure is never hidden by a subsequent green run.
  if [[ "$attempt" -eq 3 || ( "$rc" -ne 124 && "$rc" -ne 134 ) ]]; then
    break
  fi
  sleep $((attempt * 4))
done
if [[ "$accepted" -ne 1 ]]; then
  echo "Compressed QEMU distribution acceptance failed after bounded real-browser verification" >&2
  exit 1
fi
# Raw guest console is never printed or uploaded (privacy and address safety).
rm -f -- "$CONSOLE"
# No raw logs or content are uploaded. Require a small enough compressed image
# to fit update packages without forcing 1.5-GiB sparse image extraction.
size=$(stat -c '%s' "$OUT/guest-root.qcow2")
if (( size < 10485760 || size > 750000000 )); then
  echo "Compressed QEMU browser image is too large: $size" >&2
  exit 1
fi
echo "QEMU_CHROMIUM159_DISTRIBUTION_SMOKE_PASS qcow2_bytes=$size"
 "$CAP_RESULT"
rm -f -- "$CAP_RESULT"
# Test the EXACT distributable compressed disk and private loader, not the
# research-only raw image, with the same flags as the on-host PHP probe.
CONSOLE="$RUNNER_TEMP/qemu-distribution-smoke-console.txt"
# Shared runners occasionally fail to create another QEMU/GLib thread after
# the first real Chromium raster test (SIGABRT 134), or become CPU-starved and
# hit the watchdog (124). Verify actual guest completion each time; retry only
# those transient failures, never pass a VM that did not exit successfully.
# The same packaged QCOW2, kernel, launcher and strict 2GiB VA cap are used.
markers=(
  GUEST_CHROME_BOOTED GUEST_CHROMIUM_VERSION_EXIT=0
  GUEST_CHROMIUM_RASTER_EXIT=0 GUEST_CHROMIUM_VALID_PNG
  GUEST_CHROMIUM_JS_EXIT=0 GUEST_CHROMIUM_JS_DOM_PASS
  GUEST_CHROMIUM_TESTS_DONE
)
accepted=0
for attempt in 1 2 3; do
  set +e
  timeout --signal=TERM --kill-after=8s 180s \
    prlimit --as=2147483648:2147483648 --stack=2097152:2097152 -- \
    "$OUT/qemu/run-qemu" \
      -machine microvm -accel tcg,thread=single,tb-size=128 \
      -cpu max -smp 1 -m 896M -nodefaults -nic none \
      -display none -serial stdio -monitor none -no-reboot -snapshot \
      -drive "if=none,id=rootdisk,format=qcow2,cache=writeback,file=$OUT/guest-root.qcow2" \
      -device virtio-blk-device,drive=rootdisk \
      -kernel "$OUT/guest-vmlinuz" -initrd "$OUT/guest-small.cpio.gz" \
      -append 'console=ttyS0,115200 rdinit=/init loglevel=6 panic=5' >"$CONSOLE" 2>&1
  rc=$?
  set -e
  marker_count=0
  for marker in "${markers[@]}"; do
    if grep -Fq "$marker" "$CONSOLE"; then
      marker_count=$((marker_count + 1))
    fi
  done
  if [[ "$rc" -eq 0 && "$marker_count" -eq "${#markers[@]}" ]]; then
    echo "QEMU_CHROMIUM159_DISTRIBUTION_SMOKE_PASS attempt=$attempt markers=$marker_count"
    accepted=1
    break
  fi
  if grep -Eq 'qemu_thread_create|pthread_create|Resource temporarily unavailable' "$CONSOLE"; then
    failure_class="host_thread_creation"
  elif [[ "$rc" -eq 124 ]]; then
    failure_class="watchdog_timeout"
  elif [[ "$rc" -eq 134 ]]; then
    failure_class="host_sigabrt"
  else
    failure_class="guest_or_qemu_error"
  fi
  echo "QEMU_CHROMIUM159_DISTRIBUTION_RETRY attempt=$attempt exit=$rc marker_count=$marker_count failure_class=$failure_class" >&2
  # A non-transient failure is never hidden by a subsequent green run.
  if [[ "$attempt" -eq 3 || ( "$rc" -ne 124 && "$rc" -ne 134 ) ]]; then
    break
  fi
  sleep $((attempt * 4))
done
if [[ "$accepted" -ne 1 ]]; then
  echo "Compressed QEMU distribution acceptance failed after bounded real-browser verification" >&2
  exit 1
fi
# Raw guest console is never printed or uploaded (privacy and address safety).
rm -f -- "$CONSOLE"
# No raw logs or content are uploaded. Require a small enough compressed image
# to fit update packages without forcing 1.5-GiB sparse image extraction.
size=$(stat -c '%s' "$OUT/guest-root.qcow2")
if (( size < 10485760 || size > 750000000 )); then
  echo "Compressed QEMU browser image is too large: $size" >&2
  exit 1
fi
echo "QEMU_CHROMIUM159_DISTRIBUTION_SMOKE_PASS qcow2_bytes=$size"
