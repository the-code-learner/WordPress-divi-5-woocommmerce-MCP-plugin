#!/usr/bin/env python3
"""Forensic run of OFFICIAL PREBUILT Chromium 159, not a Chromium build.

Determine whether the first SIGSEGV accesses:
  1. a 64 KiB returned mapping still PROT_NONE,
  2. the logical but UNMAPPED remainder of a 32 GiB reservation,
  3. a completely different native address,
and capture the faulting instruction + module-relative offset.
Everything is ephemeral on GitHub runner. Only bounded, sanitized JSON is uploaded.
"""
import hashlib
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
SHIM = Path("scripts/chromium159-segv-window-diagnostic.c")
LIMITS = (2048, 4096)
URL = "data:text/html," + urllib.parse.quote(
    '<!doctype html><meta charset="utf-8"><style>'
    'body{background:#d30000;color:white;font:36px sans-serif}</style>'
    '<body>INERT PNG<script>document.body.dataset.ready="1"</script></body>',
    safe="")
WINDOW_RE = re.compile(
    r"divi_forensics_window base=0x([0-9a-f]{1,16}) "
    r"logical_mib=(\d{1,7}) native_kib=64")
WINDOW_CALLER_RE = re.compile(
    r"divi_forensics_window base=0x([0-9a-f]{1,16}) "
    r"logical_mib=(\d{1,7}) native_kib=64 "
    r"caller_module=(chromium|unknown) caller_offset=0x([0-9a-f]{1,16})")
STOP_RE = re.compile(r"(?:received signal|Program terminated with signal) "
                     r"(SIGSEGV|SIGTRAP|SIGABRT|SIGBUS|SIGILL)")
FAULT_RE = re.compile(r"__FAULT_ADDR__\s*\$\d+ =\s*(0x[0-9a-f]+)")
RIP_RE = re.compile(r"^\s*rip\s+0x([0-9a-f]+)\b", re.MULTILINE)
X_RE = re.compile(r"^(?:=>\s*)?0x[0-9a-f]+(?:\s+<[^>]*>)?:\s*(.+)$")
MODE_BASELINE = ("audit", "version", 2048)
CASES = (
    MODE_BASELINE,
    ("window", "version", 2048),
    ("window", "version", 4096),
    ("window", "raster", 2048),
)


def classify_address(address, windows):
    if address is None:
        return {"relation": "fault_address_not_captured"}
    for base, logical in windows:
        if base <= address < base + 65536:
            return {"relation": "inside_returned_64k_window",
                    "offset_from_window_bytes": address - base,
                    "logical_reservation_mib": logical}
    for base, logical in windows:
        # IMPORTANT: this is a *fictional* interval inferred from the
        # requested length, not a real reserved virtual region.
        if base + 65536 <= address < base + logical * 1048576:
            return {"relation": "inside_advertised_but_unmapped_interval",
                    "offset_from_window_bytes": address - base,
                    "logical_reservation_mib": logical}
    return {"relation": "outside_all_recorded_logical_windows"}


def rip_window_provenance(rip, raw):
    """Report source sites of synthetic intervals containing RIP, closest first.

    Intervals are FICTIONAL: their overlap is possible and a matching interval
    is not proof of pointer ownership. Never persist ASLR bases or raw pointers.
    """
    if rip is None:
        return {"candidate_count": 0, "equidistant_count": 0,
                "nearest": None, "candidates": []}
    candidates = []
    for index, m in enumerate(WINDOW_CALLER_RE.finditer(raw), 1):
        base, logical, module, offset = m.groups()
        base, logical = int(base, 16), int(logical)
        if base <= rip < base + logical * 1048576:
            delta = rip - base
            candidates.append({
                "window_ordinal": index,
                "logical_reservation_mib": logical,
                "rip_offset_from_window_bytes": delta,
                "in_actual_64k_mapping": delta < 65536,
                "caller_module": module,
                "caller_module_offset": hex(int(offset, 16)) if module == "chromium" else None,
            })
    candidates.sort(key=lambda c: c["rip_offset_from_window_bytes"])
    min_distance = candidates[0]["rip_offset_from_window_bytes"] if candidates else None
    tied = sum(c["rip_offset_from_window_bytes"] == min_distance for c in candidates)
    # A synthetic address can be returned for several successive reservations.
    # Never attribute pointer ownership to the first of tied candidates.
    return {"candidate_count": len(candidates),
            "equidistant_count": tied,
            "nearest": candidates[0] if tied == 1 else None,
            "candidates": candidates[:8]}


