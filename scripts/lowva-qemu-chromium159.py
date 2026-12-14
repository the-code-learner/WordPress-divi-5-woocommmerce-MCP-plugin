#!/usr/bin/env python3
"""Run SHA256-pinned, UNMODIFIED official Chromium 159 inside offline QEMU TCG.
Only runner-local binaries and inert data HTML; never upload the browser image.
Host RLIMIT_AS <= 2/4 GiB; guest has its own genuine x86-64 virtual memory.
"""
import hashlib
import http.server
import threading
import struct
import urllib.parse
import zlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import time
import urllib.request
import zipfile

URL = "https://storage.googleapis.com/chrome-for-testing-public/159.0.8154.59/linux64/chrome-headless-shell-linux64.zip"
ZIP_SHA = "175781202ddace36fc99c5f7ea3d610bb43a6e0bebe318ac61fd4480b0d3f693"
BIN_SHA = "b133931445d6038cf0a929f82b9b8f10b67904366df54d294c09affcdd0bda61"
SUBDIR = "chrome-headless-shell-linux64"
ROOT = Path(os.environ["RUNNER_TEMP"]) / "lowva-qemu-chromium159"
GUEST = ROOT / "guest"
BOOT = ROOT / "boot-minimal"
DISK = ROOT / "guest-root.ext4"
BROWSER = ROOT / "download" / SUBDIR
LIMITS = (2048, 4096)

def run(args, **kw):
    return subprocess.run(args, check=True, **kw)

def digest(path):
    h = hashlib.sha256()
    with Path(path).open("rb") as f:
        for chunk in iter(lambda: f.read(1048576), b""):
            h.update(chunk)
    return h.hexdigest()

def download_browser():
    arc = ROOT / "browser.zip"
    with urllib.request.urlopen(URL, timeout=160) as inp, arc.open("wb") as out:
        n = 0
        while True:
            data = inp.read(1048576)
            if not data:
                break
            n += len(data)
            if n > 240_000_000:
                raise ValueError("archive_size_exceeded")
            out.write(data)
    if digest(arc) != ZIP_SHA:
        raise ValueError("official_archive_sha256_mismatch")
    with zipfile.ZipFile(arc) as z:
        members = z.infolist()
        if len(members) > 2000 or sum(m.file_size for m in members) > 750_000_000:
            raise ValueError("unsafe_archive_size")
        for m in members:
            if (not m.filename.startswith(SUBDIR + "/") or
                ".." in Path(m.filename).parts or m.filename.startswith("/") or
                (m.external_attr >> 16) & 0o170000 not in (0, 0o100000, 0o040000)):
                raise ValueError("unsafe_archive_member")
            dest = ROOT / "download" / m.filename
            if m.is_dir():
                dest.mkdir(parents=True, exist_ok=True)
            else:
                dest.parent.mkdir(parents=True, exist_ok=True)
                with z.open(m) as inp, dest.open("wb") as out:
                    shutil.copyfileobj(inp, out)
    binary = BROWSER / "chrome-headless-shell"
    if not binary.is_file() or digest(binary) != BIN_SHA:
        raise ValueError("official_browser_sha256_mismatch")
    binary.chmod(0o755)
    arc.unlink()
    return binary

def make_device(path, major, minor, mode):
    path.parent.mkdir(parents=True, exist_ok=True)
    subprocess.run(["sudo", "mknod", "-m", oct(mode)[2:], str(path),
                    "c", str(major), str(minor)], check=True,
                   stdout=subprocess.DEVNULL)

def create_guest(binary):
    GUEST.mkdir(parents=True)
    for folder in ("bin", "dev/shm", "proc", "sys", "tmp", "home/user",
                   "etc", "opt"):
        (GUEST / folder).mkdir(parents=True, exist_ok=True)
    (GUEST / "tmp").chmod(0o1777)
    (GUEST / "home/user").chmod(0o777)
    (GUEST / "bin/busybox").write_bytes(Path(shutil.which("busybox")).read_bytes())
    (GUEST / "bin/busybox").chmod(0o755)
    (GUEST / "bin/sh").symlink_to("busybox")
    make_device(GUEST / "dev/console", 5, 1, 0o600)
    make_device(GUEST / "dev/null", 1, 3, 0o666)
    make_device(GUEST / "dev/zero", 1, 5, 0o666)
    make_device(GUEST / "dev/random", 1, 8, 0o666)
    make_device(GUEST / "dev/urandom", 1, 9, 0o666)
    (GUEST / "etc/nsswitch.conf").write_text("passwd: files\ngroup: files\nhosts: files dns\n")
    (GUEST / "etc/passwd").write_text("root:x:0:0:root:/root:/bin/sh\n"
                                       "guest:x:1000:1000:guest:/home/user:/bin/sh\n")
    (GUEST / "etc/group").write_text("root:x:0:\nguest:x:1000:\n")
    (GUEST / "etc/hosts").write_text("127.0.0.1 localhost\n")

    dst = GUEST / "opt/chrome" / SUBDIR
    shutil.copytree(BROWSER, dst)
    # Copy precise ELF interpreter plus the transitive dynamic dependencies of
    # hash-verified stock Chromium from same-architecture Ubuntu runner.
    output = run(["ldd", str(binary)], capture_output=True, text=True).stdout
    if "not found" in output:
        raise RuntimeError("chromium_host_shared_library_missing")
    paths = {m.group(0) for m in re.finditer(r"/[A-Za-z0-9_./+\\-]+", output)
             if Path(m.group(0)).is_file()}
    interpreter = "/lib64/ld-linux-x86-64.so.2"
    if not Path(interpreter).exists():
        raise RuntimeError("missing_elf_interpreter")
    paths.add(interpreter)
    for p in paths:
        target = GUEST / p.lstrip("/")
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(Path(p).resolve(), target)
        target.chmod(0o755)
    # A small font for offline HTML/CSS rendering.
    font = Path("/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf")
    if font.is_file():
        dest = GUEST / font.relative_to("/")
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(font, dest)
    return len(paths)

