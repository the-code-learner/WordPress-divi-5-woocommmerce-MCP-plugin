#!/usr/bin/env bash
# Offline disposable QEMU TCG system guest; never run/deploy on WordPress.
set -Eeuo pipefail
export DEBIAN_FRONTEND=noninteractive
root="${RUNNER_TEMP:-/tmp}/lowva-qemu-guest"
mkdir -p "$root"
sudo apt-get update -qq
sudo apt-get install -y --no-install-recommends \
  qemu-system-x86 linux-image-virtual busybox-static cpio >/dev/null
kernel="$(find /boot -maxdepth 1 -name 'vmlinuz-*' -type f | sort -V | tail -n 1)"
test -n "$kernel" && test -s "$kernel"
# Azure runner kernel images can be root-only (mode 0600). Make a private
# disposable readable copy, never alter system /boot permissions.
sudo install -m 0644 "$kernel" "$root/guest-vmlinuz"
kernel="$root/guest-vmlinuz"
cc -static -O2 -Wall -Wextra -Werror scripts/lowva-qemu-guest-virtual-space.c \
  -o "$root/va_probe"
prlimit --as=2147483648:2147483648 -- "$root/va_probe" --host-control \
  | tee "$root/native-control.txt"
grep -Fxq 'HOST_NATIVE_CONTROL_ENOMEM' "$root/native-control.txt"
mkdir -p "$root/guest-root"/{bin,dev,proc,sys,tmp}
cp "$root/va_probe" "$root/guest-root/bin/va_probe"
cp "$(command -v busybox)" "$root/guest-root/bin/busybox"
ln -s busybox "$root/guest-root/bin/sh"
sudo mknod -m 600 "$root/guest-root/dev/console" c 5 1
cat > "$root/guest-root/init" <<'INIT'
#!/bin/sh
exec </dev/console >/dev/console 2>&1
/bin/busybox mount -t proc proc /proc
echo GUEST_INIT_STARTED
/bin/va_probe
status=$?
echo "GUEST_PROBE_EXIT_CODE=$status"
/bin/busybox poweroff -f
/bin/busybox sleep 2
INIT
chmod +x "$root/guest-root/init"
(cd "$root/guest-root" && find . -print0 | cpio --null -o -H newc 2>/dev/null | gzip -1) > "$root/guest.cpio.gz"
python3 - "$root" "$kernel" <<'PY'
import json
from pathlib import Path
import re
import subprocess
import sys
import time

root, kernel = Path(sys.argv[1]), sys.argv[2]
report = {"experiment": "qemu_microvm_guest_32g_native_virtual_pointers",
          "browser_build": False, "browser_executed": False, "hostinger_test": False,
          "machine": "microvm", "tcg_tb_cache_mib": "varies", "tests": []}
