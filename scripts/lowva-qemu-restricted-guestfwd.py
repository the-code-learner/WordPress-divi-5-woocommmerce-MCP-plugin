#!/usr/bin/env python3
"""Offline host-to-guest *allowlisted* asset relay using QEMU user guestfwd.
The guest cannot access the external Internet or any live WordPress site.
No user pages, credentials, or request URLs enter this experiment.
"""
import http.server
import json
import os
from pathlib import Path
import re
import shutil
import socketserver
import subprocess
import sys
import threading
import time

ROOT = Path(os.environ["RUNNER_TEMP"]) / "lowva-qemu-restricted-relay"
ROOT.mkdir(exist_ok=True, parents=True)
BOOT = ROOT / "boot"
REPORT = ROOT / "report" / "results.json"

class Handler(http.server.BaseHTTPRequestHandler):
    hits = 0

    requests_total = 0

    def do_GET(self):
        Handler.requests_total += 1
        if self.path != "/fixture.css":
            self.send_error(404)
            return
        Handler.hits += 1
        data = b"body { background-color: rgb(0,160,80); }\n"
        self.send_response(200)
        self.send_header("Content-Type", "text/css")
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, fmt, *args):
        return

INIT = """#!/bin/sh
exec </dev/console >/dev/console 2>&1
/bin/busybox mount -t proc proc /proc
/bin/busybox mount -t sysfs sysfs /sys
/bin/busybox mount -t devtmpfs devtmpfs /dev
echo GUEST_RELAY_BOOTED
/bin/busybox ifconfig eth0 10.0.2.15 netmask 255.255.255.0 up
if [ "$?" -ne 0 ]; then
  echo GUEST_VIRTIO_NETWORK_UNAVAILABLE
  /bin/busybox poweroff -f
  /bin/busybox sleep 2
fi
echo GUEST_NET_DEVICE_READY
/bin/busybox route add default gw 10.0.2.2
if [ "$?" -eq 0 ]; then
  echo GUEST_DEFAULT_ROUTE_ADDED
else
  echo GUEST_DEFAULT_ROUTE_FAILED
fi
/bin/busybox wget -T 8 -q -O /tmp/asset.css http://10.0.2.100:8080/fixture.css
rc=$?
echo "GUEST_ALLOWED_WGET_EXIT_$rc"
if [ "$rc" -eq 0 ] && /bin/busybox grep -Fq 'rgb(0,160,80)' /tmp/asset.css; then
  echo GUEST_ASSET_RELAY_OK
fi
# No guestfwd rule exists for this second local virtual IP. A successful
# connection would indicate unexpected guest reachability.
if /bin/busybox wget -T 3 -q -O /tmp/denied http://10.0.2.101:8080/fixture.css; then
  echo GUEST_NON_FORWARDED_UNEXPECTED_SUCCESS
else
  echo GUEST_NON_FORWARDED_BLOCKED
fi
echo GUEST_RELAY_TESTS_DONE
/bin/busybox poweroff -f
/bin/busybox sleep 2
"""

def prepare_initrd():
    for folder in ("bin", "dev", "proc", "sys", "tmp"):
        (BOOT / folder).mkdir(parents=True, exist_ok=True)
    b = Path(shutil.which("busybox"))
    shutil.copyfile(b, BOOT / "bin/busybox")
    (BOOT / "bin/busybox").chmod(0o755)
    (BOOT / "bin/sh").symlink_to("busybox")
    subprocess.run(["sudo", "mknod", "-m", "600", str(BOOT / "dev/console"),
                    "c", "5", "1"], check=True)
    init = BOOT / "init"
    init.write_text(INIT)
    init.chmod(0o755)
    dest = ROOT / "relay.cpio.gz"
    with dest.open("wb") as fd:
        proc = subprocess.Popen(
            ["bash", "-c", "find . -print0 | cpio --null -o -H newc 2>/dev/null | gzip -1"],
            cwd=BOOT, stdout=fd)
        if proc.wait(timeout=45):
            raise RuntimeError("guest_initrd_build_failed")
    if dest.stat().st_size > 8000000:
        raise RuntimeError("guest_initrd_oversized")
    return dest

