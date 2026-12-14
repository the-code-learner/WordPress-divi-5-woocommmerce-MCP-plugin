#!/usr/bin/env python3
"""Derive a deterministic, runtime-only Chromium/QEMU ZIP from official beta.142.

Only the already published, SHA-256-pinned beta.142 full ZIP may be the source.
No network, no plugins, no client-provided checksum, no path traversal, no
symlinks, bounded member sizes, streaming decompression/recompression.
The resulting runtime asset can be uploaded *once* to that same official beta
release after its digest has been independently reviewed and pinned.
"""
from __future__ import annotations

import hashlib
import json
from pathlib import Path
import re
import stat
import sys
import zipfile

SOURCE_SIZE = 195546649
SOURCE_SHA256 = "327ab05639e2cd59f3c69ba15fc4c745a460116a9e7fa762199f47a13118c120"
PREFIX = "mcp-bridge-for-divi-woocommerce/browser/qemu-chromium159/"
TOP = "mcp-bridge-for-divi-woocommerce/"
ABI = "chromium159-cdp-fullpage-v1"
REQUIRED = {
    "guest-root.qcow2", "guest-vmlinuz", "guest-small.cpio.gz",
    "host-capabilities", "host-loopback-relay", "qemu/run-qemu",
    "qemu/bin/qemu-system-x86_64", "qemu/lib/ld-linux-x86-64.so.2",
    "qemu/manifest.json", "qemu/modules/accel-tcg-x86_64.so",
    "qemu/firmware/bios-microvm.bin",
}
MAX_TOTAL = 1_500_000_000
MAX_MEMBER = 750_000_000
MAX_MEMBERS = 20_000
CHUNK = 1024 * 1024


def digest(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(CHUNK), b""):
            h.update(chunk)
    return h.hexdigest()


def validate_source(source: Path) -> list[zipfile.ZipInfo]:
    if not source.is_file() or source.is_symlink() or source.stat().st_size != SOURCE_SIZE:
        raise ValueError("the immutable official beta.142 ZIP must be supplied")
    if digest(source) != SOURCE_SHA256:
        raise ValueError("source ZIP SHA-256 disagrees with official release")
    selected: list[zipfile.ZipInfo] = []
    seen: set[str] = set()
    total = 0
    with zipfile.ZipFile(source) as archive:
        members = archive.infolist()
        if len(members) > MAX_MEMBERS:
            raise ValueError("unbounded source member count")
        for entry in members:
            name = entry.filename
            parts = name.split("/")
            if (not name.startswith(TOP) or "\\" in name
                    or any(p in (".", "..") for p in parts)
                    or name in seen or name.startswith("/")):
                raise ValueError("unsafe or duplicate source entry")
            seen.add(name)
            mode = stat.S_IFMT(entry.external_attr >> 16)
            if mode not in (0, stat.S_IFDIR, stat.S_IFREG):
                raise ValueError("symlink or special source entry")
            if entry.is_dir():
                if mode not in (0, stat.S_IFDIR):
                    raise ValueError("directory with invalid mode")
                continue
            if mode == stat.S_IFDIR or entry.file_size < 0 or entry.file_size > MAX_MEMBER:
                raise ValueError("source entry exceeds file limits")
            if not name.startswith(PREFIX):
                continue
            rel = name[len(PREFIX):]
            if entry.file_size == 0:
                raise ValueError('empty runtime member')
            if not re.fullmatch(r"[a-zA-Z0-9._/-]{1,200}", rel) or any(
                p in ("", ".", "..") for p in rel.split("/")
            ):
                raise ValueError("unsafe QEMU runtime member")
            selected.append(entry)
            total += entry.file_size
            if len(selected) > 2000 or total > MAX_TOTAL:
                raise ValueError("QEMU runtime exceeds bound")
        if not REQUIRED.issubset({e.filename[len(PREFIX):] for e in selected}):
            raise ValueError("official ZIP missing a required Chromium/QEMU component")
    return sorted(selected, key=lambda e: e.filename)


def derive(source: Path, output: Path, metadata: Path) -> dict:
    entries = validate_source(source)
    if output.exists() or output.is_symlink() or metadata.exists() or metadata.is_symlink():
        raise ValueError("do not overwrite existing output")
    output.parent.mkdir(parents=True, exist_ok=True)
    metadata.parent.mkdir(parents=True, exist_ok=True)
    index: dict[str, dict[str, int | str]] = {}
    try:
        with zipfile.ZipFile(source, "r") as original, zipfile.ZipFile(
            output, "w", compression=zipfile.ZIP_DEFLATED,
            compresslevel=6, allowZip64=True
        ) as runtime:
            for src in entries:
                rel = src.filename[len(PREFIX):]
                # Stable and intentionally fixed timestamps, permissions and
                # ZIP entry order; no host filesystem metadata leaks.
                info = zipfile.ZipInfo(rel, date_time=(1980, 1, 1, 0, 0, 0))
                info.create_system = 3
                executable = rel in {
                    "qemu/run-qemu", "qemu/bin/qemu-system-x86_64",
                    "qemu/lib/ld-linux-x86-64.so.2", "host-capabilities",
                    "host-loopback-relay",
                }
                info.external_attr = ((stat.S_IFREG | (0o700 if executable else 0o600)) << 16)
                info.compress_type = zipfile.ZIP_DEFLATED
                info._compresslevel = 6
                h = hashlib.sha256()
                count = 0
                with original.open(src, "r") as reader, runtime.open(info, "w") as writer:
                    while True:
                        block = reader.read(CHUNK)
                        if not block:
                            break
                        count += len(block)
                        if count > src.file_size:
                            raise ValueError("source member grew during streaming")
                        h.update(block)
                        writer.write(block)
                if count != src.file_size:
                    raise ValueError("source member size changed")
                index[rel] = {
                    "bytes": count,
                    "sha256": h.hexdigest(),
                    "crc32": f"{src.CRC:08x}",
                }
        result = {
            "format": 1,
            "guest_abi": ABI,
            "source_release": "v1.4.0-beta.142",
            "source_zip_sha256": SOURCE_SHA256,
            "runtime_zip_sha256": digest(output),
            "runtime_zip_bytes": output.stat().st_size,
            "runtime_files": index,
        }
        metadata.write_text(json.dumps(result, sort_keys=True, indent=2) + "\n")
        return result
    except Exception:
        output.unlink(missing_ok=True)
        metadata.unlink(missing_ok=True)
        raise


if __name__ == "__main__":
    if len(sys.argv) != 4:
        raise SystemExit("usage: derive-pinned-qemu-runtime.py OFFICIAL_BETA142_ZIP RUNTIME_ZIP METADATA_JSON")
    result = derive(Path(sys.argv[1]), Path(sys.argv[2]), Path(sys.argv[3]))
    print("PINNED_QEMU_RUNTIME_DERIVED sha256=" + result["runtime_zip_sha256"]
          + " bytes=" + str(result["runtime_zip_bytes"])
          + " abi=" + result["guest_abi"])