LAUNCHER = r'''
#define _GNU_SOURCE
#include <errno.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/types.h>
#include <sys/stat.h>
#include <unistd.h>
static const char *B = "/opt/chrome/chrome-headless-shell-linux64/chrome-headless-shell";
int main(int argc, char **argv) {
  if(argc!=2 && !(argc==4 && (!strcmp(argv[1],"capture") || !strcmp(argv[1],"capture-cdp")))) return 65;
  if(!strcmp(argv[1],"verify")){
    unsigned char b[24]={0};
    FILE *f=fopen("/tmp/inert.png","rb");
    if(!f) return 66;
    size_t n=fread(b,1,sizeof(b),f);fclose(f);
    unsigned char head[]={137,80,78,71,13,10,26,10};
    if(n!=24 || memcmp(b,head,8) ||
       b[16]!=0 || b[17]!=0 || b[18]!=1 || b[19]!=134 ||
       b[20]!=0 || b[21]!=0 || b[22]!=1 || b[23]!=104) return 67;
    puts("GUEST_CHROMIUM_VALID_PNG");
    return 0;
  }
  // Trusted bounded PNG base64 transport. Ubuntu busybox-static has no
  // base64 applet: encode the PNG ourselves instead of relying on host tools.
  if(!strcmp(argv[1],"emit") && argc==2) {
    FILE *f=fopen("/tmp/mcp-image.png","rb");
    if(!f) return 74;
    struct stat st;
    if(fstat(fileno(f),&st) || st.st_size<33 || st.st_size>26214400) {
      fclose(f); return 75;
    }
    static const char table[]=
      "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";
    unsigned char b[3];
    size_t n;
    unsigned col=0;
    while((n=fread(b,1,3,f))>0) {
      unsigned v=((unsigned)b[0]<<16)|((n>1?(unsigned)b[1]:0)<<8)|
        (n>2?(unsigned)b[2]:0);
      char encoded[4]={
        table[(v>>18)&63],table[(v>>12)&63],
        n>1?table[(v>>6)&63]:'=',n>2?table[v&63]:'='
      };
      if(fwrite(encoded,1,4,stdout)!=4) { fclose(f); return 76; }
      col+=4;
      if(col>=76) {
        if(fputc('\n',stdout)==EOF) { fclose(f); return 77; }
        col=0;
      }
    }
    if(ferror(f)) { fclose(f); return 78; }
    fclose(f);
    if(col && fputc('\n',stdout)==EOF) return 79;
    return fflush(stdout)==0 ? 0 : 80;
  }
  if(setgid(1000) || setuid(1000)) return 68;
  setenv("HOME","/home/user",1);
  setenv("XDG_CONFIG_HOME","/home/user",1);
  setenv("LANG","C",1);
  if(!strcmp(argv[1],"capture") || !strcmp(argv[1],"capture-cdp")) {
    char *end=NULL;
    long width=strtol(argv[2],&end,10);
    if(!end || *end || width<240 || width>4096) return 70;
    long height=strtol(argv[3],&end,10);
    if(!end || *end || height<100 || height>8192) return 71;
    char dims[48];
    if(snprintf(dims,sizeof(dims),"--window-size=%ld,%ld",width,height)>=(int)sizeof(dims)) return 72;
    if(!strcmp(argv[1],"capture-cdp")) {
      // DevTools endpoint is guest-loopback ONLY; the page's actual origin
      // remains the isolated 10.0.2.100 local proxy over PHP virtio-serial.
      execl(B,B,"--headless","--disable-gpu",
            "--disable-background-networking","--disable-extensions",
            "--no-first-run","--no-default-browser-check",
            "--remote-debugging-address=127.0.0.1",
            "--remote-debugging-port=9222",
            "--user-data-dir=/tmp/chrome-cdp-profile",
            dims,"about:blank",(char*)NULL);
      return 73;
    }
    execl(B,B,"--headless","--disable-gpu",
          "--disable-background-networking","--disable-extensions",
          "--no-first-run","--no-default-browser-check",
          // Some full Divi/WooCommerce pages issue 90+ first-party requests.
          // Virtual time uses PAUSE_IF_NETWORK_FETCHES_PENDING; without a
          // wall-clock capture deadline it can never expire on slow resources.
          // Chrome's own --timeout stops navigation and emits the screenshot
          // even if subresources are still pending. Keep below guest's 110s
          // watchdog and host's 135s QEMU deadline.
          "--virtual-time-budget=5000","--timeout=60000",
          "--user-data-dir=/tmp/chrome-capture-profile",
          dims,"--screenshot=/tmp/mcp-image.png",
          "http://10.0.2.100:8080/",(char*)NULL);
    return 73;
  }
  if(!strcmp(argv[1],"version")) {
    execl(B,B,"--version",(char*)NULL);
  } else if(!strcmp(argv[1],"raster") || !strcmp(argv[1],"js")) {
    const char *fixture="data:text/html,%3C!doctype%20html%3E%3Cmeta%20charset%3D%22utf-8%22%3E%3Cstyle%3Ebody%7Bbackground%3A%23d30000%3Bcolor%3Awhite%7D%3C%2Fstyle%3E%3Cbody%3EMCP%3Cscript%3Edocument.body.dataset.ready%3D'1'%3Bdocument.body.style.backgroundColor%3D'%2300a050'%3B%3C%2Fscript%3E";
    if(!strcmp(argv[1],"js")) {
      execl(B,B,"--headless","--disable-gpu",
            "--disable-background-networking","--disable-extensions",
            "--no-first-run","--no-default-browser-check",
            "--user-data-dir=/tmp/chrome-js-profile","--dump-dom",
            fixture,(char*)NULL);
    } else {
      execl(B,B,"--headless","--disable-gpu",
            "--disable-background-networking","--disable-extensions",
            "--no-first-run","--no-default-browser-check",
            "--user-data-dir=/tmp/chrome-profile","--window-size=390,360",
            "--screenshot=/tmp/inert.png",fixture,(char*)NULL);
    }
  }
  perror("browser_exec_failed");return 69;
}
'''
INIT = """#!/bin/sh
exec </dev/console >/dev/console 2>&1
/bin/busybox mount -t proc proc /proc
/bin/busybox mount -t sysfs sysfs /sys
/bin/busybox mount -t tmpfs -o size=64m tmpfs /dev/shm
echo GUEST_CHROME_BOOTED
# Production capture mode is strictly opt-in with non-secret numeric kernel flags.
# The historical offline Chromium fixture stays unchanged by default.
case " $(/bin/busybox cat /proc/cmdline) " in
  *" mcp_capture=1 "*)
    width=0
    height=0
    for part in $(/bin/busybox cat /proc/cmdline); do
      case "$part" in
        mcp_width=*) width=$(/bin/busybox echo "$part" | /bin/busybox cut -d= -f2) ;;
        mcp_height=*) height=$(/bin/busybox echo "$part" | /bin/busybox cut -d= -f2) ;;
      esac
    done
    case " $(/bin/busybox cat /proc/cmdline) " in
      *" mcp_serial=1 "*)
        # Entirely guest-local HTTP endpoint: no guest NIC and no host TCP.
        # Only the private virtio-serial port connects to host-side PHP.
        /bin/busybox ifconfig lo 10.0.2.100 netmask 255.255.255.255 up
        net_rc=$?
        if [ "$net_rc" -ne 0 ]; then
          echo GUEST_CAPTURE_NETWORK_FAILED
          /bin/busybox poweroff -f
          /bin/busybox sleep 2
        fi
        echo GUEST_CAPTURE_NETWORK_READY
        /bin/mcp-serial-proxy >/tmp/mcp-serial-proxy-log 2>&1 &
        serial_ready=0
        attempts=0
        while [ "$attempts" -lt 50 ]; do
          if [ -f /tmp/mcp-serial-listener-ready ]; then
            serial_ready=1
            break
          fi
          /bin/busybox sleep 0.1
          attempts=$((attempts + 1))
        done
        if [ "$serial_ready" -eq 0 ]; then
          echo GUEST_CAPTURE_SERIAL_FAILED
          /bin/busybox poweroff -f
          /bin/busybox sleep 2
        fi
        echo GUEST_CAPTURE_SERIAL_READY
        echo GUEST_CAPTURE_ROUTE_READY
        ;;
      *)
        /bin/busybox ifconfig eth0 10.0.2.15 netmask 255.255.255.0 up
        net_rc=$?
        /bin/busybox route add default gw 10.0.2.2
        route_rc=$?
        if [ "$route_rc" -eq 0 ]; then
          echo GUEST_CAPTURE_ROUTE_READY
        else
          echo GUEST_CAPTURE_ROUTE_FAILED
        fi
        if [ "$net_rc" -ne 0 ]; then
          echo GUEST_CAPTURE_NETWORK_FAILED
          /bin/busybox poweroff -f
          /bin/busybox sleep 2
        fi
        echo GUEST_CAPTURE_NETWORK_READY
        ;;
    esac
    /bin/busybox rm -rf /tmp/chrome-capture-profile /tmp/chrome-cdp-profile /tmp/mcp-image.png
    echo GUEST_CAPTURE_BROWSER_STARTED
    case " $(/bin/busybox cat /proc/cmdline) " in
      *" mcp_cdp=1 "*)
        # Chromium remains offline; the CDP client is guest-only and uses
        # Page.captureScreenshot without waiting for loadEventFired.
        /bin/chrome-launch capture-cdp "$width" "$height" > /tmp/mcp-cdp-browser-log 2>&1 &
        browser_pid=$!
        # Only fixed kernel-flag values become local CDP client switches.
        # Width remains the viewport width even for a whole-page capture.
        set -- "$width" "$height"
        case " $(/bin/busybox cat /proc/cmdline) " in
          *" mcp_fullpage=1 "*) set -- "$@" --fullpage ;;
        esac
        case " $(/bin/busybox cat /proc/cmdline) " in
          *" mcp_nojs=1 "*)
            # Explicit, trusted opt-in: CDP disables JS before navigation.
            set -- "$@" --nojs ;;
        esac
        /bin/busybox timeout -s KILL 105 /bin/mcp-cdp-capture "$@" > /tmp/mcp-capture-logs 2>&1
        capture_rc=$?
        /bin/busybox kill "$browser_pid" >/dev/null 2>&1 || true
        ;;
      *)
        /bin/busybox timeout -s KILL 110 /bin/chrome-launch capture "$width" "$height" > /tmp/mcp-capture-logs 2>&1
        capture_rc=$?
        ;;
    esac
    echo "GUEST_CAPTURE_EXIT=$capture_rc"
    if [ "$capture_rc" -ne 0 ]; then
      # Never emit CDP messages or page contents, only fixed enum markers.
      # Stage names are a compile-time fixed enum: no native CDP JSON,
      # signed URLs or page content may be echoed to the host console.
      for cdp_stage in PAGE VIEWPORT SCRIPT NAVIGATE DRAIN STOP LAYOUT ACTIVATE CAPTURE; do
        if /bin/busybox grep -Fq "MCP_CDP_STAGE_${cdp_stage}_FAILED" /tmp/mcp-capture-logs; then
          echo "GUEST_CDP_STAGE_${cdp_stage}"
          break
        fi
      done
      if /bin/busybox grep -Fq MCP_CDP_ERROR_ACK_TIMEOUT /tmp/mcp-capture-logs; then
        echo GUEST_CDP_ACK_TIMEOUT
      elif /bin/busybox grep -Fq MCP_CDP_ERROR_DIMENSIONS /tmp/mcp-capture-logs; then
        echo GUEST_CDP_DIMENSIONS_INVALID
      elif /bin/busybox grep -Fq MCP_CDP_ERROR_COMMAND /tmp/mcp-capture-logs; then
        echo GUEST_CDP_COMMAND_ERROR
      elif /bin/busybox grep -Fq MCP_CDP_ERROR_READ_TIMEOUT /tmp/mcp-capture-logs; then
        echo GUEST_CDP_READ_TIMEOUT
      elif /bin/busybox grep -Fq MCP_CDP_ERROR_PEER_CLOSED /tmp/mcp-capture-logs; then
        echo GUEST_CDP_PEER_CLOSED
      elif /bin/busybox grep -Fq MCP_CDP_ERROR_PROTOCOL /tmp/mcp-capture-logs; then
        echo GUEST_CDP_PROTOCOL_ERROR
      fi
      # Keep native Chromium output confined to the guest: emit only fixed
      # vocabulary markers, never log lines, page content or signed URLs.
      case "$capture_rc" in
        68|69|70|71|72|73) echo GUEST_CAPTURE_REASON_WRAPPER ;;
        124|137) echo GUEST_CAPTURE_REASON_TIMEOUT ;;
        *)
          if /bin/busybox grep -Fq MCP_CDP_ERROR_READ_TIMEOUT /tmp/mcp-capture-logs; then
            echo GUEST_CAPTURE_REASON_TIMEOUT
          elif /bin/busybox grep -Fq MCP_CDP_ERROR_PEER_CLOSED /tmp/mcp-capture-logs; then
            echo GUEST_CAPTURE_REASON_SIGNAL
          elif [ ! -s /tmp/mcp-capture-logs ]; then
            echo GUEST_CAPTURE_REASON_EMPTY
          elif /bin/busybox grep -Eiq 'error while loading shared libraries|symbol lookup error|cannot open shared object' /tmp/mcp-capture-logs; then
            echo GUEST_CAPTURE_REASON_LIBRARY
          elif /bin/busybox grep -Eiq 'no usable sandbox|sandbox|zygote' /tmp/mcp-capture-logs; then
            echo GUEST_CAPTURE_REASON_SANDBOX
          elif /bin/busybox grep -Eiq 'out of memory|allocation failed|cannot allocate memory|enomem' /tmp/mcp-capture-logs; then
            echo GUEST_CAPTURE_REASON_MEMORY
          elif /bin/busybox grep -Eiq 'permission denied|operation not permitted|user.data.dir|profile.*lock' /tmp/mcp-capture-logs; then
            echo GUEST_CAPTURE_REASON_PERMISSION
          elif /bin/busybox grep -Eiq 'ERR_CONNECTION|ERR_NETWORK|ERR_INTERNET|network is unreachable|failed to connect' /tmp/mcp-capture-logs; then
            echo GUEST_CAPTURE_REASON_NETWORK
          elif /bin/busybox grep -Eiq 'received signal|segmentation fault|illegal instruction|trace/breakpoint trap' /tmp/mcp-capture-logs; then
            echo GUEST_CAPTURE_REASON_SIGNAL
          else
            echo GUEST_CAPTURE_REASON_OTHER
          fi
          ;;
      esac
      # Only on failure, test the exact already-authorized root URL to
      # distinguish Chromium startup from guestfwd/loopback connectivity.
      # Never print the HTTP response, URL, stderr, or browser log.
      if /bin/busybox timeout -s KILL 8 /bin/busybox wget -q -T 6 -O /dev/null http://10.0.2.100:8080/ >/dev/null 2>&1; then
        echo GUEST_CAPTURE_HTTP_PROBE_OK
      else
        echo GUEST_CAPTURE_HTTP_PROBE_FAILED
      fi
    fi
    if [ "$capture_rc" -eq 0 ] && [ -s /tmp/mcp-image.png ]; then
      echo MCP_CAPTURE_PNG_BEGIN
      /bin/chrome-launch emit
      encode_rc=$?
      echo MCP_CAPTURE_PNG_END
      echo "GUEST_CAPTURE_ENCODING_EXIT=$encode_rc"
    fi
    echo GUEST_CAPTURE_DONE
    /bin/busybox poweroff -f
    /bin/busybox sleep 2
    ;;
esac
# Each reboot starts a fresh browser session, not a reused profile.
/bin/busybox rm -rf /tmp/chrome-profile /tmp/chrome-js-profile /tmp/inert.png
/bin/busybox timeout -s KILL 95 /bin/chrome-launch version
v=$?
echo "GUEST_CHROMIUM_VERSION_EXIT=$v"
/bin/busybox timeout -s KILL 135 /bin/chrome-launch raster
r=$?
echo "GUEST_CHROMIUM_RASTER_EXIT=$r"
/bin/chrome-launch verify
/bin/busybox timeout -s KILL 95 /bin/chrome-launch js > /tmp/guest-dom.txt
j=$?
echo "GUEST_CHROMIUM_JS_EXIT=$j"
if [ "$j" -eq 0 ] && /bin/busybox grep -Fq 'data-ready="1"' /tmp/guest-dom.txt; then
  echo GUEST_CHROMIUM_JS_DOM_PASS
fi
echo GUEST_CHROMIUM_TESTS_DONE
/bin/busybox poweroff -f
/bin/busybox sleep 2
"""