def main():
    restrict = os.environ.get("QEMU_GUESTFWD_RESTRICT", "on")
    if restrict not in ("on", "off"):
        raise ValueError("invalid_diagnostic_network_mode")
    report = {"research_only": True, "outbound_internet_requested": False,
              "control_guest_egress_capable": restrict == "off",
              "visited_real_site": False, "guest_network_restricted": restrict == "on",
              "host_rlimit_as_mib": 2048, "success": False}
    REPORT.parent.mkdir(parents=True, exist_ok=True)
    server = None
    try:
        kernel = sorted(Path("/boot").glob("vmlinuz-*"))[-1]
        subprocess.run(["sudo", "install", "-m", "0644",
                        str(kernel), str(ROOT / "guest-vmlinuz")], check=True)
        initrd = prepare_initrd()
        server = http.server.ThreadingHTTPServer(("127.0.0.1", 0), Handler)
        port = server.server_address[1]
        t = threading.Thread(target=server.serve_forever, daemon=True)
        t.start()
        forward = ("user,id=n0,restrict=" + restrict + ",ipv6=off,"
                   "guestfwd=tcp:10.0.2.100:8080-tcp:127.0.0.1:%d" % port)
        cmd = ["timeout", "70s", "/usr/bin/time", "-v",
               "prlimit", "--as=2147483648:2147483648",
               "--stack=2097152:2097152", "--",
               "qemu-system-x86_64", "-machine", "microvm",
               "-accel", "tcg,thread=single,tb-size=16",
               "-cpu", "qemu64", "-smp", "1", "-m", "384M", "-nodefaults",
               "-netdev", forward, "-device", "virtio-net-device,netdev=n0",
               "-display", "none", "-serial", "stdio", "-monitor", "none",
               "-no-reboot", "-kernel", str(ROOT / "guest-vmlinuz"),
               "-initrd", str(initrd),
               "-append", "console=ttyS0,115200 rdinit=/init loglevel=3 panic=5"]
        started = time.monotonic()
        p = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                           text=True, errors="replace", timeout=80)
        console = p.stdout[-50000:]
        rss = re.search(r"Maximum resident set size \(kbytes\):\s*(\d+)", p.stderr)
        markers = ("GUEST_RELAY_BOOTED", "GUEST_NET_DEVICE_READY",
                   "GUEST_ASSET_RELAY_OK", "GUEST_NON_FORWARDED_BLOCKED",
                   "GUEST_RELAY_TESTS_DONE")
        wget_match = re.search(r"GUEST_ALLOWED_WGET_EXIT_(\d+)", console)
        report.update({"guest_events": [x for x in markers if x in console],
                       "default_route_added": "GUEST_DEFAULT_ROUTE_ADDED" in console,
                       "allowed_wget_exit": int(wget_match.group(1)) if wget_match else None,
                       "host_http_requests_total": Handler.requests_total,
                       "forbidden_rule_reached": "GUEST_NON_FORWARDED_UNEXPECTED_SUCCESS" in console,
                       "allowed_local_hits": Handler.hits,
                       "guest_exit_code": p.returncode,
                       "host_peak_rss_kib": int(rss.group(1)) if rss else None,
                       "elapsed_seconds": round(time.monotonic()-started, 2),
                       "guest_initrd_bytes": initrd.stat().st_size})
        report["success"] = (all(x in console for x in markers)
                             and not report["forbidden_rule_reached"]
                             and Handler.hits == 1 and p.returncode == 0)
        print("qemu_restricted_guestfwd restrict=%s success=%s guest_markers=%s allowed_hits=%d host_total=%d route=%s wget_exit=%s "
              "denied=%s rss_kib=%s exit=%d" %
              (restrict, report["success"], ",".join(report["guest_events"]),
               Handler.hits, Handler.requests_total, report["default_route_added"],
               report["allowed_wget_exit"], not report["forbidden_rule_reached"],
               report["host_peak_rss_kib"], p.returncode))
        if not report["success"]:
            raise RuntimeError("restricted_relay_acceptance_failed")
    except Exception as exc:
        report["error_class"] = type(exc).__name__
        report["error_stage"] = str(exc).split(":")[0][:100]
        raise
    finally:
        if server:
            server.shutdown()
            server.server_close()
        REPORT.write_text(json.dumps(report, sort_keys=True, indent=2) + "\n")

if __name__ == "__main__":
    sys.exit(main())
