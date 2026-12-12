#!/usr/bin/env python3
"""On-runner WPE WebKit 2.54+ headless WebDriver memory probe (NOT on Hostinger).

Only private Docker loopback WebDriver and a fixed file:// HTML fixture.
No user site, network-accessible service or Firefox/Chromium substitution.
"""
import base64
import hashlib
import http.client
import json
import os
import re
from pathlib import Path
import resource
import shutil
import signal
import struct
import subprocess
import sys
import time

PORT = 48147
PNG = b"\x89PNG\r\n\x1a\n"

def req(method, route, body=None, timeout=12):
    conn = http.client.HTTPConnection("127.0.0.1", PORT, timeout=timeout)
    payload = json.dumps(body).encode() if body is not None else None
    headers = {"Content-Type":"application/json"} if payload is not None else {}
    try:
        conn.request(method, route, body=payload, headers=headers)
        response = conn.getresponse()
        raw = response.read(12_000_001)
        if len(raw) > 12_000_000:
            raise ValueError("response oversized")
        try:
            return response.status, json.loads(raw)
        except (json.JSONDecodeError,UnicodeDecodeError):
            return response.status, {}
    finally:
        conn.close()

def category(exc):
    if isinstance(exc, (TimeoutError, subprocess.TimeoutExpired)): return "timeout"
    if isinstance(exc, (ConnectionError, ConnectionRefusedError)): return "driver_unavailable"
    if isinstance(exc, ValueError): return "invalid_response"
    return "failed"


def missing_library_names(blob):
    """Report only bare shared-library names from trusted engine diagnostics."""
    matches = re.findall(
        rb"(?<![A-Za-z0-9._+-])(lib[A-Za-z0-9._+-]{1,75}\.so(?:\.[0-9]{1,4}){0,3})(?:\s*=>\s*not found|\s*:\s*cannot open shared object file)",
        blob[-16384:], flags=re.IGNORECASE)
    return sorted(set(name.decode("ascii") for name in matches))[:12]