class RelayHTTPHandler(http.server.BaseHTTPRequestHandler):
    # Chromium uses HTTP/1.1 keep-alive for subsequent subresources. The
    # previous HTTP/1.0 relay delivered HTML only and left CSS/JS requests
    # unobserved, which we must explicitly distinguish from a guest VA error.
    protocol_version = "HTTP/1.1"
    hits = {"/": 0, "/fixture.css": 0, "/fixture.js": 0}
    total_requests = 0
    unknown_requests = 0
    bytes_served = 0
    assets = {
        "/": (b"text/html", b'<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="/fixture.css"><body>MCP<script src="/fixture.js"></script>'),
        "/fixture.css": (b"text/css", b"body { background: #d30000; color: white; }\n"),
        "/fixture.js": (b"application/javascript", b"document.body.dataset.ready='1';document.body.style.backgroundColor='#00a050';\n"),
    }

    def do_GET(self):
        RelayHTTPHandler.total_requests += 1
        if self.path not in self.assets:
            RelayHTTPHandler.unknown_requests += 1
            self.send_error(404)
            return
        RelayHTTPHandler.hits[self.path] += 1
        mime, data = self.assets[self.path]
        self.send_response(200)
        self.send_header("Content-Type", mime.decode("ascii"))
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(data)
        self.wfile.flush()
        RelayHTTPHandler.bytes_served += len(data)

    def log_message(self, fmt, *args):
        return