def bounded_stack_callsite_disassembly(binary, normalized_sites):
    """Only tiny fixed-length public ELF disassembly around observed return sites."""
    rows = []
    for site in normalized_sites[:4]:
        if not (64 <= site <= 0x20000000):
            continue
        command = ["objdump", "-D", "--no-show-raw-insn",
                   f"--start-address=0x{site - 48:x}",
                   f"--stop-address=0x{site + 24:x}", str(binary)]
        proc = subprocess.run(command, check=False, stdout=subprocess.PIPE,
                              stderr=subprocess.DEVNULL, text=True, timeout=15)
        if proc.returncode:
            rows.append({"module_return_offset": hex(site), "status": "objdump_failed"})
            continue
        instructions = []
        for line in proc.stdout.splitlines():
            match = re.match(r"^\s*([0-9a-f]{1,16}):\s+(.+)$", line)
            if match and len(instructions) < 48:
                instructions.append({"offset": "0x" + match.group(1),
                                     "asm": match.group(2).strip()[:100]})
        rows.append({"module_return_offset": hex(site),
                     "status": "disassembled" if instructions else "no_instructions",
                     "candidate_only_not_confirmed_caller": True,
                     "instructions": instructions})
    return rows


def parse_inferior_mappings(output, rip):
    if rip is None:
        return None
    bases = []
    for line in output.splitlines():
        # GDB "info proc mappings" reports: Start Addr End Addr Size Offset objfile
        parts = line.strip().split()
        if (len(parts) >= 5 and "chrome-headless-shell" in line
                and all(part.startswith("0x") for part in parts[:4])
                and int(parts[3], 16) == 0):
            bases.append(int(parts[0], 16))
    if not bases:
        return None
    base = min(bases)
    delta = rip - base
    return hex(delta) if delta >= 0 else None


def analyze(raw, mode, kind, cap, code):
    matches = WINDOW_RE.findall(raw)
    windows = [(int(addr, 16), int(size)) for addr, size in matches[:32]]
    last_signal = STOP_RE.findall(raw)
    addr_match = FAULT_RE.search(raw)
    rip_match = RIP_RE.search(raw)
    fault = int(addr_match.group(1), 16) if addr_match else None
    rip = int(rip_match.group(1), 16) if rip_match else None
    instructions = [X_RE.match(line.strip()) for line in raw.splitlines()]
    instructions = [m.group(1)[:130] for m in instructions if m]
    recorded = {"case": f"{mode}-{kind}-{cap}",
                "rlimit_as_mib": cap, "kind": kind, "mode": mode,
                "gdb_exit": code, "signals_seen": last_signal[:4],
                "recorded_window_count": len(windows),
                "fault": classify_address(fault, windows),
                "rip_module_offset": parse_inferior_mappings(raw, rip),
                "instruction": instructions[0] if instructions else None,
                "fault_address_observed": fault is not None}
    # Do NOT persist absolute ASLR addresses, raw gdb output,
    # user environment, profiles or any screenshot.
    return recorded


def load_source():
    spec = importlib.util.spec_from_file_location("prebuilt_source", PINNED)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


