#!/usr/bin/env python3
"""Build EXPERIMENTAL, separate code/runtime ZIPs from one trusted CI stage.

Neither output is published or installed automatically. A slim WordPress ZIP
must not replace the full release until the private runtime installer has
installed and verified a compatible guest (issue #224).
"""
from __future__ import annotations

import hashlib
import json
from pathlib import Path
import re
import sys
import zipfile

SLUG = "mcp-bridge-for-divi-woocommerce"
RUNTIME = Path("browser/qemu-chromium159")
ABI = "chromium159-cdp-fullpage-v1"
REQUIRED = (
    "guest-root.qcow2", "guest-vmlinuz", "guest-small.cpio.gz",
    "host-capabilities", "host-loopback-relay", "qemu/run-qemu",
    "qemu/bin/qemu-system-x86_64", "qemu/lib/ld-linux-x86-64.so.2",
    "qemu/manifest.json", "qemu/modules/accel-tcg-x86_64.so",
    "qemu/firmware/bios-microvm.bin",
)


def digest(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(4 * 1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()


def files(root: Path) -> list[Path]:
    result: list[Path] = []
    for path in sorted(root.rglob("*")):
        if path.is_symlink():
            raise ValueError("symlink not allowed in distribution")
        if path.is_file():
            result.append(path)
    return result


def split(build_dir: Path) -> dict:
    build_dir = build_dir.resolve(strict=True)
    stage = build_dir / SLUG
    runtime = stage / RUNTIME
    full = build_dir / (SLUG + ".zip")
    if not stage.is_dir() or not runtime.is_dir() or not full.is_file():
        raise ValueError("verified full plugin stage and ZIP required")
    if any(not (runtime / f).is_file() for f in REQUIRED):
        raise ValueError("incomplete QEMU/Chromium distribution")
    version_file = stage / "src/Version.php"
    version = re.search(r"const NUMBER = '([^']+)';", version_file.read_text())
    if not version or not re.fullmatch(r"\d+\.\d+\.\d+(?:-beta\.\d+)?", version.group(1)):
        raise ValueError("invalid plugin version metadata")

    staged = files(stage)
    runtime_files = [p for p in staged if RUNTIME in p.relative_to(stage).parents]
    plugin_files = [p for p in staged if p not in runtime_files]
    if not runtime_files or not plugin_files:
        raise ValueError("cannot split empty runtime or plugin")
    slim_zip = build_dir / (SLUG + "-slim-EXPERIMENTAL.zip")
    runtime_zip = build_dir / (SLUG + "-runtime-EXPERIMENTAL.zip")
    for out, selected, relative_root in (
        (slim_zip, plugin_files, stage.parent),
        (runtime_zip, runtime_files, runtime.parent),
    ):
        if out.exists():
            raise ValueError("refusing to overwrite pre-existing split artifact")
        with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED,
                             compresslevel=6, allowZip64=True) as archive:
            for path in selected:
                archive.write(path, path.relative_to(relative_root).as_posix())
    file_index = {
        p.relative_to(runtime).as_posix(): {
            "bytes": p.stat().st_size,
            "sha256": digest(p),
        }
        for p in runtime_files
    }
    manifest = {
        "format": 1,
        "plugin_version": version.group(1),
        "guest_abi": ABI,
        "source_full_zip_sha256": digest(full),
        "runtime_zip_sha256": digest(runtime_zip),
        "slim_zip_sha256": digest(slim_zip),
        "runtime_files": file_index,
        "runtime_zip_bytes": runtime_zip.stat().st_size,
        "slim_zip_bytes": slim_zip.stat().st_size,
        "published": False,
        "installable_without_verified_runtime": False,
    }
    metadata_path = build_dir / (SLUG + "-split-metadata-EXPERIMENTAL.json")
    if metadata_path.exists():
        raise ValueError("refusing existing split metadata")
    metadata_path.write_text(json.dumps(manifest, indent=2, sort_keys=True) + "\n")
    return manifest


if __name__ == "__main__":
    if len(sys.argv) != 2:
        raise SystemExit("usage: split-qemu-browser-assets.py <trusted-CI-build-dir>")
    result = split(Path(sys.argv[1]))
    print("EXPERIMENTAL_QEMU_SPLIT_CREATED runtime_bytes=%d slim_bytes=%d" %
          (result["runtime_zip_bytes"], result["slim_zip_bytes"]))