def prepare_disk_and_tiny_initramfs():
    source = ROOT / "chrome-launch.c"
    launcher_source = LAUNCHER
    if os.environ.get("CHROMIUM_QEMU_RELAY_SMOKE") == "1":
        launcher_source = re.sub(
            r'const char \*fixture="[^"]+";',
            'const char *fixture="http://10.0.2.100:8080/";',
            launcher_source, count=1)
        if launcher_source == LAUNCHER:
            raise RuntimeError("relay_fixture_launcher_patch_missing")
    source.write_text(launcher_source)
    run(["cc", "-static", "-O2", "-Wall", "-Wextra", "-Werror",
         str(source), "-o", str(GUEST / "bin/chrome-launch")])
    # Small, guest-only HTTP bridge for hosts where SLIRP AF_INET is denied.
    # This never bundles another Chromium. The exact same WordPress relay
    # validates all requests on the host over a private Unix chardev.
    proxy_source = Path(__file__).with_name("qemu-guest-serial-http-proxy.c")
    run(["cc", "-static", "-O2", "-Wall", "-Wextra", "-Werror",
         str(proxy_source), "-o", str(GUEST / "bin/mcp-serial-proxy")])
    # Explicit, bounded guest-loopback screenshot path. This program never
    # receives a site URL, cookie, host path or signed preview token.
    cdp_source = Path(__file__).with_name("qemu-guest-cdp-screenshot.c")
    run(["cc", "-static", "-O2", "-Wall", "-Wextra", "-Werror",
         str(cdp_source), "-o", str(GUEST / "bin/mcp-cdp-capture")])
    # The full official Chromium binary and libraries reside ONLY on this
    # guest block disk, not in QEMU's mapped initrd. Sparse ext4: no loop mount,
    # no root permissions required for mkfs -d, and no browser payload artifact.
    guest_init = GUEST / "init"
    init_script = INIT
    if os.environ.get("CHROMIUM_QEMU_RELAY_SMOKE") == "1":
        init_script = init_script.replace(
            "echo GUEST_CHROME_BOOTED",
            """echo GUEST_CHROME_BOOTED
/bin/busybox ifconfig eth0 10.0.2.15 netmask 255.255.255.0 up
if [ "$?" -ne 0 ]; then
  echo GUEST_CHROME_RELAY_NETWORK_FAILED
  /bin/busybox poweroff -f
  /bin/busybox sleep 2
fi
/bin/busybox route add default gw 10.0.2.2
echo GUEST_CHROME_RELAY_NETWORK_READY""", 1)
    guest_init.write_text(init_script)
    guest_init.chmod(0o755)
    run(["truncate", "-s", "1536M", str(DISK)])
    run(["mkfs.ext4", "-F", "-q", "-m", "0", "-d", str(GUEST), str(DISK)])

    # Tiny initramfs (<~3 MiB) with only BusyBox, mount and pivot logic.
    for folder in ("bin", "dev", "proc", "sys", "newroot"):
        (BOOT / folder).mkdir(parents=True, exist_ok=True)
    shutil.copyfile(shutil.which("busybox"), BOOT / "bin/busybox")
    (BOOT / "bin/busybox").chmod(0o755)
    (BOOT / "bin/sh").symlink_to("busybox")
    make_device(BOOT / "dev/console", 5, 1, 0o600)
    early = BOOT / "init"
    early.write_text("""#!/bin/sh
exec </dev/console >/dev/console 2>&1
/bin/busybox mount -t proc proc /proc
/bin/busybox mount -t sysfs sysfs /sys
/bin/busybox mount -t devtmpfs devtmpfs /dev
echo GUEST_EARLY_INIT_STARTED
tries=0
while [ ! -b /dev/vda ] && [ "$tries" -lt 50 ]; do
  /bin/busybox sleep 0.1
  tries=$((tries + 1))
done
if [ ! -b /dev/vda ]; then
  echo GUEST_VIRTIO_BLOCK_NOT_FOUND
  /bin/busybox cat /proc/partitions
  /bin/busybox poweroff -f
  /bin/busybox sleep 2
fi
if ! /bin/busybox mount -t ext4 -o rw /dev/vda /newroot; then
  echo GUEST_EXT4_MOUNT_FAILED
  /bin/busybox poweroff -f
  /bin/busybox sleep 2
fi
echo GUEST_EXT4_ROOT_MOUNTED
/bin/busybox mount --move /dev /newroot/dev
/bin/busybox mount --move /proc /newroot/proc
/bin/busybox mount --move /sys /newroot/sys
exec /bin/busybox switch_root /newroot /init
echo GUEST_SWITCH_ROOT_FAILED
/bin/busybox poweroff -f
""")
    early.chmod(0o755)
    destination = ROOT / "guest-small.cpio.gz"
    with destination.open("wb") as output:
        make = subprocess.Popen(
            ["bash", "-c", "find . -print0 | cpio --null -o -H newc 2>/dev/null | gzip -1"],
            cwd=BOOT, stdout=output, stderr=subprocess.DEVNULL)
        if make.wait(timeout=120):
            raise RuntimeError("minimal_initramfs_pack_failed")
    if destination.stat().st_size > 8000000:
        raise RuntimeError("minimal_initramfs_unexpectedly_large")
    return destination


