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
root, kernel = Path(sys.argv[1]), sys.argv[2]
report = {"experiment": "qemu_tcg_guest_native_32g_under_host_lowva",
          "browser_build": False, "browser_executed": False, "hostinger_test": False,
          "guest_ram_mib": 384, "limits": []}
for cap in (2048, 4096):
    cmd = ["timeout", "--signal=TERM", "150s", "/usr/bin/time", "-v",
           "prlimit", f"--as={cap*1048576}:{cap*1048576}", "--",
           "qemu-system-x86_64", "-machine", "pc", "-accel", "tcg,thread=single",
           "-cpu", "qemu64", "-smp", "1", "-m", "384M", "-nodefaults",
           "-nic", "none", "-display", "none", "-serial", "stdio",
           "-monitor", "none", "-no-reboot", "-kernel", kernel,
           "-initrd", str(root / "guest.cpio.gz"),
           "-append", "console=ttyS0,115200 rdinit=/init loglevel=3 panic=5"]
    p = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                       text=True, errors="replace", timeout=175)
    console = p.stdout[-100000:]
    diagnostic_lines = [x.strip() for x in p.stderr.splitlines()
                        if x.strip().startswith("qemu-system-x86_64:")]
    diagnostic = diagnostic_lines[-1][:400] if diagnostic_lines else "no_qemu_specific_stderr"
    diagnostic = diagnostic.replace(str(root), "[runner_temp]")
    diagnostic = re.sub(r"/(?:[A-Za-z0-9._+\-]+/){2,}[A-Za-z0-9._+\-]+", "[path]", diagnostic)
    # QEMU does not always prefix diagnostics with its executable name.
    # Preserve only sanitized, short stderr lines for ephemeral CI debugging.
    stderr_sample = " | ".join(x.strip() for x in p.stderr.splitlines()[:9])[:900]
    stderr_sample = stderr_sample.replace(str(root), "[runner_temp]")
    stderr_sample = re.sub(r"/(?:[A-Za-z0-9._+\-]+/){2,}[A-Za-z0-9._+\-]+", "[path]", stderr_sample)
    max_rss = re.search(r"Maximum resident set size \(kbytes\):\s*(\d+)", p.stderr)
    events = ["GUEST_INIT_STARTED", "GUEST_RESERVED_32_GIB",
              "GUEST_DISTANT_NATIVE_POINTERS_OK",
              "GUEST_EXECUTABLE_POINTER_OK",
              "GUEST_VA_PROBE_PASS", "GUEST_PROBE_EXIT_CODE=0"]
    missing = [v for v in events if v not in console]
    passed = not missing
    if not passed:
        print("qemu_guest_failure cap_mib=%d diagnostic=%s stderr_sample=%s" %
              (cap, diagnostic, stderr_sample))
    row = {"host_rlimit_as_mib": cap, "outcome": "passed" if passed else "failed",
           "qemu_failure_summary": diagnostic if not passed else None,
           "guest_events_seen": [v for v in events if v in console],
           "missing_event_classes": missing, "qemu_exit_code": p.returncode,
           "peak_host_rss_kib": int(max_rss.group(1)) if max_rss else None,
           "host_rss_within_cap": int(max_rss.group(1)) < cap*1024 if max_rss else None,
           "timeout": p.returncode == 124}
    print("qemu_guest_lowva cap_mib=%d outcome=%s native_32g=%s "
          "exec_pointer=%s maxrss_kib=%s exit=%d" %
          (cap, row["outcome"], "GUEST_RESERVED_32_GIB" in console,
           "GUEST_EXECUTABLE_POINTER_OK" in console, row["peak_host_rss_kib"],
           p.returncode))
    report["limits"].append(row)
out = root / "report"
out.mkdir(exist_ok=True)
(out / "results.json").write_text(json.dumps(report, indent=2, sort_keys=True) + "\n")
# A green diagnostic job can record a negative experiment; inspect results JSON.
PY
