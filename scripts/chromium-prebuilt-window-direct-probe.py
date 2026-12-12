#!/usr/bin/env python3
"""Actual unmodified official Chromium 159 + LD_PRELOAD mmap-window experiment.
Research only. Never deploy nontransparent window shim on WordPress.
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

PREFETCH = Path("scripts/chromium-prebuilt-hostinger-probe.py")
SHIM = Path("scripts/chromium-prebuilt-mmap-window-shim.c")
FIXTURE = """<!doctype html><meta charset="utf-8">
<style>html,body{margin:0} header{height:52px;background:white}
main{height:600px;background:#d30000;color:white;font:36px sans-serif}</style>
<header></header><main>Inert CSS and V8 JS
<script>document.body.dataset.mcpTest='ready'</script></main>"""
CAPS = (2048, 4096)
MODES = ("audit", "window")


def imported_pinned_prebuilt():
    spec = importlib.util.spec_from_file_location("pinned_prebuilt", PREFETCH)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


def run_browser(binary, shim, root, kind, mode, cap, url):
    limit = cap * 1024 * 1024 if cap else None
    workdir = root / ("case-" + str(cap or 0) + "-" + mode + "-" + kind)
    workdir.mkdir()
    target = workdir / "screenshot.png"
    env = {"PATH": "/usr/bin:/bin", "HOME": str(workdir),
           "XDG_CONFIG_HOME": str(workdir), "LANG": "C",
           "LD_PRELOAD": str(shim),
           "DIVI_LOVA_WINDOW_MODE": mode}
    cmd = [str(binary)]
    if kind == "version":
        cmd.append("--version")
    else:
        cmd.extend(["--headless", "--disable-gpu",
                    "--disable-background-networking", "--disable-extensions",
                    "--no-first-run", "--no-default-browser-check",
                    "--user-data-dir=" + str(workdir / "profile"),
                    "--window-size=390,360", "--screenshot=" + str(target), url])

    def constrain():
        resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
        if limit:
            resource.setrlimit(resource.RLIMIT_AS, (limit, limit))

    try:
        proc = subprocess.Popen(cmd, cwd=workdir, env=env, stdin=subprocess.DEVNULL,
                                stdout=subprocess.DEVNULL, stderr=subprocess.PIPE,
                                preexec_fn=constrain, start_new_session=True)
        try:
            _, err = proc.communicate(timeout=18)
            rc = proc.returncode
        except subprocess.TimeoutExpired:
            os.killpg(proc.pid, signal.SIGKILL)
            _, err = proc.communicate()
            rc = 124
    except (OSError, ValueError) as exc:
        # Only the type of the failure, no sensitive local paths.
        return {"result": "setup_failed", "error_class": type(exc).__name__}

    output = err.decode("utf-8", errors="replace")
    patterns = {
        "large_reserves": r"divi_window_event=large_reservation requested_mib=",
        "windowed_reserves": r"divi_window_event=virtual_window requested_mib=",
        "fixed_pointer_denied": r"divi_window_event=fixed_pointer_denied requested_mib=",
    }
    counts = {key: len(re.findall(pattern, output)) for key, pattern in patterns.items()}
    codes = {0: "passed", 124: "timeout", -5: "sigtrap",
             -6: "sigabrt", -9: "sigkill", -11: "sigsegv"}
    result = codes.get(rc, "failed")
    if kind == "raster":
        if target.is_file() and target.stat().st_size <= 4_000_000:
            data = target.read_bytes()
            if (data[:8] == b"\\x89PNG\\r\\n\\x1a\\n"
                    and len(data) >= 24
                    and struct.unpack_from(">II", data, 16) == (390, 360)):
                result = "valid_png" if rc == 0 else "png_with_error"
        target.unlink(missing_ok=True)
    return {"result": result, "exit_code": rc, **counts}


def main():
    if sys.argv[1:] == ["--self-test"]:
        assert CAPS == (2048, 4096)
        assert MODES == ("audit", "window")
        assert "data-mcp" not in FIXTURE
        assert 'document.body.dataset.mcpTest' in FIXTURE
        assert "no-sandbox" not in Path(__file__).read_text()
        print("chromium_prebuilt_window_direct_smoke=passed")
        return 0
    if len(sys.argv) != 1:
        return 64
    repo = Path.cwd()
    root = Path(os.environ["RUNNER_TEMP"]) / "mmap-window-prebuilt159"
    root.mkdir(exist_ok=True)
    report = {"browser": "official159", "experiment": "nontransparent_disk_window",
              "research_only": True, "hostinger_test": False,
              "browser_executable_unmodified": True, "sandbox_bypass": False,
              "limits_mib": list(CAPS), "results": []}
    target = root / "report"
    target.mkdir(exist_ok=True)
    try:
        cc = ["cc", "-std=c11", "-O2", "-Wall", "-Wextra", "-Werror",
              "-fPIC", "-shared", "-pthread", str((repo / SHIM).resolve()),
              "-o", str(root / "libwindow.so")]
        subprocess.run(cc, check=True, stdout=subprocess.DEVNULL)
        shim = (root / "libwindow.so").resolve()
        source = imported_pinned_prebuilt()
        binary = source.setup("official159", root, report).resolve()
        report["setup"] = "passed"
        url = "data:text/html," + urllib.parse.quote(FIXTURE, safe="")
        for cap in (None, *CAPS):
            for mode in MODES:
                if cap is None and mode == "window":
                    continue  # unrestricted audit baseline only
                for kind in ("version", "raster"):
                    outcome = run_browser(binary, shim, root, kind, mode, cap, url)
                    row = {"cap_mib": cap or "unlimited", "mode": mode,
                           "test": kind, **outcome}
                    report["results"].append(row)
                    print("official159=" + kind + " limit=" + str(row["cap_mib"]) +
                          " mode=" + mode + " result=" + outcome["result"] +
                          " windows=" + str(outcome.get("windowed_reserves", 0)))
        report["observed_window_substitutions"] = sum(
            r.get("windowed_reserves", 0) for r in report["results"]
            if r["mode"] == "window")
        report["real_png_produced"] = any(
            r["result"] == "valid_png" for r in report["results"]
            if r["mode"] == "window" and r["test"] == "raster"
        )
        print("window_intercepted=" + str(report["observed_window_substitutions"] > 0).lower())
        print("png_after_window_substitution=" + str(report["real_png_produced"]).lower())
    except Exception as exc:
        report["setup"] = "failed"
        report["error_class"] = type(exc).__name__
        raise
    finally:
        (target / "results.json").write_text(json.dumps(report, sort_keys=True, indent=2) + "\n")
        summary = os.environ.get("GITHUB_STEP_SUMMARY")
        if summary:
            with open(summary, "a") as out:
                out.write("### Direct official Chromium 159 + sparse mmap window (research only)\n\n")
                for row in report["results"]:
                    out.write(f"{row['cap_mib']} MiB {row['mode']} {row['test']}: "
                              f"{row['result']} (windows={row.get('windowed_reserves',0)})\n\n")
    return 0


if __name__ == "__main__":
    sys.exit(main())