def probe(mode):
    if mode not in ("baseline","2048","3072","4096","8192","16384"):
        raise ValueError("unknown memory case")
    report = {"case":mode,"engine":"WPE WebKit / JavaScriptCore",
              "implementation":"WPEPlatform headless (no display server)",
              "hostinger_test":False,"sandbox_bypassed":False,"network_disabled":True,
              "webdriver":"not_started","session":"not_run","navigation":"not_run",
              "png":"not_run","version":"unknown","rlimit_as_bytes":None}
    result = Path("/result")
    result.mkdir(exist_ok=True)
    driver = None
    session = None
    try:
        report["version"] = subprocess.check_output(
            ["dpkg-query","-W","libwpewebkit-2.0-1"], text=True, timeout=8).strip().split()[-1]
        if not report["version"].startswith("2.54."):
            report["package_version_unexpected"] = True
            return
        fixture = Path("/fixture/offline-divi-like.html")
        if not fixture.is_file(): raise ValueError("missing fixture")
        if mode != "baseline":
            limit = int(mode) * 1048576
            resource.setrlimit(resource.RLIMIT_AS, (limit, limit))
        report["rlimit_as_bytes"] = resource.getrlimit(resource.RLIMIT_AS)[0]
        # Check trusted packaged MiniBrowser dependencies with only bounded
        # shared-library basenames in JSON (never paths or raw ldd output).
        try:
            deps = subprocess.run(["ldd","/usr/local/bin/MiniBrowser"],
                                  capture_output=True, timeout=8, check=False)
            report["minibrowser_ldd_missing_libraries"] = missing_library_names(
                deps.stdout + deps.stderr)
        except (OSError,subprocess.TimeoutExpired):
            report["minibrowser_ldd_missing_libraries"] = []
        # Verify the MiniBrowser launcher independently of WebDriver/session.
        try:
            test = subprocess.run(
                ["MiniBrowser","--version"],
                capture_output=True, timeout=8, check=False)
            rc = test.returncode
            report["minibrowser_exit_code"] = rc
            report["minibrowser_version"] = (
                "passed" if rc == 0 else
                "sigtrap" if rc == -5 else
                "sigsegv" if rc == -11 else
                "sigabrt" if rc == -6 else "failed")
            # No raw stderr or environment, only fixed failure categories.
            private_version_log = test.stderr[-4096:].lower()
            report["minibrowser_missing_libraries"] = missing_library_names(private_version_log)
            report["minibrowser_error_categories"] = [
                label for label, marker in (
                    ("permission", b"permission"),
                    ("automation", b"automation"),
                    ("sandbox", b"sandbox"),
                    ("platform", b"platform"),
                    ("egl", b"egl"),
                    ("display", b"display"),
                    ("missing_library", b"shared librar"),
                    ("fatal", b"fatal"),
                    ("error", b"error"),
                    ("assertion", b"assert"),
                ) if marker in private_version_log]
        except subprocess.TimeoutExpired:
            report["minibrowser_version"] = "timeout"
        except OSError:
            report["minibrowser_version"] = "launch_failed"
        private = Path("/tmp/wpe-probe-private")
        private.mkdir(mode=0o700, exist_ok=True)
        env = os.environ.copy()
        env.update({"WPE_PLATFORM":"headless","HOME":str(private),
                    "XDG_CONFIG_HOME":str(private),"XDG_CACHE_HOME":str(private),
                    "TMPDIR":str(private),"LANG":"C"})
        # The Docker container uses --network none. WPEWebDriver binds on
        # its internal loopback only; it is not exposed or published.
        logs = open("/tmp/wpe-driver-private.log","wb")
        try:
            driver = subprocess.Popen(
                ["WPEWebDriver","--port="+str(PORT)],
                stdout=logs,stderr=subprocess.STDOUT,env=env,cwd=private,
                start_new_session=True)
        finally:
            logs.close()
        deadline = time.monotonic() + 12
        while time.monotonic() < deadline:
            if driver.poll() is not None:
                report["webdriver"] = "exited"
                break
            try:
                status, _ = req("GET","/status",timeout=1)
                if status == 200:
                    report["webdriver"] = "passed"
                    break
            except (OSError,http.client.HTTPException):
                time.sleep(.25)
        if report["webdriver"] != "passed": return
        # The WPEPlatform headless backend is already selected through
        # WPE_PLATFORM=headless. Keep the W3C handshake minimal: optional
        # vendor-specific startup arguments can prevent MiniBrowser creation
        # even when the WebDriver listener itself is healthy.
        report["session_capabilities"] = "wpe_explicit_automation_headless"
        try:
            status, data = req("POST","/session",
                {"capabilities":{"alwaysMatch":{"browserName":"MiniBrowser",
                    "wpe:browserOptions":{"args":["--automation","--headless"]}}}},
                timeout=23)
        except (OSError,http.client.HTTPException,ValueError) as err:
            report["session"] = category(err)
            return
        report["session_http_status"] = status
        value = data.get("value",{}) if isinstance(data,dict) else {}
        if status not in (200,201) or not isinstance(value,dict):
            # Report only fixed protocol classes, never raw driver messages.
            error = value.get("error") if isinstance(value,dict) else None
            report["session"] = (
                "invalid_capabilities" if error == "invalid argument" else
                "not_created" if error == "session not created" else "rejected"
            )
            return
        session = value.get("sessionId") or data.get("sessionId")
        if not isinstance(session,str) or not 1 <= len(session) <= 120:
            report["session"]="rejected"; return
        report["session"]="passed"
        prefix="/session/"+session
        try:
            code, _ = req("POST",prefix+"/window/rect",
                          {"width":390,"height":360},timeout=12)
            report["viewport"] = "passed" if code==200 else "failed"
            code, data = req("POST",prefix+"/url",
                {"url":fixture.as_uri()},timeout=25)
            value = data.get("value") if isinstance(data,dict) else None
            if code!=200 or isinstance(value,dict) and value.get("error"):
                report["navigation"]="failed"; return
            report["navigation"]="passed"
            code, data = req("GET",prefix+"/screenshot",timeout=30)
            value = data.get("value") if isinstance(data,dict) else None
            if code!=200 or not isinstance(value,str):
                report["png"]="failed";return
            raw=base64.b64decode(value,validate=True)
            if len(raw)<24 or len(raw)>12_000_000 or raw[:8]!=PNG:
                report["png"]="invalid";return
            width,height=struct.unpack(">II",raw[16:24])
            report["png_width"]=width
            report["png_height"]=height
            report["png_sha256"]=hashlib.sha256(raw).hexdigest()
            report["png"]="passed" if (width,height)==(390,360) else "wrong_dimensions"
        except (OSError,http.client.HTTPException,ValueError) as err:
            report["png"]=category(err)
    except Exception as err:
        report["setup_failure"]=category(err)
    finally:
        if session is not None:
            try: req("DELETE","/session/"+session,timeout=2)
            except Exception: pass
        if driver is not None:
            if driver.poll() is None:
                os.killpg(driver.pid,signal.SIGTERM)
                try: driver.wait(timeout=2)
                except subprocess.TimeoutExpired:
                    os.killpg(driver.pid,signal.SIGKILL)
                    driver.wait()
            report["driver_exit"]=driver.returncode
        # Inspect only fixed, non-sensitive failure categories; raw logs stay
        # inside throwaway container and are never exported to GitHub.
        trace = Path("/tmp/wpe-driver-private.log")
        if trace.is_file():
            private_tail = trace.read_bytes()[-16384:].lower()
            report["driver_log_present"] = bool(private_tail.strip())
            report["driver_missing_libraries"] = missing_library_names(private_tail)
            report["driver_log_categories"] = [
                label for label,pattern in (
                    ("sandbox", b"sandbox"),
                    ("namespace", b"namespace"),
                    ("headless", b"headless"),
                    ("automation", b"automation"),
                    ("permission", b"permission"),
                    ("egl", b"egl"),
                    ("display", b"display"),
                    ("crashed", b"crash"),
                    ("assertion", b"assert"),
                    ("not_found", b"not found"),
                    ("connection", b"connect"),
                    ("launch", b"launch"),
                    ("fatal", b"fatal"),
                    ("error", b"error"),
                ) if pattern in private_tail]
        shutil.rmtree("/tmp/wpe-probe-private",ignore_errors=True)
        (result/"result.json").write_text(json.dumps(report,indent=2,sort_keys=True)+"\n")

if __name__=="__main__":
    if sys.argv[1:]==["--self-test"]:
        assert PNG[:4]==bytes([137,80,78,71])
        assert category(TimeoutError())=="timeout"
        assert missing_library_names(b"libWPEPlatform-1.0.so.0 => not found") == ["libWPEPlatform-1.0.so.0"]
        assert missing_library_names(b"libEGL.so.1: cannot open shared object file") == ["libEGL.so.1"]
        assert missing_library_names(b"/private/file is unavailable") == []
        print("wpe_webkit_lowva_offline_smoke=passed")
    elif len(sys.argv)!=2:
        sys.exit("Specify fixed memory case")
    else:
        probe(sys.argv[1])