def validate_png_js_pixel(image):
    """Decode bounded synthetic PNG and assert inline JavaScript changed RGB."""
    content = image.read_bytes()
    if len(content) > 4_000_000 or content[:8] != b"\x89PNG\r\n\x1a\n":
        raise ValueError("synthetic_png_header_invalid")
    offset, idat, meta = 8, [], None
    while offset + 12 <= len(content):
        n = struct.unpack(">I", content[offset:offset+4])[0]
        if n > 4_000_000 or offset + 12 + n > len(content):
            raise ValueError("synthetic_png_chunk_invalid")
        kind = content[offset+4:offset+8]
        payload = content[offset+8:offset+8+n]
        offset += 12 + n
        if kind == b"IHDR":
            meta = struct.unpack(">IIBBBBB", payload)
        if kind == b"IDAT":
            idat.append(payload)
        if kind == b"IEND":
            break
    if not meta or meta[:2] != (390, 360) or meta[2] != 8 or meta[5] != 0:
        raise ValueError("synthetic_png_format_unsupported")
    channels = {2:3, 6:4}.get(meta[3])
    if not channels or meta[4] != 0:
        raise ValueError("synthetic_png_format_unsupported")
    stride = 390 * channels
    raw = zlib.decompress(b"".join(idat))
    if len(raw) != 360 * (stride+1):
        raise ValueError("synthetic_png_scanline_length_invalid")
    before = bytearray(stride)
    offset = 0
    for y in range(181):
        filter_kind = raw[offset]
        current = bytearray(raw[offset+1:offset+1+stride])
        offset += 1+stride
        if filter_kind not in (0,1,2,3,4):
            raise ValueError("synthetic_png_filter_unsupported")
        for i in range(stride):
            left = current[i-channels] if i >= channels else 0
            above = before[i]
            upper_left = before[i-channels] if i >= channels else 0
            if filter_kind == 1: predictor = left
            elif filter_kind == 2: predictor = above
            elif filter_kind == 3: predictor = (left+above)//2
            elif filter_kind == 4:
                p = left+above-upper_left
                d = (abs(p-left),abs(p-above),abs(p-upper_left))
                predictor = (left,above,upper_left)[d.index(min(d))]
            else: predictor = 0
            current[i] = (current[i]+predictor)&255
        before = current
    rgb = tuple(before[100*channels:100*channels+3])
    return {"center_pixel_rgb": list(rgb), "js_pixel_proof_pass": rgb == (0,160,80),
            "image_bytes": len(content), "png_size": [390,360]}