# Repeat the proven 896-MiB guest with/without an empty sparse block
# device to isolate QEMU's disk-device virtual address overhead.
# Isolate TCG code-cache and x86 CPU-model address-space overhead
# while holding the sparse virtio disk, guest RAM and host cap constant.
# The previous A/B verified the default oversized TCG reservation
# causes low-VA failure. Find the largest practical *explicit* cache.
for cap, ram, disk_mib, cpu, tcg_mb in (
        (2048, 1280, 1536, "max", 16),
        (2048, 1280, 1536, "max", 64),
        (2048, 1280, 1536, "max", 128),
        (2048, 1280, 1536, "max", 256),
        (2048, 1024, 1536, "max", 256),
        (2048, 896, 1536, "max", 512)):
    cmd = ["timeout", "--signal=TERM", "30s", "/usr/bin/time", "-v",
           "prlimit", f"--as={cap*1048576}:{cap*1048576}", "--",
           "qemu-system-x86_64", "-machine", "microvm",
           "-accel", ("tcg,thread=single,tb-size=" + str(tcg_mb) if tcg_mb else "tcg,thread=single"),
           "-cpu", cpu, "-smp", "1", "-m", str(ram) + "M",
           "-nodefaults", "-nic", "none", "-display", "none",
           "-serial", "stdio", "-monitor", "none", "-no-reboot",
           "-kernel", kernel, "-initrd", str(root / "guest.cpio.gz"),
           "-append", "console=ttyS0,115200 rdinit=/init loglevel=3 panic=5"]
    if disk_mib:
        disk = root / ("dummy-%s.raw" % disk_mib)
        if not disk.exists():
            with disk.open("wb") as fd:
                fd.truncate(disk_mib * 1048576)
        cmd[cmd.index("-kernel"):cmd.index("-kernel")] = [
            "-drive", "if=none,id=rootdisk,format=raw,cache=writeback,file=" + str(disk),
            "-device", "virtio-blk-device,drive=rootdisk"]
    start = time.monotonic()
    p = subprocess.Popen(cmd, stdout=subprocess.PIPE,
                         stderr=subprocess.PIPE, text=True, errors="replace")
    vm_peak, rss_peak = 0, 0
    while p.poll() is None and time.monotonic() - start < 40:
        stack, seen = [p.pid], set()
        for _ in range(24):
            if not stack:
                break
            pid = stack.pop()
            if pid in seen:
                continue
            seen.add(pid)
            task = Path("/proc") / str(pid)
            try:
                comm = (task / "comm").read_text().strip()
                if comm.startswith("qemu-system"):
                    status = (task / "status").read_text()
                    vm = re.search(r"^VmPeak:\s*(\d+)\s*kB", status, re.M)
                    rss = re.search(r"^VmRSS:\s*(\d+)\s*kB", status, re.M)
                    if vm: vm_peak = max(vm_peak, int(vm.group(1)))
                    if rss: rss_peak = max(rss_peak, int(rss.group(1)))
                childtext = (task / "task" / str(pid) / "children").read_text()
                stack.extend(int(x) for x in childtext.split()[:16])
            except (OSError, ValueError):
                continue
        time.sleep(0.025)
    if p.poll() is None:
        p.kill()
    stdout, stderr = p.communicate(timeout=10)
    sec = round(time.monotonic() - start, 2)
    console = stdout[-50000:]
    events = ["GUEST_INIT_STARTED", "GUEST_RESERVED_32_GIB",
              "GUEST_DISTANT_NATIVE_POINTERS_OK",
              "GUEST_EXECUTABLE_POINTER_OK", "GUEST_VA_PROBE_PASS",
              "GUEST_PROBE_EXIT_CODE=0"]
    passed = all(x in console for x in events)
    m = re.search(r"Maximum resident set size \(kbytes\):\s*(\d+)", stderr)
    failures = [line.strip() for line in stderr.splitlines()
                if line.strip().startswith(("qemu-system-x86_64:", "qemu:"))]
    diagnostic = failures[-1][:200] if failures else "no_qemu_specific_stderr"
    diagnostic = diagnostic.replace(str(root), "[runner_temp]")
    row = {"host_rlimit_as_mib": cap, "guest_ram_mib": ram,
           "attached_sparse_disk_mib": disk_mib,
           "cpu_model": cpu, "tcg_tb_cache_mib": tcg_mb or "default",
           "guest_test_pass": passed, "elapsed_sec": sec,
           "sampled_host_vmpeak_kib": vm_peak or None,
           "sampled_host_rss_kib": rss_peak or None,
           "max_host_rss_kib": int(m.group(1)) if m else None,
           "qemu_exit": p.returncode,
           "diagnostic": None if passed else diagnostic,
           "guest_events": [x for x in events if x in console]}
    report["tests"].append(row)
    print("qemu_vmspace_tcg cap_mib=%d guest_ram_mib=%d disk_mib=%d cpu=%s tcg_mb=%s pass=%s "
          "host_vmpeak_kib=%s rss_kib=%s sec=%.2f qemu_exit=%d diagnostic=%s" %
          (cap, ram, disk_mib, cpu, row["tcg_tb_cache_mib"], passed,
           row["sampled_host_vmpeak_kib"], row["max_host_rss_kib"],
           sec, p.returncode, row["diagnostic"]))
out = root / "report"
out.mkdir(exist_ok=True)
(out / "results.json").write_text(json.dumps(report, indent=2, sort_keys=True) + "\n")
# A green research job means the matrix completed; see per-row pass flags.
PY