def run_gdb(binary, shim, root, mode, kind, cap):
    folder = root / f"case-{mode}-{kind}-{cap}"
    folder.mkdir()
    target = folder / "inert.png"
    execargs = [str(binary)]
    if kind == "version":
        execargs += ["--version"]
    else:
        execargs += ["--headless", "--disable-gpu",
                     "--disable-background-networking", "--disable-extensions",
                     "--no-first-run", "--no-default-browser-check",
                     "--user-data-dir=" + str(folder / "profile"),
                     "--window-size=390,360", "--screenshot=" + str(target),
                     URL]

    # Debug the child of prlimit. GDB itself retains the runner's ample virtual
    # address space; ONLY the exec'ed Chromium inferior receives RLIMIT_AS.
    gdb = ["gdb", "--nx", "--quiet", "--batch",
           "-ex", "set pagination off",
           "-ex", "set confirm off",
           "-ex", "set print thread-events off",
           "-ex", "set debuginfod enabled off",
           "-ex", "set follow-exec-mode same",
           "-ex", "set follow-fork-mode parent",
           "-ex", "set detach-on-fork on",
           "-ex", "set disable-randomization off",
           "-ex", f"set environment LD_PRELOAD {shim}",
           "-ex", f"set environment DIVI_LOVA_WINDOW_MODE {mode}",
           "-ex", f"set environment HOME {folder}",
           "-ex", f"set environment XDG_CONFIG_HOME {folder}",
           "-ex", "set environment LANG C",
           "-ex", "handle SIGTRAP stop print nopass",
           "-ex", "handle SIGSEGV stop print nopass",
           "-ex", "run",
           "-ex", 'printf "__FAULT_ADDR__"',
           "-ex", "p/x $_siginfo._sifields._sigfault.si_addr",
           "-ex", "info registers rip rsp rax rdi rsi rdx",
           "-ex", "x/i $pc",
           "-ex", "bt 6",
           "-ex", "info proc mappings",
           "--args", "/usr/bin/prlimit",
           f"--as={cap*1048576}:{cap*1048576}", "--core=0:0", "--", *execargs]

    process = subprocess.Popen(
        gdb, cwd=folder, env={"PATH": "/usr/bin:/bin", "LANG": "C",
                              "HOME": str(folder)},
        stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
        stdin=subprocess.DEVNULL, start_new_session=True)
    try:
        # Do not keep arbitrarily large debugger output in memory/files.
        output, _ = process.communicate(timeout=28)
        code = process.returncode
    except subprocess.TimeoutExpired:
        os.killpg(process.pid, signal.SIGKILL)
        output, _ = process.communicate()
        code = 124
    raw = output[:500000].decode("utf-8", errors="replace")
    result = analyze(raw, mode, kind, cap, code)
    if kind == "raster" and target.is_file() and target.stat().st_size < 4000000:
        data = target.read_bytes()
        result["valid_png"] = (
            len(data) >= 24 and data[:8] == b"\x89PNG\r\n\x1a\n"
            and struct.unpack_from(">II", data, 16) == (390, 360))
    else:
        result["valid_png"] = False
    target.unlink(missing_ok=True)
    return result



TRACE_SIGNAL = re.compile(r"--- SIG(SEGV|TRAP|ILL) \{([^}]*)\} ---")
TRACE_ADDR = re.compile(r"\bsi_addr=(0x[0-9a-f]+)")
TRACE_CODE = re.compile(r"\bsi_code=([A-Z][A-Z0-9_]+)")


def trace_summary(log, stderr, mode, kind, cap, status):
    # strace writes kernel siginfo before the process receives the signal,
    # including SEGV_MAPERR vs SEGV_ACCERR. Only numeric aggregates leave CI.
    windows = [(int(addr, 16), int(size))
               for addr, size in WINDOW_RE.findall(stderr)[:32]]
    signals = []
    first_segv = None
    for hit in TRACE_SIGNAL.finditer(log):
        sig, siginfo = hit.groups()
        if len(signals) < 8:
            signals.append("SIG" + sig)
        if sig == "SEGV" and first_segv is None:
            code = TRACE_CODE.search(siginfo)
            addr = TRACE_ADDR.search(siginfo)
            fault = int(addr.group(1), 16) if addr else None
            first_segv = {
                "code": code.group(1) if code else "unknown",
                "relation": classify_address(fault, windows)
            }
    return {
        "case": f"{mode}-{kind}-{cap}",
        "source": "kernel_signals_via_strace",
        "exit_code": status,
        "signals": signals,
        "recorded_window_count": len(windows),
        "first_sigsegv": first_segv,
    }


