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
    hits = {"/": 0, "/fixture.css": 0, "/fixture.js": 0}
    requests_total = 0
    assets = {
        "/": (b"text/html", b"<html><body>MCP</body></html>"),
        "/fixture.css": (b"text/css", b"body { background-color: rgb(0,160,80); }\n"),
        "/fixture.js": (b"application/javascript", b"/* data-ready */ document.body.dataset.ready='1';\n"),
    }

    def do_GET(self):
        Handler.requests_total += 1
        if self.path not in Handler.assets:
            self.send_error(404)
            return
        Handler.hits[self.path] += 1
        mime, data = Handler.assets[self.path]
        self.send_response(200)
        self.send_header("Content-Type", mime.decode("ascii"))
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
/bin/netprobe
echo "GUEST_C_NETPROBE_EXIT_$?"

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
    client = Path(__file__).with_name("lowva-qemu-guestfwd-client.c")
    subprocess.run(["cc", "-static", "-O2", "-Wall", "-Wextra", "-Werror",
                    str(client), "-o", str(BOOT / "bin/netprobe")], check=True)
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
    report = {"research_only": True, "forward_method": "cmd_per_connection_fixed_localhost",
              "outbound_internet_requested": False,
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
        # A plain ...-tcp:host:port is a single chardev opened once during
        # QEMU lifetime; subsequent guest TCP connections are lost. The
        # documented ...-cmd:<fixed helper> spawns once PER guest connection.
        helper_source = Path(__file__).with_name("lowva-qemu-host-guestfwd-relay.c")
        helper = ROOT / "host-loopback-relay"
        subprocess.run(["cc", "-static", "-O2", "-Wall", "-Wextra", "-Werror",
                        str(helper_source), "-o", str(helper)], check=True)
        helper.chmod(0o700)
        forward = ("user,id=n0,restrict=" + restrict + ",ipv6=off,"
                   "guestfwd=tcp:10.0.2.100:8080-cmd:" + str(helper))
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
        env = dict(os.environ)
        env["QEMU_GUESTFWD_HOST_PORT"] = str(port)
        p = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                           text=True, errors="replace", timeout=80, env=env)
        console = p.stdout[-50000:]
        rss = re.search(r"Maximum resident set size \(kbytes\):\s*(\d+)", p.stderr)
        markers = ("GUEST_RELAY_BOOTED", "GUEST_NET_DEVICE_READY",
                   "GUEST_C_HTML_HTTP_PASS", "GUEST_C_CSS_HTTP_PASS",
                   "GUEST_C_JS_HTTP_PASS", "GUEST_C_THREE_SEQUENTIAL_REQUESTS_OK",
                   "GUEST_C_NON_FORWARDED_BLOCKED", "GUEST_C_NETWORK_PROBE_DONE",
                   "GUEST_RELAY_TESTS_DONE")
        client_match = re.search(r"GUEST_C_NETPROBE_EXIT_(\d+)", console)
        report.update({"guest_events": [x for x in markers if x in console],
                       "default_route_added": "GUEST_DEFAULT_ROUTE_ADDED" in console,
                       "client_probe_exit": int(client_match.group(1)) if client_match else None,
                       "host_http_requests_total": Handler.requests_total,
                       "forbidden_rule_reached": "GUEST_C_NON_FORWARDED_CONNECTED_UNEXPECTEDLY" in console,
                       "tcp_connect_error": "GUEST_C_ALLOWED_CONNECT_FAILED" in console,
                       "tcp_http_error": "GUEST_C_ALLOWED_HTTP_FAILED" in console,
                       "allowed_local_hits": dict(Handler.hits),
                       "guest_exit_code": p.returncode,
                       "host_peak_rss_kib": int(rss.group(1)) if rss else None,
                       "elapsed_seconds": round(time.monotonic()-started, 2),
                       "guest_initrd_bytes": initrd.stat().st_size})
        report["success"] = (all(x in console for x in markers)
                             and not report["forbidden_rule_reached"]
                             and all(Handler.hits.get(k, 0) == 1
                                     for k in Handler.assets)
                             and Handler.requests_total == 3 and p.returncode == 0)
        print("qemu_restricted_guestfwd restrict=%s success=%s guest_markers=%s allowed_hits=%s host_total=%d route=%s c_probe_exit=%s tcp_connect_error=%s "
              "denied=%s rss_kib=%s exit=%d" %
              (restrict, report["success"], ",".join(report["guest_events"]),
               Handler.hits, Handler.requests_total, report["default_route_added"],
               report["client_probe_exit"], report["tcp_connect_error"],
               not report["forbidden_rule_reached"],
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
