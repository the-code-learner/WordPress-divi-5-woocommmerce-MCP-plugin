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
        (runtime / "modules").mkdir()
        (runtime / "firmware").mkdir()
        qemu = shutil.which("qemu-system-x86_64")
        if not qemu:
            raise RuntimeError("qemu_binary_missing")
        binary = runtime / "bin/qemu-system-x86_64"
        shutil.copyfile(Path(qemu).resolve(), binary)
        binary.chmod(0o755)
        # Ubuntu 22.04 packages TCG accelerator operations as a dynamic
        # QEMU module. QEMU --version does NOT load it. The original bundle
        # copied only the main executable and ELF libraries; a GitHub runner
        # silently found this module in its system installation, whereas
        # Hostinger aborted at accel/accel-softmmu.c:82 (ops == NULL).
        module_name = "accel-tcg-x86_64.so"
        module_sources = [
            Path("/usr/lib/x86_64-linux-gnu/qemu") / module_name,
            Path("/usr/lib/qemu") / module_name,
        ]
        module_source = next((p for p in module_sources if p.is_file()), None)
        if module_source is None:
            module_source = next(iter(sorted(
                Path("/usr/lib").glob("*/qemu/" + module_name)
            )), None)
        if module_source is None or not module_source.is_file():
            raise RuntimeError("qemu_tcg_accel_module_missing")
        module = runtime / "modules" / module_name
        shutil.copyfile(module_source.resolve(), module)
        module.chmod(0o755)
        # A QEMU microvm requires PC BIOS firmware even for a host-provided
        # Linux kernel. The runner previously resolved bios-microvm.bin from
        # its system QEMU data directory while Hostinger has no such files.
        # Ship a fixed allowlist from the pinned runner; fail closed if the
        # required firmware is absent, never fetch a runtime download.
        firmware_candidates = {
            "bios-microvm.bin": [
                "/usr/share/qemu/bios-microvm.bin",
                "/usr/share/seabios/bios-microvm.bin",
            ],
            "linuxboot.bin": ["/usr/share/qemu/linuxboot.bin"],
            "linuxboot_dma.bin": ["/usr/share/qemu/linuxboot_dma.bin"],
            "kvmvapic.bin": ["/usr/share/qemu/kvmvapic.bin"],
            "qboot.rom": ["/usr/share/qemu/qboot.rom"],
        }
        firmware_manifest = {}
        for name, candidates in firmware_candidates.items():
            source = next((Path(p) for p in candidates if Path(p).is_file()), None)
            if source is None:
                if name == "bios-microvm.bin":
                    raise RuntimeError("qemu_microvm_bios_missing")
                continue
            resolved = source.resolve(strict=True)
            size = resolved.stat().st_size
            if size < 1024 or size > 4194304:
                raise RuntimeError("qemu_firmware_size_out_of_bounds")
            destination = runtime / "firmware" / name
            shutil.copyfile(resolved, destination)
            destination.chmod(0o644)
            firmware_manifest[name] = {
                "sha256": sha(destination), "bytes": destination.stat().st_size,
            }
        # Include the dependency closure of the module as well as that of
        # qemu-system-x86_64. This is a separate ELF object loaded by GLib,
        # so those DT_NEEDED libraries are not visible to ldd(qemu).
        paths = set()
        for artifact in (qemu, str(module_source)):
            ldd = subprocess.run(["ldd", artifact], check=True,
                                 text=True, capture_output=True).stdout
            if "not found" in ldd:
                raise RuntimeError("qemu_library_missing")
            paths.update(m.group(0) for m in
                         re.finditer(r"/[A-Za-z0-9_./+\-]+", ldd)
                         if Path(m.group(0)).is_file())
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
            'export QEMU_MODULE_DIR="$d/modules"\n'
            'exec "$d/lib/ld-linux-x86-64.so.2" --library-path "$d/lib" '
            '"$d/bin/qemu-system-x86_64" -L "$d/firmware" "$@"\n')
        launcher.chmod(0o755)
        (runtime / "manifest.json").write_text(json.dumps({
            "binary_sha256": sha(binary), "libraries": manifest,
            "accelerator_modules": {module_name: {
                "sha256": sha(module), "bytes": module.stat().st_size,
            }},
            "firmware_files": firmware_manifest,
            "source": "Ubuntu 22.04 pinned CI",
        }, sort_keys=True, indent=2)+"\n")
        env = {"PATH":"/usr/bin:/bin", "HOME":"/tmp", "LANG":"C"}
        p = subprocess.run([str(launcher), "--version"], env=env, text=True,
                           capture_output=True, timeout=30, check=True)
        if "QEMU emulator version" not in p.stdout:
            raise RuntimeError("private_qemu_start_failed")
        # A real paused QEMU startup MUST succeed with the bundled module.
        # Merely inspecting --version would miss the original Hostinger bug.
        paused = subprocess.run([
            "timeout", "--signal=TERM", "--kill-after=2s", "4s",
            str(launcher), "-machine", "none", "-nodefaults",
            "-nic", "none", "-display", "none", "-monitor", "none", "-S",
        ], env=env, text=True, capture_output=True, timeout=12)
        if paused.returncode != 124:
            raise RuntimeError("private_qemu_accel_module_start_failed")
        for name, info in manifest.items():
            if sha(runtime / "lib" / name) != info["sha256"]:
                raise RuntimeError("library_hash_invalid")
        if sha(module) != sha(module_source.resolve()):
            raise RuntimeError("qemu_accel_module_hash_invalid")
        for name, info in firmware_manifest.items():
            file = runtime / "firmware" / name
            if file.stat().st_size != info["bytes"] or sha(file) != info["sha256"]:
                raise RuntimeError("qemu_private_firmware_hash_invalid")
        data.update({"packaging_pass": True,
                     "tcg_accelerator_module_bundled": True,
                     "private_microvm_bios_bundled": True,
                     "firmware_count": len(firmware_manifest),
                     "tcg_accelerator_module_bytes": module.stat().st_size,
                     "private_paused_qemu_started": True,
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
