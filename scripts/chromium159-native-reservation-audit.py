#!/usr/bin/env python3
"""Find WHICH stock Chromium caller reserves large address ranges, without rebuilding.
The probe never replaces mmap, weakens sandbox flags, downloads user pages,
uploads ELF files, or prints arbitrary browser stderr.
"""
import importlib.util
import json
import os
from pathlib import Path
import re
import resource
import signal
import struct
import subprocess
import sys
import urllib.parse

PINNED = Path("scripts/chromium-prebuilt-hostinger-probe.py")
SOURCE = Path("scripts/chromium159-lowva-callsite-audit.c")
CAPS = (None, 2048, 4096)
INERT_HTML = ('<!doctype html><meta charset="utf-8"><style>'
              'body{margin:0;background:#d30000;color:#fff;font:30px sans-serif}'
              '</style><body>Offline local test<script>'
              'document.body.dataset.ready="1"</script></body>')
LOG = re.compile(
    r"^lowva_audit event=(mmap|mprotect|munmap) mib=(\d{1,8}) "
    r"prot=(\d{1,5}) flags=0x([0-9a-f]{1,8}) outcome=(\d{1,5}) "
    r"caller=(chromium|libc|shim|other|unknown) offset=0x([0-9a-f]{1,16})$"
)


def pinned():
    spec = importlib.util.spec_from_file_location("prebuilt", PINNED)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


def run(binary, shim, root, kind, cap):
    folder = root / ("probe-" + kind + "-" + str(cap or "unlimited"))
    folder.mkdir()
    img = folder / "inert.png"
    env = {"HOME": str(folder), "XDG_CONFIG_HOME": str(folder),
           "PATH": "/usr/bin:/bin", "LANG": "C",
           "LD_PRELOAD": str(shim)}
    cmd = [str(binary)]
    if kind == "version":
        cmd += ["--version"]
    else:
        url = "data:text/html," + urllib.parse.quote(INERT_HTML, safe="")
        cmd += ["--headless", "--disable-gpu", "--disable-background-networking",
                "--disable-extensions", "--no-first-run",
                "--no-default-browser-check",
                "--user-data-dir=" + str(folder / "profile"),
                "--window-size=390,360", "--screenshot=" + str(img), url]

    def constrain():
        resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
        if cap:
            lim = cap * 1048576
            resource.setrlimit(resource.RLIMIT_AS, (lim, lim))

    try:
        # Fixed benign fixture; stderr is bounded to 128 KiB for structured parsing.
        with (folder / "err").open("wb") as error_file:
            proc = subprocess.Popen(cmd, cwd=folder, env=env,
                                    stdout=subprocess.DEVNULL, stderr=error_file,
                                    start_new_session=True, preexec_fn=constrain)
            try:
                code = proc.wait(timeout=20)
            except subprocess.TimeoutExpired:
                os.killpg(proc.pid, signal.SIGKILL)
                proc.wait()
                code = 124
        raw = (folder / "err").read_bytes()[:131072].decode("utf-8", errors="replace")
    except (OSError, ValueError) as err:
        return {"result": "setup_failed", "error_class": type(err).__name__}

    events = []
    for line in raw.splitlines():
        match = LOG.fullmatch(line)
        if match and len(events) < 64:
            action, mib, prot, flags, outcome, obj, offset = match.groups()
            events.append({"operation": action, "mib": int(mib),
                           "prot": int(prot), "flags": flags, "errno": int(outcome),
                           "caller": obj, "module_offset": offset})
    result = {0: "passed", -5: "sigtrap", -11: "sigsegv",
              -6: "sigabrt", -9: "sigkill", 124: "timeout"}.get(code, "failed")
    if kind == "raster" and code == 0 and img.is_file() and img.stat().st_size <= 4000000:
        data = img.read_bytes()
        if (len(data) >= 24 and data[:8] == b"\x89PNG\r\n\x1a\n"
                and struct.unpack_from(">II", data, 16) == (390, 360)):
            result = "valid_png"
    img.unlink(missing_ok=True)
    (folder / "err").unlink(missing_ok=True)
    large = sorted((e for e in events if e["operation"] == "mmap"),
                   key=lambda e: -e["mib"])
    return {"result": result, "exit_code": code,
            "event_count": len(events),
            "large_reserves": large[:12],
            "events": events[:40]}


def main():
    if sys.argv[1:] == ["--self-test"]:
        record = ("lowva_audit event=mmap mib=32768 prot=0 flags=0x4022 "
                  "outcome=12 caller=chromium offset=0x1af0")
        assert LOG.fullmatch(record)
        assert not LOG.fullmatch("lowva_audit event=mmap mib=abc "
                                 "prot=0 flags=0x4022 outcome=0 caller=x offset=0x2")
        assert "no-sandbox" not in INERT_HTML
        print("chromium159_native_reserve_audit_self_test=passed")
        return 0
    if len(sys.argv) != 1:
        return 64
    repo = Path.cwd()
    root = Path(os.environ["RUNNER_TEMP"]) / "chromium159-native-map-audit"
    root.mkdir(exist_ok=True)
    out = root / "report"
    out.mkdir(exist_ok=True)
    report = {"browser": "official159", "experiment": "native_callsite_mmap_audit",
              "browser_executable_unmodified": True, "hostinger_test": False,
              "research_only": True, "results": [], "setup": "not_run"}
    try:
        shim = root / "liblowva_audit.so"
        subprocess.run(["cc", "-std=c11", "-O2", "-Wall", "-Wextra", "-Werror",
                        "-fno-omit-frame-pointer", "-fPIC", "-shared", "-ldl",
                        str((repo / SOURCE).resolve()), "-o", str(shim)],
                       check=True, stdout=subprocess.DEVNULL)
        browser = pinned().setup("official159", root, report).resolve()
        report["setup"] = "passed"
        for cap in CAPS:
            for kind in ("version", "raster"):
                record = run(browser, shim.resolve(), root, kind, cap)
                row = {"as_mib": cap if cap is not None else "unlimited",
                       "test": kind, **record}
                report["results"].append(row)
                print("lowva_native_audit cap=" + str(row["as_mib"]) +
                      " kind=" + kind + " outcome=" + row["result"] +
                      " captured_events=" + str(row["event_count"]))
                for event in row.get("large_reserves", [])[:4]:
                    print("  mmap_mib=" + str(event["mib"]) +
                          " errno=" + str(event["errno"]) +
                          " caller=" + event["caller"] +
                          " module_offset=" + event["module_offset"])
        print("unmodified_chromium_large_map_callers_captured=" +
              str(any(r.get("event_count", 0) > 0 for r in report["results"])).lower())
    except Exception as exc:
        report["setup"] = "failed"
        report["error_class"] = type(exc).__name__
        raise
    finally:
        (out / "results.json").write_text(json.dumps(report, indent=2, sort_keys=True) + "\n")
        if os.environ.get("GITHUB_STEP_SUMMARY"):
            with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as summary:
                summary.write("### Stock Chromium 159 normalized mmap caller audit\n\n")
                for row in report["results"]:
                    summary.write(str(row["as_mib"]) + " MiB, " + row["test"] +
                                  ": " + row["result"] + ", " +
                                  str(row.get("event_count", 0)) +
                                  " large-mapping events\n\n")
    return 0


if __name__ == "__main__":
    sys.exit(main())