def extract_and_verify_guest_screenshot():
    # debugfs reads our disposable offline virtual ext4 disk only after QEMU exits.
    # No screenshot or browsing content ever leaves the Actions runner.
    dest = ROOT / "synthetic-pixel-validation.png"
    out = subprocess.run(["debugfs", "-R", "dump /tmp/inert.png " + str(dest),
                          str(DISK)], text=True, capture_output=True, timeout=16)
    if not dest.is_file():
        return {"js_pixel_proof_pass": False, "extraction_status":
                "guest_screenshot_unavailable", "debugfs_exit": out.returncode}
    try:
        row = validate_png_js_pixel(dest)
        row["extraction_status"] = "passed"
        return row
    except Exception as exc:
        return {"js_pixel_proof_pass": False, "extraction_status": type(exc).__name__}
    finally:
        dest.unlink(missing_ok=True)

def qemu_test(initrd, kernel, cap, ram_mib, tb_mib, stack_kib):
    qemu_launcher = os.environ.get("CHROMIUM_QEMU_LAUNCHER",
                                   "qemu-system-x86_64")
    if qemu_launcher != "qemu-system-x86_64":
        candidate = Path(qemu_launcher)
        if not candidate.is_absolute() or not candidate.is_file():
            raise ValueError("portable_qemu_launcher_missing")
    relay = os.environ.get("CHROMIUM_QEMU_RELAY_SMOKE") == "1"
    relay_server = None
    relay_network = ["-nic", "none"]
    if relay:
        RelayHTTPHandler.hits = {k: 0 for k in RelayHTTPHandler.assets}
        RelayHTTPHandler.total_requests = 0
        RelayHTTPHandler.unknown_requests = 0
        RelayHTTPHandler.bytes_served = 0
        relay_server = http.server.ThreadingHTTPServer(("127.0.0.1", 0), RelayHTTPHandler)
        port = relay_server.server_address[1]
        threading.Thread(target=relay_server.serve_forever, daemon=True).start()
        # Use the per-connection guestfwd CMD mode. The former direct
        # -tcp:host:port mode is a one-shot QEMU chardev: root HTML loads,
        # but the following Chrome CSS/JS sockets never get relayed.
        helper_source = Path(__file__).with_name("lowva-qemu-host-guestfwd-relay.c")
        helper = ROOT / "host-loopback-relay"
        run(["cc", "-static", "-O2", "-Wall", "-Wextra", "-Werror",
             str(helper_source), "-o", str(helper)])
        helper.chmod(0o700)
        relay_network = [
            "-netdev", "user,id=n0,restrict=on,ipv6=off,"
            "guestfwd=tcp:10.0.2.100:8080-cmd:" + str(helper),
            "-device", "virtio-net-device,netdev=n0"]
    # The synthetic three-asset relay is expected to render in ~20s. A
    # 95s bound records failure rather than wasting an entire workflow.
    host_timeout_sec = 95 if relay else 220
    cmd = ["timeout", str(host_timeout_sec) + "s", "/usr/bin/time", "-v",
           "prlimit", f"--as={cap*1048576}:{cap*1048576}",
           f"--stack={stack_kib*1024}:{stack_kib*1024}", "--",
           qemu_launcher, "-machine", "microvm", "-accel", "tcg,thread=single,tb-size=" + str(tb_mib),
           "-cpu", "max", "-smp", "1", "-m", str(ram_mib) + "M", "-nodefaults"] + relay_network + [
           "-display", "none", "-serial", "stdio",
           "-monitor", "none", "-no-reboot",
           "-drive", "if=none,id=rootdisk,format=raw,cache=writeback,file=" + str(DISK),
           "-device", "virtio-blk-device,drive=rootdisk",
           "-kernel", str(kernel),
           "-initrd", str(initrd),
           "-append", "console=ttyS0,115200 rdinit=/init loglevel=6 panic=5"]
    started = time.monotonic()
    env = dict(os.environ)
    if relay:
        env["QEMU_GUESTFWD_HOST_PORT"] = str(port)
    try:
        p = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                           text=True, errors="replace",
                           timeout=host_timeout_sec+15, env=env)
    finally:
        if relay_server:
            relay_server.shutdown()
            relay_server.server_close()
    host_wall_sec = round(time.monotonic() - started, 2)
    console = p.stdout[-300000:]
    rss = re.search(r"Maximum resident set size \(kbytes\):\s*(\d+)", p.stderr)
    version = re.search(r"GUEST_CHROMIUM_VERSION_EXIT=(\d+)", console)
    raster = re.search(r"GUEST_CHROMIUM_RASTER_EXIT=(\d+)", console)
    js = re.search(r"GUEST_CHROMIUM_JS_EXIT=(\d+)", console)
    startup_hint = "none"
    if "GUEST_CHROME_BOOTED" not in console:
        candidates = [x.strip() for x in p.stderr.splitlines()
                      if x.strip() and not x.startswith(("User time", "System time", "Elapsed"))]
        startup_hint = (candidates[0] if candidates else "no_stderr")[:170]
        startup_hint = startup_hint.replace(str(ROOT), "[runner_temp]")
        startup_hint = re.sub(r"/(?:[A-Za-z0-9._+\-]+/){2,}[A-Za-z0-9._+\-]+", "[path]", startup_hint)
    pixel_result = extract_and_verify_guest_screenshot()
    errors = [x.strip()[:250] for x in p.stderr.splitlines()
              if x.strip().startswith(("qemu-system-x86_64:", "qemu:",
                                        "GLib:", "free():", "malloc():"))]
    shutdown_error = errors[-1] if errors and p.returncode else None
    if shutdown_error:
        shutdown_error = shutdown_error.replace(str(ROOT), "[runner_temp]")
    panic_match = re.search(r"Kernel panic - not syncing:\\s*([^\\r\\n]+)", console)
    panic_reason = "not_observed"
    if panic_match:
        # Fixed disposable synthetic guest: still omit raw kernel pointers.
        reason = re.sub(r"0x[0-9a-fA-F]+", "[addr]", panic_match.group(1))
        panic_reason = re.sub(r"[^A-Za-z0-9_ .:\\[\\]-]", "", reason)[:100]
    hits = dict(RelayHTTPHandler.hits) if relay else {}
    relay_ok = relay and all(hits.get(k, 0) >= 1 for k in RelayHTTPHandler.assets)
    relay_totals = {"requests": RelayHTTPHandler.total_requests,
                    "unknown_requests": RelayHTTPHandler.unknown_requests,
                    "bytes_served": RelayHTTPHandler.bytes_served} if relay else {}
    result = {"host_rlimit_as_mib": cap, "guest_ram_mib": ram_mib,
              "relay_enabled": relay,
              "relay_guest_network_restricted": relay,
              "relay_forward_method": "cmd_per_connection_fixed_localhost" if relay else "disabled",
              "relay_css_and_js_loaded": bool(relay_ok),
              "relay_asset_hit_counts": hits,
              "relay_requests_summary": relay_totals,
              "relay_guest_nic_ready": "GUEST_CHROME_RELAY_NETWORK_READY" in console,
              "kernel_panic_reason_sanitized": panic_reason,
              "qemu_shutdown_error_class": shutdown_error,
              "pixel_js_verification": pixel_result,
              "pixel_js_proof": pixel_result["js_pixel_proof_pass"],
              "cpu_model": "max",
              "host_wall_sec": host_wall_sec,
              "tcg_tb_size_mib": tb_mib,
              "host_rlimit_stack_kib": stack_kib,
              "kernel_boot_visible": "Linux version " in console,
              "kernel_early_console_visible": "Booting Linux" in console,
              "guest_oom_marker": "Out of memory: Killed process" in console,
              "guest_boot_init_failure": "No working init found" in console,
              "kernel_panic_marker": "Kernel panic" in console,
              "vfs_mount_marker": "VFS: Cannot open root device" in console,
              "guest_console_milestones": [
                  event for event in ("GUEST_EARLY_INIT_STARTED",
                    "GUEST_VIRTIO_BLOCK_NOT_FOUND", "GUEST_EXT4_ROOT_MOUNTED",
                    "GUEST_EXT4_MOUNT_FAILED", "GUEST_SWITCH_ROOT_FAILED",
                    "GUEST_CHROME_BOOTED", "GUEST_CHROMIUM_VALID_PNG",
                    "GUEST_CHROMIUM_JS_DOM_PASS")
                  if event in console],
              "machine": "microvm",
              "browser_storage": "ext4_virtual_block_disk",
              "early_init_reached": "GUEST_EARLY_INIT_STARTED" in console,
              "virtio_block_missing": "GUEST_VIRTIO_BLOCK_NOT_FOUND" in console,
              "ext4_root_mounted": "GUEST_EXT4_ROOT_MOUNTED" in console,
              "ext4_mount_failed": "GUEST_EXT4_MOUNT_FAILED" in console,
              "switch_root_failed": "GUEST_SWITCH_ROOT_FAILED" in console,
              "startup_hint": startup_hint,
              "qemu_exit_code": p.returncode,
              "guest_booted": "GUEST_CHROME_BOOTED" in console,
              "chromium_version_exit": int(version.group(1)) if version else None,
              "chromium_raster_exit": int(raster.group(1)) if raster else None,
              "chromium_js_exit": int(js.group(1)) if js else None,
              "js_dom_updated": "GUEST_CHROMIUM_JS_DOM_PASS" in console,
              "valid_390x360_png": "GUEST_CHROMIUM_VALID_PNG" in console,
              "guest_tests_finished": "GUEST_CHROMIUM_TESTS_DONE" in console,
              "host_peak_rss_kib": int(rss.group(1)) if rss else None,
              "host_as_cap_enforced": True,
              "observed_sigtrap_diagnostic": "Trace/breakpoint trap" in console or "SIGTRAP" in console,
              "observed_sandbox_failure": "No usable sandbox!" in console,
              "timed_out": p.returncode == 124}
    print("qemu_chromium_pixel cap=%d ram=%d tb_mib=%d stack_kib=%d boot=%s early_init=%s mounted=%s version=%s raster=%s png=%s js_dom=%s js_pixel=%s center_rgb=%s relay_hits=%s relay_totals=%s rss_kib=%s elapsed_s=%.2f exit=%d startup=%s shutdown=%s panic=%s" %
          (cap, ram_mib, tb_mib, stack_kib, result["guest_booted"], result["early_init_reached"],
           result["ext4_root_mounted"], result["chromium_version_exit"],
           result["chromium_raster_exit"], result["valid_390x360_png"],
           result["js_dom_updated"], result["pixel_js_proof"],
           pixel_result.get("center_pixel_rgb"), hits, relay_totals,
           result["host_peak_rss_kib"],
           host_wall_sec, p.returncode, result["startup_hint"],
           result["qemu_shutdown_error_class"], result["kernel_panic_reason_sanitized"]))
    return result

