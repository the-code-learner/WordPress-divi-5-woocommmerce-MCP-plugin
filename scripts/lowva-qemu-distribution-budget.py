#!/usr/bin/env python3
"""Measure distribution geometry without uploading WordPress user data or VMs."""
import gzip
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import time

def main():
    root = Path(os.environ["RUNNER_TEMP"])
    browser = root / "lowva-qemu-chromium159"
    disk = browser / "guest-root.ext4"
    portable = root / "lowva-portable-qemu"
    report = root / "lowva-qemu-distribution-budget.json"
    if not disk.is_file() or disk.is_symlink() or not (portable / "manifest.json").is_file():
        raise RuntimeError("expected_offline_browser_rootfs_or_qemu_runtime_missing")
    meta = disk.stat()
    if meta.st_size != 1536 * 1048576:
        raise ValueError("unexpected_guest_disk_virtual_capacity")
    data = {"research_only": True, "browser_modified": False,
            "shipped_to_wordpress": False,
            "guest_disk_virtual_bytes": meta.st_size,
            "guest_disk_host_allocated_bytes": meta.st_blocks * 512,
            "compression_level": 1}
    archive = root / "research-qemu-ext4-image.gz"
    tarball = root / "research-qemu-runtime.tar.gz"
    try:
        started = time.monotonic()
        # Stream sparse guest file: the resulting image is NOT uploaded.
        with disk.open("rb") as src, gzip.open(archive, "wb", compresslevel=1) as out:
            shutil.copyfileobj(src, out, length=1048576)
        data["guest_disk_gzip_bytes"] = archive.stat().st_size
        data["guest_disk_gzip_seconds"] = round(time.monotonic()-started, 2)
        with tarball.open("wb") as fd:
            p = subprocess.run(["tar", "-czf", "-", "--directory", str(portable),
                                "bin", "lib", "run-qemu", "manifest.json"],
                               stdout=fd, timeout=160)
        if p.returncode:
            raise RuntimeError("portable_qemu_tar_compression_failed")
        data["portable_qemu_tar_gzip_bytes"] = tarball.stat().st_size
        data["estimated_incremental_release_bytes"] = (
            data["guest_disk_gzip_bytes"] + data["portable_qemu_tar_gzip_bytes"])
        print("portable_distribution_budget guest_virtual_bytes=%d guest_allocated_bytes=%d "
              "compressed_guest_bytes=%d compressed_qemu_bytes=%d total_bytes=%d" %
              (data["guest_disk_virtual_bytes"],
               data["guest_disk_host_allocated_bytes"],
               data["guest_disk_gzip_bytes"],
               data["portable_qemu_tar_gzip_bytes"],
               data["estimated_incremental_release_bytes"]))
    finally:
        archive.unlink(missing_ok=True)
        tarball.unlink(missing_ok=True)
        report.write_text(json.dumps(data, sort_keys=True, indent=2) + "\n")

if __name__ == "__main__":
    sys.exit(main())
