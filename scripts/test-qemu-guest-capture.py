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
    "/": ("text/html", b'<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="/fixture.css"><body>MCP<script src="/fixture.js"></script><img src="/pending.png" width="1" height="1" alt="">'),
    "/fixture.css": ("text/css", b"body{background:#d30000;color:white}"),
    "/fixture.js": ("application/javascript", b"document.body.style.backgroundColor='#00a050';document.body.dataset.ready='1';"),
    # Exercise an incomplete first-party image response. Legacy guestfwd
    # closes idle connections after a bounded interval, so this fixture only
    # tests real PNG/CSS/JS resilience to slow assets; it does NOT by itself
    # prove --timeout fired. The CLI switch is asserted below; the live
    # Hostinger workload is the actual forced-capture acceptance.
    "/pending.png": ("image/png", b"\x89PNG\r\n\x1a\n"),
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
        # Keep this image response indefinitely incomplete during normal
        # headless-shell timeout. It contains no secrets or external traffic.
        pending = self.path == "/pending.png"
        self.send_header("Content-Length", str(1048576 if pending else len(data)))
        self.send_header("Cache-Control", "no-store")
        self.send_header("Connection", "close")
        self.end_headers()
        self.wfile.write(data)
        self.wfile.flush()
        if pending:
            threading.Event().wait(100)

    def log_message(self, fmt, *args):
        return

def limit_host():
    resource.setrlimit(resource.RLIMIT_AS, (2147483648, 2147483648))
    resource.setrlimit(resource.RLIMIT_STACK, (2097152, 2097152))

def run():
    # The legacy helper's ~21-second idle bound is shorter than Chrome's
    # 60-second forced capture. Assert the shipped *capture* launcher actually
    # includes both flags. This is a source contract, not a proof of runtime
    # fallback; that needs the live many-asset Hostinger test.
    launcher_source = (ROOT / "scripts/lowva-qemu-chromium159.py").read_text()
    if '"--virtual-time-budget=5000","--timeout=60000"' not in launcher_source:
        raise RuntimeError("qemu_chromium_bounded_capture_flag_missing")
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
    if (b"GUEST_CAPTURE_NETWORK_READY" not in data or b"GUEST_CAPTURE_ROUTE_READY" not in data or
        b"GUEST_CAPTURE_BROWSER_STARTED" not in data or b"GUEST_CAPTURE_EXIT=0" not in data or
        b"GUEST_CAPTURE_ENCODING_EXIT=0" not in data or b"GUEST_CAPTURE_DONE" not in data):
        raise RuntimeError("qemu_capture_guest_missing_markers")
    # Never print raw guest console/screenshot content. Classify the wire
    # markers/length/charset only, including BusyBox failures or interleaved
    # serial text, to determine why a completed Chromium run has no PNG.
    start = data.find(b"MCP_CAPTURE_PNG_BEGIN")
    end = data.find(b"MCP_CAPTURE_PNG_END", start + 21) if start >= 0 else -1
    payload = data[start + 21:end] if start >= 0 and end > start else b""
    joined = b"".join(payload.split())
    valid_chars = frozenset(b"ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=")
    bad_chars = sum(c not in valid_chars for c in joined)
    if start < 0 or end < 0 or not joined or len(joined) > 36700160 or bad_chars:
        raise RuntimeError("qemu_capture_png_transport_invalid begin=%s end=%s payload_bytes=%d encoded_bytes=%d invalid_chars=%d console_bytes=%d" %
                           (start >= 0, end >= 0, len(payload), len(joined), bad_chars, len(data)))
    try:
        pixels = base64.b64decode(joined, validate=True)
    except (ValueError, base64.binascii.Error) as exc:
        raise RuntimeError("qemu_capture_base64_invalid bytes=%d" % len(joined)) from exc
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
    print("QEMU_CAPTURE_REAL_PNG_WITH_PENDING_ASSET_PASS limited_host_as_mib=2048 width=390 height=360 "
          "css_hits=%d js_hits=%d pending_hits=%d png_bytes=%d center_rgb=%s" %
          (HITS["/fixture.css"], HITS["/fixture.js"], HITS["/pending.png"], len(pixels), proof["center_pixel_rgb"]))

if __name__ == "__main__":
    run()
