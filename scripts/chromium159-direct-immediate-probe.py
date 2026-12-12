#!/usr/bin/env python3
"""Diagnostic-only single ELF immediate replacement; never distribute altered browser.
Test whether reducing exactly one stock Chromium 159 32-GiB mapping request
changes the 2/4-GiB RLIMIT_AS startup/screenshot outcome. Does not rebuild Chromium.
"""
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import resource
import shutil
import signal
import struct
import subprocess
import sys
import urllib.parse

ORIGINAL_HASH = "b133931445d6038cf0a929f82b9b8f10b67904366df54d294c09affcdd0bda61"
PINNED_SOURCE = Path("scripts/chromium-prebuilt-hostinger-probe.py")
# Exact instruction confirmed by bounded disassembly run 48987713434:
#   0x48df466: movabs $0x800000000, %rdx
# 48 BA followed by 64-bit little-endian 0x800000000.
VA_IMMEDIATE = 0x48DF468
OPCODE = b"\x48\xba"
ORIGINAL = (32 * 1024**3).to_bytes(8, "little")
SIZES_MIB = (256, 512, 1024)
CAPS_MIB = (2048, 4096)
FIXTURE = ('<!doctype html><meta charset="utf-8"><style>'
           'html,body{margin:0}body{background:#d30000;color:white}'
           '</style><body>Offline test<script>'
           'document.body.dataset.ready="1"</script></body>')


def source_module():
    spec = importlib.util.spec_from_file_location("prebuilt", PINNED_SOURCE)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


def file_offset_for_va(blob, va):
    # Strict ELF64 little-endian PT_LOAD translation, never guessed VA->file offset.
    if blob[:5] != b"\x7fELF\x02" or blob[5] != 1:
        raise ValueError("Expected little-endian ELF64")
    phoff = struct.unpack_from("<Q", blob, 32)[0]
    entrysize, count = struct.unpack_from("<HH", blob, 54)
    if entrysize < 56 or count < 1 or count > 128:
        raise ValueError("Bad ELF program header table")
    if phoff + entrysize * count > len(blob):
        raise ValueError("Truncated ELF program headers")
    for idx in range(count):
        entry = phoff + idx * entrysize
        kind = struct.unpack_from("<I", blob, entry)[0]
        offset, vaddr, filesz = struct.unpack_from("<QQQ", blob, entry + 8)[:3]
        # struct field after vaddr is p_paddr, not p_filesz; read explicit offset+32.
        filesz = struct.unpack_from("<Q", blob, entry + 32)[0]
        if kind == 1 and vaddr <= va < vaddr + filesz:
            loc = offset + va - vaddr
            if loc + 8 > len(blob):
                break
            return loc
    raise ValueError("Requested VA not inside file-backed PT_LOAD")


def make_patch(original, output, size_mib):
    data = original.read_bytes()
    if hashlib.sha256(data).hexdigest() != ORIGINAL_HASH:
        raise ValueError("Official Chromium executable hash mismatch")
    loc = file_offset_for_va(data, VA_IMMEDIATE)
    if data[loc - 2:loc] != OPCODE or data[loc:loc + 8] != ORIGINAL:
        raise ValueError("Unexpected movabs opcode / constant at pinned VMA")
    target = (size_mib * 1048576).to_bytes(8, "little")
    if size_mib not in SIZES_MIB or target == ORIGINAL:
        raise ValueError("Invalid replacement size")
    # Keep every other byte unchanged and preserve executable permissions.
    output.write_bytes(data[:loc] + target + data[loc + 8:])
    output.chmod(0o755)
    if output.stat().st_size != len(data):
        raise ValueError("Patched ELF length changed")
    return loc