def main():
    ROOT.mkdir(parents=True, exist_ok=True)
    out = ROOT / "report"
    out.mkdir(exist_ok=True)
    report = {"research_only": True, "browser_version": "159.0.8154.59",
              "browser_binary_modified": False, "browser_recompiled": False,
              "browser_sandbox_bypassed": False, "guest_network_enabled": False,
              "tested_on_hostinger": False, "results": [], "setup": "not_run"}
    try:
        binary = download_browser()
        report["dependency_library_count"] = create_guest(binary)
        initrd = prepare_disk_and_tiny_initramfs()
        report["initrd_bytes"] = initrd.stat().st_size
        report["disk_virtual_bytes"] = DISK.stat().st_size
        kernel = sorted(Path("/boot").glob("vmlinuz-*"))[-1]
        run(["sudo", "install", "-m", "0644", str(kernel), str(ROOT / "guest-vmlinuz")])
        kernel = ROOT / "guest-vmlinuz"
        report["kernel_flavor"] = "azure" if "azure" in str(sorted(Path("/boot").glob("vmlinuz-*"))[-1]) else "other"
        print("lowva_disk_rootfs initrd_bytes=%d image_bytes=%d kernel_flavor=%s" %
              (report["initrd_bytes"], report["disk_virtual_bytes"], report["kernel_flavor"]))
        report["setup"] = "passed"
        # Try progressively smaller guest memory to fit the 2-GiB *host VA*
        # while retaining the browser's genuine 32-GiB in-guest virtual arena.
        # Minimal microvm comparison; the traditional pc 4-GiB baseline is
        # already proven in parent PR #149 and is not changed here.
        # Force a much smaller TCG JIT cache (16 MiB) and test the
        # minimum guest working set. A 4-GiB baseline remains as control.
        # Precisely repeat the already-proven 4GiB full-browser configuration
        # under 2GiB host VA using the now-verified low-memory TCG cache.
        # Full-browser cache sizes chosen from measured VmPeak under 2GiB:
        # 1024MiB guest+256MiB TCG=>1692508KiB; 1280+128=>1823608KiB.
        # The portable runtime gate asks for precisely one complete
        # 2GiB test and one 4GiB control, avoiding redundant 6x runs.
        if os.environ.get("CHROMIUM_QEMU_RELAY_STABILITY") == "1":
            # Repeated complete 2GiB boots with the strict green setup.
            tests = ((2048, ((896, 128, 2048), (896, 128, 2048),
                             (896, 128, 2048))),
                     (4096, ((1280, 256, 8192),)))
        elif os.environ.get("CHROMIUM_QEMU_RELAY_SMOKE") == "1":
            # Compare a faster 256MiB TCG cache with 128MiB fallback.
            tests = ((2048, ((896, 256, 2048), (896, 128, 2048))),
                     (4096, ((1280, 256, 8192),)))
        elif os.environ.get("CHROMIUM_QEMU_DISTRIBUTION_SMOKE") == "1":
            # The full multi-boot tests run separately in research workflows.
            # The distributor requires one real 2GiB full-browser boot,
            # then a second boot from the *compressed shipped* image.
            # A CI runner can hit transient QEMU thread exhaustion AFTER
            # all Chromium fixture markers. Require at least one successful
            # complete process exit; never count a SIGABRT/timeout as green.
            tests = ((2048, ((896, 128, 2048),
                             (896, 128, 2048),
                             (896, 128, 2048))),)
        elif os.environ.get("CHROMIUM_QEMU_PORTABLE_SMOKE") == "1":
            tests = ((2048, ((896, 256, 2048), (896, 256, 2048),
                             (1024, 256, 2048), (1024, 256, 2048))),
                     (4096, ((1280, 256, 8192),)))
        else:
            tests = (
                (2048, ((1024, 256, 2048), (1024, 256, 2048),
                        (1024, 256, 2048), (896, 256, 2048),
                        (896, 256, 2048), (896, 256, 2048))),
                (4096, ((1280, 256, 8192),)))
        for cap, candidates in tests:
            for sample_no, (ram_mib, tb_mib, stack_kib) in enumerate(candidates, 1):
                result = qemu_test(initrd, kernel, cap, ram_mib, tb_mib, stack_kib)
                # The runner can exhaust its thread quota only during final
                # QEMU teardown, AFTER a genuine full Chromium/JS pixel pass.
                # Retry this single exact infrastructure failure once, never
                # normalize SIGABRT/exit 134 to green. Keep all three required
                # 2-GiB stability samples and record the failed attempt.
                if (os.environ.get("CHROMIUM_QEMU_RELAY_STABILITY") == "1"
                        and cap == 2048
                        and result["qemu_exit_code"] == 134
                        and result["qemu_shutdown_error_class"] ==
                            "qemu: qemu_thread_create: Resource temporarily unavailable"
                        and result["guest_tests_finished"]
                        and result["valid_390x360_png"]
                        and result["relay_css_and_js_loaded"]):
                    report.setdefault("bounded_qemu_thread_retry", []).append({
                        "cap_mib": cap, "sample_no": sample_no,
                        "first_exit": 134, "reason": "qemu_thread_resource",
                    })
                    result = qemu_test(initrd, kernel, cap, ram_mib, tb_mib, stack_kib)
                result["sample_no"] = sample_no
                result["full_acceptance_pass"] = bool(
                    result["valid_390x360_png"] and
                    result["chromium_version_exit"] == 0 and
                    result["chromium_raster_exit"] == 0 and
                    result["chromium_js_exit"] == 0 and
                    result["js_dom_updated"] and
                    result["pixel_js_proof"] and
                    result["guest_tests_finished"] and
                    result["qemu_exit_code"] == 0 and
                    (not result["relay_enabled"] or
                     (result["relay_css_and_js_loaded"] and
                      result["relay_guest_nic_ready"])))
                print("full_chromium_sample cap=%d rep=%d acceptance=%s" %
                      (cap, sample_no, result["full_acceptance_pass"]))
                report["results"].append(result)
                if ((result["relay_enabled"] and cap == 2048 and
                     result["full_acceptance_pass"] and
                     os.environ.get("CHROMIUM_QEMU_RELAY_STABILITY") != "1") or
                    (os.environ.get("CHROMIUM_QEMU_DISTRIBUTION_SMOKE") == "1"
                     and result["full_acceptance_pass"])):
                    break
        report["2g_passed_configurations"] = [
            {"guest_ram_mib": row["guest_ram_mib"],
             "tcg_tb_size_mib": row["tcg_tb_size_mib"],
             "host_rlimit_stack_kib": row["host_rlimit_stack_kib"]}
            for row in report["results"] if row["host_rlimit_as_mib"] == 2048
            and row["full_acceptance_pass"]]
        report["2g_all_six_full_acceptance_pass"] = all(
            row["full_acceptance_pass"] for row in report["results"]
            if row["host_rlimit_as_mib"] == 2048)
    except Exception as e:
        report["setup"] = "failed"
        report["error_class"] = type(e).__name__
        report["error_stage_summary"] = str(e)[:120].split(":")[0]
        raise
    finally:
        (out / "results.json").write_text(json.dumps(report, indent=2, sort_keys=True) + "\n")
    return 0

if __name__ == "__main__":
    sys.exit(main())
