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
import stat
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



def validate_full_zip(full: Path, stage: Path, staged: list[Path]) -> None:
    """Prove that the source ZIP and stage contain the same trusted bytes.

    The digest of a *present* full ZIP alone proves nothing about the staged
    data. Refuse mismatched entries, duplicate names, links and traversal
    before producing derived artifacts that an installer might later trust.
    """
    expected = {
        (SLUG + "/" + path.relative_to(stage).as_posix()): path
        for path in staged
    }
    found: set[str] = set()
    seen_names: set[str] = set()
    with zipfile.ZipFile(full, "r") as archive:
        members = archive.infolist()
        if len(members) > 20000:
            raise ValueError("unbounded source archive")
        for entry in members:
            name = entry.filename
            parts = name.split("/")
            if (not name.startswith(SLUG + "/") or "\\" in name
                    or any(p in (".", "..") for p in parts)
                    or name.startswith("/") or name in seen_names
                    or entry.flag_bits & 1):
                raise ValueError("unsafe or duplicate entry in source ZIP")
            seen_names.add(name)
            mode = stat.S_IFMT(entry.external_attr >> 16)
            if mode not in (0, stat.S_IFDIR, stat.S_IFREG):
                raise ValueError("special file or symlink in source ZIP")
            if entry.is_dir():
                if mode not in (0, stat.S_IFDIR):
                    raise ValueError("file mode mismatch in source ZIP")
                continue
            if mode == stat.S_IFDIR or name not in expected:
                raise ValueError("unexpected file in source ZIP")
            path = expected[name]
            if entry.file_size != path.stat().st_size:
                raise ValueError("source ZIP and stage file length mismatch")
            h = hashlib.sha256()
            with archive.open(entry) as reader:
                for chunk in iter(lambda: reader.read(4 * 1024 * 1024), b""):
                    h.update(chunk)
            if h.hexdigest() != digest(path):
                raise ValueError("source ZIP and stage digest mismatch")
            found.add(name)
    if found != set(expected):
        raise ValueError("source ZIP omits staged files")


def split(build_dir: Path) -> dict:
    build_dir = build_dir.resolve(strict=True)
    stage = build_dir / SLUG
    runtime = stage / RUNTIME
    full = build_dir / (SLUG + ".zip")
    if (not stage.is_dir() or not runtime.is_dir() or not full.is_file()
            or stage.is_symlink() or runtime.is_symlink() or full.is_symlink()):
        raise ValueError("verified full plugin stage and ZIP required")
    staged = files(stage)
    validate_full_zip(full, stage, staged)
    if any(not (runtime / f).is_file() for f in REQUIRED):
        raise ValueError("incomplete QEMU/Chromium distribution")
    version_file = stage / "src/Version.php"
    version = re.search(r"const NUMBER = '([^']+)';", version_file.read_text())
    if not version or not re.fullmatch(r"\d+\.\d+\.\d+(?:-beta\.\d+)?", version.group(1)):
        raise ValueError("invalid plugin version metadata")

    runtime_files = [p for p in staged if RUNTIME in p.relative_to(stage).parents]
    plugin_files = [p for p in staged if p not in runtime_files]
    if not runtime_files or not plugin_files:
        raise ValueError("cannot split empty runtime or plugin")
    slim_zip = build_dir / (SLUG + "-slim-EXPERIMENTAL.zip")
    runtime_zip = build_dir / (SLUG + "-runtime-EXPERIMENTAL.zip")
    metadata_path = build_dir / (SLUG + "-split-metadata-EXPERIMENTAL.json")
    if any(out.exists() for out in (slim_zip, runtime_zip, metadata_path)):
        raise ValueError("refusing to overwrite pre-existing split artifact")
    for out, selected, relative_root in (
        (slim_zip, plugin_files, stage.parent),
        (runtime_zip, runtime_files, runtime.parent),
    ):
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
    metadata_path.write_text(json.dumps(manifest, indent=2, sort_keys=True) + "\n")
    return manifest


if __name__ == "__main__":
    if len(sys.argv) != 2:
        raise SystemExit("usage: split-qemu-browser-assets.py <trusted-CI-build-dir>")
    result = split(Path(sys.argv[1]))
    print("EXPERIMENTAL_QEMU_SPLIT_CREATED runtime_bytes=%d slim_bytes=%d" %
          (result["runtime_zip_bytes"], result["slim_zip_bytes"]))