def launch(binary, workdir, cap, kind):
    workdir.mkdir()
    target = workdir / "screenshot.png"
    cmd = [str(binary)]
    if kind == "version":
        cmd += ["--version"]
    else:
        cmd += ["--headless", "--disable-gpu",
                "--disable-background-networking", "--disable-extensions",
                "--no-first-run", "--no-default-browser-check",
                "--user-data-dir=" + str(workdir / "profile"),
                "--window-size=390,360", "--screenshot=" + str(target),
                "data:text/html," + urllib.parse.quote(FIXTURE, safe="")]
    def constrain():
        resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
        cap_bytes = cap * 1048576
        resource.setrlimit(resource.RLIMIT_AS, (cap_bytes, cap_bytes))
    env = {"HOME": str(workdir), "XDG_CONFIG_HOME": str(workdir),
           "LANG": "C", "PATH": "/usr/bin:/bin"}
    with (workdir / "stderr").open("wb") as error_file:
        proc = subprocess.Popen(cmd, stdin=subprocess.DEVNULL,
                                stdout=subprocess.DEVNULL, stderr=error_file,
                                cwd=workdir, env=env, preexec_fn=constrain,
                                start_new_session=True)
        try:
            rc = proc.wait(timeout=15)
        except subprocess.TimeoutExpired:
            os.killpg(proc.pid, signal.SIGKILL)
            proc.wait()
            rc = 124
    result = {0: "passed", -5: "sigtrap", -11: "sigsegv",
              -6: "sigabrt", -9: "sigkill", 124: "timeout"}.get(rc, "failed")
    if kind == "raster" and rc == 0 and target.is_file() and target.stat().st_size < 4000000:
        png = target.read_bytes()
        if (len(png) > 24 and png.startswith(b"\x89PNG\r\n\x1a\n")
                and struct.unpack_from(">II", png, 16) == (390, 360)):
            result = "valid_png"
    target.unlink(missing_ok=True)
    (workdir / "stderr").unlink(missing_ok=True)
    return {"result": result, "exit_code": rc}


def main():
    if sys.argv[1:] == ["--self-test"]:
        assert (32 * 1024**3).to_bytes(8, "little") == ORIGINAL
        assert SIZES_MIB == (256, 512, 1024) and CAPS_MIB == (2048, 4096)
        assert VA_IMMEDIATE == 0x48DF468
        print("chromium159_direct_imm_patch_self_test=passed")
        return 0
    if len(sys.argv) != 1:
        return 64
    repo = Path.cwd()
    root = Path(os.environ["RUNNER_TEMP"]) / "chromium159-direct-immediate"
    root.mkdir(exist_ok=True)
    out = root / "report"
    out.mkdir(exist_ok=True)
    report = {"experiment": "one_single_32GiB_immediate_to_256_512_1024MiB",
              "research_only": True, "hostinger_test": False,
              "browser_build": "unmodified_official159_plus_one_literal",
              "no_browser_executable_uploaded": True, "results": []}
    try:
        # Reuses the official Chromium binary downloaded and hash-checked in PR #138.
        original = source_module().setup("official159", root, report)
        if hashlib.sha256(original.read_bytes()).hexdigest() != ORIGINAL_HASH:
            raise ValueError("Unexpected original SHA256")
        for size in SIZES_MIB:
            altered = root / ("chrome-single-literal-" + str(size))
            fileloc = make_patch(original, altered, size)
            for cap in CAPS_MIB:
                for kind in ("version", "raster"):
                    case = root / f"case-{size}-{cap}-{kind}"
                    outcome = launch(altered.resolve(), case, cap, kind)
                    row = {"patched_mapping_mib": size, "rlimit_as_mib": cap,
                           "test": kind, **outcome}
                    report["results"].append(row)
                    print("single_imm patched_mib=" + str(size) +
                          " cap_mib=" + str(cap) + " kind=" + kind +
                          " outcome=" + outcome["result"])
            altered.unlink()
        report["patch_elf_file_offset"] = hex(fileloc)
        report["setup"] = "passed"
    except Exception as exc:
        report["setup"] = "failed"
        report["error_class"] = type(exc).__name__
        raise
    finally:
        (out / "results.json").write_text(json.dumps(report, sort_keys=True, indent=2) + "\n")
        if os.environ.get("GITHUB_STEP_SUMMARY"):
            with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as summary:
                summary.write("### Single immediate patch of official Chrome 159 (NOT production-safe)\n\n")
                for row in report["results"]:
                    summary.write(f"{row['patched_mapping_mib']} MiB request, "
                                  f"{row['rlimit_as_mib']} MiB cap, {row['test']}: "
                                  f"{row['result']}\n\n")
    return 0


if __name__ == "__main__":
    sys.exit(main())
