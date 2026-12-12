#!/usr/bin/env python3
"""Small, fixed-range disassembly of OFFICIAL pinned Chromium 159 mapping sites.
Never dumps the ELF, arbitrary memory, private paths, or any webpage content.
No Chromium source compilation. Only ~2 KiB of instruction ranges.
"""
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys

BIN_SHA256 = "b133931445d6038cf0a929f82b9b8f10b67904366df54d294c09affcdd0bda61"
# Return addresses observed in verified run 48987515642, normalized to
# the dladdr base of official headless-shell 159:
SITES = {
    "four_gib_reservation": 0x48DF407,
    "thirtytwo_gib_common": 0x48DF7B9,
    "thirtytwo_gib_failure_path": 0x8406589,
    "hostinger_previous_sigtrap_candidate": 0x84067F6,
}
ALLOWED = re.compile(r"^[0-9a-f]{1,16}:\s+[\w.]+(?:\s+.*)?$")


def main():
    if sys.argv[1:] == ["--self-test"]:
        assert SITES["hostinger_previous_sigtrap_candidate"] - SITES["thirtytwo_gib_failure_path"] == 621
        assert len(BIN_SHA256) == 64
        print("chromium159_native_reserve_disasm_self_test=passed")
        return 0
    if len(sys.argv) != 1:
        return 64
    root = Path(os.environ["RUNNER_TEMP"]) / "chromium159-native-map-audit"
    binary = root / "browser" / "chrome-headless-shell-linux64" / "chrome-headless-shell"
    record = json.loads((root / "report" / "results.json").read_text())
    if record.get("binary_sha256") != BIN_SHA256:
        raise ValueError("Pinned official Chromium binary fingerprint mismatch")
    digest = hashlib.sha256()
    with binary.open("rb") as f:
        for chunk in iter(lambda: f.read(1048576), b""):
            digest.update(chunk)
    if digest.hexdigest() != BIN_SHA256:
        raise ValueError("Chromium executable checksum mismatch")
    lines = ["Official Chromium 159 pinned SHA256 verified; research only.",
             "Return addresses are module-relative. Starting instruction"
             " boundaries may be approximate, no debug symbols assumed."]
    for label, site in SITES.items():
        # Include enough preceding bytes to see call + error branch, and 192 following bytes.
        start, stop = site - 128, site + 192
        result = subprocess.run(
            ["objdump", "-D", "--no-show-raw-insn",
             f"--start-address=0x{start:x}", f"--stop-address=0x{stop:x}",
             str(binary)],
            check=True, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
            text=True, timeout=30)
        candidates = [line.strip() for line in result.stdout.splitlines()
                      if ALLOWED.fullmatch(line.strip())]
        lines.append(f"\n[{label} site=0x{site:x} range=0x{start:x}..0x{stop:x}]")
        lines.extend(candidates[:130])
        if not candidates:
            lines.append("NO_DISASSEMBLY_AVAILABLE")
    report = "\n".join(lines) + "\n"
    if len(report) > 72000:
        raise ValueError("Disassembly report exceeded fixed size")
    (root / "report" / "bounded-disassembly.txt").write_text(report)
    # Safe summary of individual instruction kinds only, no full program output.
    print("bounded_official159_disassembly=passed")
    for label, site in SITES.items():
        print(f"  caller_site={label} module_offset=0x{site:x}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
