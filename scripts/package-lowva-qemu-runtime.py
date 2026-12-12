#!/usr/bin/env python3
"""Build a CI-only portable QEMU with its GNU ELF dependency closure."""
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys

def sha(path):
    h = hashlib.sha256()
    with Path(path).open("rb") as f:
        for chunk in iter(lambda: f.read(1048576), b""):
            h.update(chunk)
    return h.hexdigest()

def main(runtime, report):
    runtime, report = Path(runtime), Path(report)
    report.parent.mkdir(parents=True, exist_ok=True)
    data = {"research_only": True, "packaging_pass": False,
            "browser_modified": False, "installed_on_hostinger": False}
    try:
        if runtime.exists():
            raise ValueError("refuse_existing_runtime")
        (runtime / "lib").mkdir(parents=True)
        (runtime / "bin").mkdir()
        qemu = shutil.which("qemu-system-x86_64")
        if not qemu:
            raise RuntimeError("qemu_binary_missing")
        binary = runtime / "bin/qemu-system-x86_64"
        shutil.copyfile(Path(qemu).resolve(), binary)
        binary.chmod(0o755)
        ldd = subprocess.run(["ldd", qemu], check=True,
                             text=True, capture_output=True).stdout
        if "not found" in ldd:
            raise RuntimeError("qemu_library_missing")
        paths = {m.group(0) for m in re.finditer(r"/[A-Za-z0-9_./+\-]+", ldd)
                 if Path(m.group(0)).is_file()}
        loader = Path("/lib64/ld-linux-x86-64.so.2")
        if not loader.is_file():
            raise RuntimeError("loader_missing")
        paths.add(str(loader))
        manifest = {}
        for src in sorted(paths):
            name = Path(src).name
            dest = runtime / "lib" / name
            dig = sha(Path(src).resolve())
            if dest.exists():
                if sha(dest) != dig:
                    raise RuntimeError("soname_collision")
                continue
            shutil.copyfile(Path(src).resolve(), dest)
            dest.chmod(0o755)
            manifest[name] = {"sha256": dig, "bytes": dest.stat().st_size}
        for required in ("libc.so.6", "ld-linux-x86-64.so.2"):
            if not (runtime / "lib" / required).is_file():
                raise RuntimeError("private_glibc_incomplete")
        launcher = runtime / "run-qemu"
        launcher.write_text('#!/bin/sh\nset -eu\n'
            'd="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd -P)"\n'
            'exec "$d/lib/ld-linux-x86-64.so.2" --library-path "$d/lib" '
            '"$d/bin/qemu-system-x86_64" "$@"\n')
        launcher.chmod(0o755)
        (runtime / "manifest.json").write_text(json.dumps({
            "binary_sha256": sha(binary), "libraries": manifest,
            "source": "Ubuntu 22.04 pinned CI",
        }, sort_keys=True, indent=2)+"\n")
        env = {"PATH":"/usr/bin:/bin", "HOME":"/tmp", "LANG":"C"}
        p = subprocess.run([str(launcher), "--version"], env=env, text=True,
                           capture_output=True, timeout=30, check=True)
        if "QEMU emulator version" not in p.stdout:
            raise RuntimeError("private_qemu_start_failed")
        for name, info in manifest.items():
            if sha(runtime / "lib" / name) != info["sha256"]:
                raise RuntimeError("library_hash_invalid")
        data.update({"packaging_pass": True,
                     "library_count": len(manifest),
                     "qemu_binary_bytes": binary.stat().st_size,
                     "qemu_library_bytes": sum(x["bytes"] for x in manifest.values()),
                     "sha256_manifest_verified": True,
                     "portable_qemu_version_passed": True})
        print("portable_qemu_private_loader_pass libs=%d bytes=%d" %
              (data["library_count"], data["qemu_binary_bytes"] +
               data["qemu_library_bytes"]))
    except Exception as exc:
        data["error_class"] = type(exc).__name__
        data["error_code"] = str(exc).split(":")[0][:100]
        raise
    finally:
        report.write_text(json.dumps(data, sort_keys=True, indent=2)+"\n")

if __name__ == "__main__":
    if len(sys.argv) != 3:
        raise SystemExit("usage: script.py <runtime> <report>")
    main(sys.argv[1], sys.argv[2])