def run_strace(binary, shim, root, mode, kind, cap):
    folder = root / f"strace-{mode}-{kind}-{cap}"
    folder.mkdir()
    target = folder / "inert.png"
    trace = folder / "signals.txt"
    stderr = folder / "windows.txt"
    cmd = [str(binary)]
    if kind == "version":
        cmd += ["--version"]
    else:
        cmd += ["--headless", "--disable-gpu",
                "--disable-background-networking", "--disable-extensions",
                "--no-first-run", "--no-default-browser-check",
                "--user-data-dir=" + str(folder / "profile"),
                "--window-size=390,360", "--screenshot=" + str(target), URL]

    # strace itself has unlimited VA; only its Chromium descendant is constrained.
    runner = ["strace", "-f", "-qq",
              "-e", "trace=none", "-e", "signal=SIGSEGV,SIGTRAP,SIGILL",
              "-o", str(trace),
              "/usr/bin/prlimit",
              f"--as={cap*1048576}:{cap*1048576}", "--core=0:0", "--", *cmd]
    env = {"PATH": "/usr/bin:/bin", "HOME": str(folder),
           "XDG_CONFIG_HOME": str(folder), "LANG": "C",
           "LD_PRELOAD": str(shim), "DIVI_LOVA_WINDOW_MODE": mode}
    with stderr.open("wb") as error_file:
        proc = subprocess.Popen(runner, cwd=folder, env=env,
                                stdout=subprocess.DEVNULL, stderr=error_file,
                                stdin=subprocess.DEVNULL, start_new_session=True)
        try:
            code = proc.wait(timeout=24)
        except subprocess.TimeoutExpired:
            os.killpg(proc.pid, signal.SIGKILL)
            proc.wait()
            code = 124
    # Read only bounded ephemeral logs; do not upload either file.
    raw = trace.read_bytes()[:262144].decode("utf-8", errors="replace") if trace.exists() else ""
    wins = stderr.read_bytes()[:65536].decode("utf-8", errors="replace")
    result = trace_summary(raw, wins, mode, kind, cap, code)
    target.unlink(missing_ok=True)
    trace.unlink(missing_ok=True)
    stderr.unlink(missing_ok=True)
    return result


PTRACE_RESULT = re.compile(
    r"ptrace_fault signal=(SIGSEGV|SIGTRAP) code=(-?\d+) "
    r"addr=0x([0-9a-f]+) rip=0x([0-9a-f]+) "
    r"module=(chromium|shim|loader|libc|other|unknown) "
    r"module_offset=0x([0-9a-f]+) opcode_known=([01]) opcode=0x([0-9a-f]{16}) "
    r"rax=0x([0-9a-f]+) rbx=0x([0-9a-f]+) "
    r"rcx=0x([0-9a-f]+) rdx=0x([0-9a-f]+) "
    r"rdi=0x([0-9a-f]+) rsi=0x([0-9a-f]+)"
)


PTRACE_STACK_RE = re.compile(
    r"ptrace_stack_candidate index=(\d{1,2}) module=chromium "
    r"module_offset=0x([0-9a-f]{1,16})")


def canonical_address(value, bits):
    value &= (1 << 64) - 1
    sign = (value >> (bits - 1)) & 1
    upper = value >> bits
    return upper == ((1 << (64 - bits)) - 1 if sign else 0)


def parse_ptrace(raw, cap, status):
    matched = PTRACE_RESULT.search(raw)
    windows = [(int(addr, 16), int(size))
               for addr, size in WINDOW_RE.findall(raw)[:32]]
    result = {"case": f"window-version-{cap}",
              "method": "PTRACE_GETSIGINFO_and_GETREGS_before_delivery",
              "exit_code": status, "captured": bool(matched),
              "recorded_window_count": len(windows)}
    if not matched:
        result["failure_class"] = (
            "ptrace_setup_or_exec_failed" if "ptrace_status=failed" in raw
            else "no_fault_captured")
        return result
    groups = matched.groups()
    signal_name, code, addr, rip, module, offset, opcode_known, opcode = groups[:8]
    registers = dict(zip(("rax", "rbx", "rcx", "rdx", "rdi", "rsi"),
                         (int(v, 16) for v in groups[8:])))
    result.update({
        "signal": signal_name,
        "signal_code": int(code),
        "rip_module": module,
        "instruction_bytes_8": opcode if opcode_known == "1" else None,
        "module_offset": hex(int(offset, 16)) if int(offset, 16) else None,
        "kernel_fault_address_null": int(addr, 16) == 0,
        "fault_address_relation": classify_address(int(addr, 16), windows),
        "rip_address_relation": classify_address(int(rip, 16), windows),
        "rip_window_provenance": rip_window_provenance(int(rip, 16), raw),
        "rip_equals_rcx": int(rip, 16) == registers["rcx"],
        "stack_chromium_executable_candidates": [
            {"stack_word_index": int(index), "module_offset": hex(int(offset, 16))}
            for index, offset in PTRACE_STACK_RE.findall(raw)[:16]
        ],
        "rip_canonical_48bit": canonical_address(int(rip, 16), 48),
        "rip_canonical_57bit": canonical_address(int(rip, 16), 57),
        "registers_in_fictional_intervals": {
            name: classify_address(value, windows)
            for name, value in registers.items()
            if classify_address(value, windows)["relation"] in
               ("inside_returned_64k_window", "inside_advertised_but_unmapped_interval")
        },
        "noncanonical_48bit_registers": [
            name for name, value in registers.items()
            if not canonical_address(value, 48)
        ],
        "noncanonical_57bit_registers": [
            name for name, value in registers.items()
            if not canonical_address(value, 57)
        ],
    })
    return result


