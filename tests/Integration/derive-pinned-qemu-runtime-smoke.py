#!/usr/bin/env python3
"""Offline deterministic test of deriving Chromium/QEMU from an immutable ZIP."""
from __future__ import annotations

import hashlib
import importlib.util
from pathlib import Path
import stat
import tempfile
import zipfile


spec = importlib.util.spec_from_file_location(
    "derive_qemu", Path(__file__).resolve().parents[2] /
    "scripts/derive-pinned-qemu-runtime.py"
)
assert spec and spec.loader
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


def write_fixture(path: Path, *, missing: str = "", corrupt: bool = False,
                  link: bool = False) -> None:
    with zipfile.ZipFile(path, "w", zipfile.ZIP_DEFLATED) as z:
        z.writestr("mcp-bridge-for-divi-woocommerce/empty-plugin.txt", b"")
        for item in sorted(mod.REQUIRED):
            if item == missing:
                continue
            z.writestr(mod.PREFIX + item, b"official-QEMU-fixture-" + item.encode() * 4)
        if corrupt:
            z.writestr(mod.PREFIX + "../traversal", b"escape")
        if link:
            info = zipfile.ZipInfo(mod.PREFIX + "bad-symlink")
            info.create_system = 3
            info.external_attr = (stat.S_IFLNK | 0o777) << 16
            z.writestr(info, b"../../etc/passwd")


def checked_fixture(path: Path) -> None:
    mod.SOURCE_SIZE = path.stat().st_size
    mod.SOURCE_SHA256 = hashlib.sha256(path.read_bytes()).hexdigest()


with tempfile.TemporaryDirectory(prefix="qemu-runtime-derivation-") as work:
    root = Path(work)
    trusted = root / "trusted.zip"
    write_fixture(trusted)
    checked_fixture(trusted)
    result1 = mod.derive(trusted, root / "out1.zip", root / "out1.json")
    result2 = mod.derive(trusted, root / "out2.zip", root / "out2.json")
    assert result1 == result2
    assert (root / "out1.zip").read_bytes() == (root / "out2.zip").read_bytes()
    assert result1["guest_abi"] == mod.ABI
    assert set(result1["runtime_files"]) == mod.REQUIRED
    assert all(len(entry["sha256"]) == 64 for entry in result1["runtime_files"].values())
    with zipfile.ZipFile(root / "out1.zip") as z:
        assert set(z.namelist()) == mod.REQUIRED
        for member in z.infolist():
            assert member.date_time == (1980, 1, 1, 0, 0, 0)
            assert not member.is_dir()
    original_sha = mod.SOURCE_SHA256
    mod.SOURCE_SHA256 = "0" * 64
    try:
        try:
            mod.validate_source(trusted)
            raise AssertionError("an untrusted source digest must fail")
        except ValueError:
            pass
    finally:
        mod.SOURCE_SHA256 = original_sha

    for suffix, kwargs in (
        ("missing", {"missing": "guest-root.qcow2"}),
        ("traversal", {"corrupt": True}),
        ("symlink", {"link": True}),
    ):
        candidate = root / (suffix + ".zip")
        write_fixture(candidate, **kwargs)
        checked_fixture(candidate)
        try:
            mod.validate_source(candidate)
            raise AssertionError("unsafe fixture accepted: " + suffix)
        except ValueError:
            pass
    print("PINNED_RUNTIME_DERIVATION_OFFLINE_PASS deterministic_zip_crc_sha_path_guard")
