#!/usr/bin/env python3
"""Prove actual screenshot bytes traverse a restricted bundled QEMU guestfwd.

Only fixed synthetic HTML/CSS/JS served from loopback. Guest has no DNS or
general outbound network. Neither real WordPress content nor preview tokens
are sent to this smoke test or written to Actions artifacts.
"""
import base64
import http.server
import importlib.util
import os
from pathlib import Path
import re
import resource
import subprocess
import sys
import tempfile
import threading

ROOT = Path(__file__).resolve().parents[1]
DIST = Path(sys.argv[1]) / "browser/qemu-chromium159"
ASSETS = {
    "/": ("text/html", b'<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="/fixture.css"><body>MCP<script src="/fixture.js"></script>'),
    "/fixture.css": ("text/css", b"body{background:#d30000;color:white}"),
    "/fixture.js": ("application/javascript", b"document.body.style.backgroundColor='#00a050';document.body.dataset.ready='1';"),
}
HITS = {name: 0 for name in ASSETS}

class RestrictedFixture(http.server.BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def do_GET(self):
        if self.path not in ASSETS:
            self.send_error(403)
            return
        HITS[self.path] += 1
        mime, data = ASSETS[self.path]
        self.send_response(200)
        self.send_header("Content-Type", mime)
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        self.send_header("Connection", "close")
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, fmt, *args):
        return

def limit_host():
    resource.setrlimit(resource.RLIMIT_AS, (2147483648, 2147483648))
    resource.setrlimit(resource.RLIMIT_STACK, (2097152, 2097152))

def run():
    for path in ("qemu/run-qemu", "host-loopback-relay", "guest-root.qcow2",
                 "guest-vmlinuz", "guest-small.cpio.gz"):
        if not (DIST / path).is_file():
            raise RuntimeError("qemu_capture_distribution_missing")
    server = http.server.ThreadingHTTPServer(("127.0.0.1", 0), RestrictedFixture)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    env = dict(os.environ, QEMU_GUESTFWD_HOST_PORT=str(server.server_address[1]))
    cmd = [
        str(DIST / "qemu/run-qemu"), "-machine", "microvm",
        "-accel", "tcg,thread=single,tb-size=128", "-cpu", "max",
        "-smp", "1", "-m", "896M", "-nodefaults",
        "-netdev", "user,id=n0,restrict=on,ipv6=off,guestfwd=tcp:10.0.2.100:8080-cmd:" + str(DIST / "host-loopback-relay"),
        "-device", "virtio-net-device,netdev=n0",
        "-display", "none", "-serial", "stdio", "-monitor", "none",
        "-no-reboot", "-snapshot",
        "-drive", "if=none,id=rootdisk,format=qcow2,cache=writeback,file=" + str(DIST / "guest-root.qcow2"),
        "-device", "virtio-blk-device,drive=rootdisk",
        "-kernel", str(DIST / "guest-vmlinuz"),
        "-initrd", str(DIST / "guest-small.cpio.gz"),
        "-append", "console=ttyS0,115200 rdinit=/init loglevel=4 panic=5 mcp_capture=1 mcp_width=390 mcp_height=360",
    ]
    try:
        try:
            completed = subprocess.run(
                cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                timeout=155, env=env, preexec_fn=limit_host,
            )
        except subprocess.TimeoutExpired as e:
            raise RuntimeError("qemu_capture_timeout") from e
    finally:
        server.shutdown()
        server.server_close()
        thread.join(timeout=2)
    if completed.returncode != 0:
        raise RuntimeError("qemu_capture_guest_exit_nonzero")
    data = completed.stdout
    if b"GUEST_CAPTURE_NETWORK_READY" not in data or b"GUEST_CAPTURE_EXIT=0" not in data or b"GUEST_CAPTURE_DONE" not in data:
        raise RuntimeError("qemu_capture_guest_missing_markers")
    proof = re.search(rb"MCP_CAPTURE_PNG_BEGIN\s+([A-Za-z0-9+/\r\n=]+?)MCP_CAPTURE_PNG_END", data)
    if not proof or len(proof.group(1)) > 36700160:
        raise RuntimeError("qemu_capture_png_missing_or_unbounded")
    pixels = base64.b64decode(proof.group(1), validate=False)
    if len(pixels) < 33 or len(pixels) > 26214400 or pixels[:8] != b"\x89PNG\r\n\x1a\n":
        raise RuntimeError("qemu_capture_png_invalid")
    if min(HITS.values()) < 1:
        raise RuntimeError("qemu_capture_css_js_not_relayed")
    pixel_script = ROOT / "scripts/lowva-qemu-chromium159.py"
    spec = importlib.util.spec_from_file_location("qemu_pixel", str(pixel_script))
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    with tempfile.TemporaryDirectory(prefix="qemu-capture-") as work:
        path = Path(work) / "fixture.png"
        path.write_bytes(pixels)
        proof = module.validate_png_js_pixel(path)
    if not proof["js_pixel_proof_pass"]:
        raise RuntimeError("qemu_capture_js_green_pixel_failed")
    print("QEMU_CAPTURE_REAL_PNG_PASS limited_host_as_mib=2048 width=390 height=360 "
          "css_hits=%d js_hits=%d png_bytes=%d center_rgb=%s" %
          (HITS["/fixture.css"], HITS["/fixture.js"], len(pixels), proof["center_pixel_rgb"]))

if __name__ == "__main__":
    run()