def run_ptrace(executable, shim, tracer, root, cap):
    folder = root / f"ptrace-{cap}"
    folder.mkdir()
    proc = subprocess.Popen(
        [str(tracer), str(executable), str(shim), str(cap)],
        cwd=folder, env={"PATH": "/usr/bin:/bin", "HOME": str(folder),
                         "LANG": "C", "XDG_CONFIG_HOME": str(folder)},
        stdout=subprocess.DEVNULL, stderr=subprocess.PIPE,
        stdin=subprocess.DEVNULL, start_new_session=True)
    try:
        _, stderr = proc.communicate(timeout=25)
        status = proc.returncode
    except subprocess.TimeoutExpired:
        os.killpg(proc.pid, signal.SIGKILL)
        _, stderr = proc.communicate()
        status = 124
    # Raw ASLR addresses never leave this function except as local computations.
    return parse_ptrace(stderr[:100000].decode("utf-8", errors="replace"),
                        cap, status)

def self_test():
    assert classify_address(0x1000, [(0x1000, 32768)])["relation"] == "inside_returned_64k_window"
    hit = classify_address(0x20000, [(0x1000, 32768)])
    assert hit["relation"] == "inside_advertised_but_unmapped_interval"
    assert hit["offset_from_window_bytes"] == 0x1f000
    assert classify_address(1, [(0x1000, 32768)])["relation"] == "outside_all_recorded_logical_windows"
    mock = ('divi_forensics_window base=0x70000000 logical_mib=32768 native_kib=64\n'
            'Program received signal SIGSEGV\n'
            '__FAULT_ADDR__$1 = 0x70020000\n'
            'rip            0x55555557a123\n'
            '=> 0x55555557a123:\tmov    (%rax),%rcx\n'
            '0x555555554000 0x555556000000 0xabc000 0x0 /tmp/chrome-headless-shell\n')
    parsed = analyze(mock, "window", "version", 2048, 0)
    assert parsed["fault"]["relation"] == "inside_advertised_but_unmapped_interval"
    assert parsed["rip_module_offset"] == "0x26123"
    assert "mov" in parsed["instruction"]
    assert parsed["signals_seen"] == ["SIGSEGV"]
    sample = ('923 --- SIGSEGV {si_signo=SIGSEGV, si_code=SEGV_MAPERR, '
              'si_addr=0x70020000} ---\\n')
    marks = 'divi_forensics_window base=0x70000000 logical_mib=32768 native_kib=64\\n'
    traced = trace_summary(sample, marks, "window", "version", 2048, 139)
    assert traced["first_sigsegv"]["code"] == "SEGV_MAPERR"
    assert traced["first_sigsegv"]["relation"]["relation"] == "inside_advertised_but_unmapped_interval"
    example = ("divi_forensics_window base=0x70000000 logical_mib=32768 native_kib=64\n"
               "ptrace_fault signal=SIGSEGV code=128 addr=0x0 rip=0x555555700000 "
               "module=chromium module_offset=0x1234 opcode_known=1 opcode=0x0102030405060708 rax=0x70020000 rbx=0x2 rcx=0x3 "
               "rdx=0x4 rdi=0x5 rsi=0x6\n")
    caught = parse_ptrace(example, 2048, 0)
    assert caught["signal_code"] == 128 and caught["kernel_fault_address_null"]
    assert caught["module_offset"] == "0x1234" and caught["rip_module"] == "chromium"
    assert caught["instruction_bytes_8"] == "0102030405060708"
    assert caught["rip_address_relation"]["relation"] == "outside_all_recorded_logical_windows"
    assert caught["rip_canonical_48bit"]
    assert not caught["rip_equals_rcx"]
    assert caught["stack_chromium_executable_candidates"] == []
    sample_stack = example + ("ptrace_stack_candidate index=0 module=chromium "
                              "module_offset=0x48df501\n"
                              "ptrace_stack_candidate index=3 module=chromium "
                              "module_offset=0x8406500\n")
    stack_caught = parse_ptrace(sample_stack, 2048, 0)
    assert stack_caught["stack_chromium_executable_candidates"] == [
        {"stack_word_index": 0, "module_offset": "0x48df501"},
        {"stack_word_index": 3, "module_offset": "0x8406500"}]
    assert caught["registers_in_fictional_intervals"]["rax"]["relation"] == "inside_advertised_but_unmapped_interval"
    origins = ("divi_forensics_window base=0x70000000 logical_mib=32768 native_kib=64 "
               "caller_module=chromium caller_offset=0x48df7b9\n"
               "divi_forensics_window base=0x70010000 logical_mib=4096 native_kib=64 "
               "caller_module=chromium caller_offset=0x48df407\n")
    matched = rip_window_provenance(0x70040000, origins)
    assert matched["candidate_count"] == 2
    assert matched["nearest"]["window_ordinal"] == 2
    assert matched["nearest"]["rip_offset_from_window_bytes"] == 0x30000
    assert matched["nearest"]["caller_module_offset"] == "0x48df407"
    assert not matched["nearest"]["in_actual_64k_mapping"]
    assert matched["equidistant_count"] == 1
    same_base = ("divi_forensics_window base=0x70000000 logical_mib=4096 native_kib=64 "
                 "caller_module=chromium caller_offset=0x48df407\n"
                 "divi_forensics_window base=0x70000000 logical_mib=32768 native_kib=64 "
                 "caller_module=chromium caller_offset=0x48df7b9\n")
    alias = rip_window_provenance(0x70030000, same_base)
    assert alias["candidate_count"] == alias["equidistant_count"] == 2
    assert alias["nearest"] is None
    assert [x["caller_module_offset"] for x in alias["candidates"]] == ["0x48df407", "0x48df7b9"]
    assert rip_window_provenance(0x1234, origins)["nearest"] is None
    assert canonical_address(0x00007FFFFFFFFFFF, 48)
    assert not canonical_address(0x0000800000000000, 48)
    print("chromium159_sigsegv_forensics_self_test=passed")


def main():
    if sys.argv[1:] == ["--self-test"]:
        self_test()
        return 0
    if len(sys.argv) != 1:
        return 64
    repo = Path.cwd()
    root = Path(os.environ["RUNNER_TEMP"]) / "chromium159-segv-forensics"
    root.mkdir(exist_ok=True)
    report = {"research_only": True, "hostinger_test": False,
              "browser_executable_unmodified": True,
              "method": "gdb_first_fault_on_stock_159_plus_tiny_shim",
              "results": [], "setup": "not_run"}
    report_dir = root / "report"
    report_dir.mkdir(exist_ok=True)
    try:
        check = subprocess.run(["gdb", "--version"], stdout=subprocess.DEVNULL,
                               stderr=subprocess.DEVNULL, check=False)
        if check.returncode:
            raise RuntimeError("gdb_unavailable")
        shim = root / "libwindow-forensics.so"
        subprocess.run(["cc", "-std=c11", "-O2", "-Wall", "-Wextra", "-Werror",
                        "-fPIC", "-shared", "-pthread", "-ldl",
                        str((repo / SHIM).resolve()), "-o", str(shim)],
                       stdout=subprocess.DEVNULL, check=True)
        executable = load_source().setup("official159", root, report).resolve()
        report["setup"] = "passed"
        for mode, kind, cap in CASES:
            result = run_gdb(executable, shim.resolve(), root, mode, kind, cap)
            report["results"].append(result)
            print("segv_forensics case=" + result["case"] +
                  " signal=" + ",".join(result["signals_seen"]) +
                  " mapped_windows=" + str(result["recorded_window_count"]) +
                  " fault_relation=" + result["fault"]["relation"] +
                  " rip_elf=" + str(result["rip_module_offset"]) +
                  " valid_png=" + str(result["valid_png"]).lower())
        tracer = root / "ptrace-first-fault"
        subprocess.run(["cc", "-std=c11", "-O2", "-Wall", "-Wextra",
                        "-Werror", str((repo / "scripts/chromium159-first-fault-ptrace.c").resolve()),
                        "-o", str(tracer)], check=True)
        report["ptrace_results"] = []
        for cap in LIMITS:
            item = run_ptrace(executable, shim.resolve(), tracer.resolve(), root, cap)
            report["ptrace_results"].append(item)
            print("native_ptrace case=" + item["case"] +
                  " captured=" + str(item["captured"]).lower() +
                  " signal=" + str(item.get("signal", "none")) +
                  " code=" + str(item.get("signal_code", "none")) +
                  " rip_module=" + str(item.get("rip_module", "none")) +
                  " rip_offset=" + str(item.get("module_offset", "none")) +
                  " rip_relation=" + str(item.get("rip_address_relation", {}).get("relation", "none")) +
                  " rip_canonical48=" + str(item.get("rip_canonical_48bit", "unknown")) +
                  " windows=" + str(item["recorded_window_count"]) +
                  " unique_window_caller=" +
                  str((item.get("rip_window_provenance", {}).get("nearest") or {}).get("caller_module_offset", "ambiguous")) +
                  " equidistant_candidates=" +
                  str(item.get("rip_window_provenance", {}).get("equidistant_count", 0)) +
                  " rip_equals_rcx=" + str(item.get("rip_equals_rcx", "unknown")) +
                  " chromium_stack_offsets=" +
                  ",".join(str(x["module_offset"]) for x in
                           item.get("stack_chromium_executable_candidates", [])[:5]))
        # Static disassembly of actual Chromium executable near the small,
        # sanitized set of repeated stack candidates; no browser compilation.
        site_sets = [
            {int(x["module_offset"], 16) for x in item.get("stack_chromium_executable_candidates", [])}
            for item in report["ptrace_results"] if item.get("captured")
        ]
        repeated_sites = sorted(set.intersection(*site_sets)) if site_sets else []
        report["stack_return_site_disassembly"] = bounded_stack_callsite_disassembly(
            executable, repeated_sites)
        for row in report["stack_return_site_disassembly"]:
            print("chromium_stack_disasm candidate=" + row["module_return_offset"] +
                  " status=" + row["status"])
        report["strace_results"] = []
        for mode, kind, cap in CASES:
            item = run_strace(executable, shim.resolve(), root, mode, kind, cap)
            report["strace_results"].append(item)
            fault = item["first_sigsegv"]
            print("kernel_trace case=" + item["case"] +
                  " events=" + ",".join(item["signals"]) +
                  " native_windows=" + str(item["recorded_window_count"]) +
                  " segv_code=" + (fault["code"] if fault else "none") +
                  " location=" + (fault["relation"]["relation"] if fault else "not_captured"))
    except Exception as exc:
        report["setup"] = "failed"
        report["error_class"] = type(exc).__name__
        raise
    finally:
        (report_dir / "results.json").write_text(json.dumps(report, indent=2, sort_keys=True) + "\n")
        if os.environ.get("GITHUB_STEP_SUMMARY"):
            with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as summary:
                summary.write("### Chromium 159 first SIGSEGV: actual pointer-vs-window correlation\n\n")
                for row in report["results"]:
                    summary.write(row["case"] + ": " +
                                  row["fault"]["relation"] + ", " +
                                  str(row["rip_module_offset"]) + "\n\n")
    return 0


if __name__ == "__main__":
    sys.exit(main())
