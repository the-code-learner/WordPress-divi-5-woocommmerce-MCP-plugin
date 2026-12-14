#!/usr/bin/env python3
"""Offline, no-network smoke test for experimental split QEMU assets."""
import importlib.util
from pathlib import Path
import stat
import tempfile
import warnings
import zipfile

root = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location("split_qemu", root / "scripts/split-qemu-browser-assets.py")
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


def fixture(location):
    plugin = location / module.SLUG
    (plugin / "src").mkdir(parents=True)
    (plugin / "src/Version.php").write_text(
        "<?php\nfinal class Version { public const NUMBER = '1.4.0-beta.142'; }\n"
    )
    (plugin / "divi-5-woocommerce-mcp.php").write_text("<?php\n")
    for entry in module.REQUIRED:
        path = plugin / module.RUNTIME / entry
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(b"fixture:" + entry.encode() * 4)
    with zipfile.ZipFile(location / (module.SLUG + ".zip"), "w") as archive:
        for path in module.files(plugin):
            archive.write(path, path.relative_to(location).as_posix())
    return plugin


with tempfile.TemporaryDirectory(prefix="divi-qemu-split-") as dirname:
    build = Path(dirname)
    stage = fixture(build)
    metadata = module.split(build)
    slim = build / (module.SLUG + "-slim-EXPERIMENTAL.zip")
    runtime = build / (module.SLUG + "-runtime-EXPERIMENTAL.zip")
    with zipfile.ZipFile(slim) as z:
        assert all("qemu-chromium159" not in p for p in z.namelist())
        assert module.SLUG + "/src/Version.php" in z.namelist()
    with zipfile.ZipFile(runtime) as z:
        assert len(z.namelist()) == len(module.REQUIRED)
        assert module.RUNTIME.name + "/guest-root.qcow2" in z.namelist()
    assert metadata["guest_abi"] == module.ABI
    assert metadata["published"] is False
    assert metadata["installable_without_verified_runtime"] is False
    assert len(metadata["runtime_files"]) == len(module.REQUIRED)
    try:
        module.split(build)
        raise AssertionError("existing assets must not be overwritten")
    except ValueError:
        pass

with tempfile.TemporaryDirectory(prefix="divi-qemu-split-") as dirname:
    build = Path(dirname)
    stage = fixture(build)
    (stage / module.RUNTIME / "guest-root.qcow2").unlink()
    try:
        module.split(build)
        raise AssertionError("missing guest disk must fail")
    except ValueError:
        pass

with tempfile.TemporaryDirectory(prefix="divi-qemu-split-") as dirname:
    build = Path(dirname)
    stage = fixture(build)
    guest = stage / module.RUNTIME / "guest-root.qcow2"
    guest.unlink()
    guest.symlink_to(stage / "src/Version.php")
    try:
        module.split(build)
        raise AssertionError("symlink runtime must fail")
    except ValueError:
        pass

# Derivatives must be bound to the exact complete archive, not merely to
# whichever mutable stage tree happens to accompany that archive.
for failure in ("stage_tampered", "archive_extra", "archive_traversal",
                "archive_duplicate", "archive_symlink", "archive_missing"):
    with tempfile.TemporaryDirectory(prefix="divi-qemu-split-") as dirname:
        build = Path(dirname)
        stage = fixture(build)
        full = build / (module.SLUG + ".zip")
        guest = stage / module.RUNTIME / "guest-root.qcow2"
        if failure == "stage_tampered":
            guest.write_bytes(b"modified runtime, same source ZIP")
        elif failure == "archive_missing":
            with zipfile.ZipFile(full, "w") as archive:
                for path in module.files(stage):
                    if path != guest:
                        archive.write(path, path.relative_to(build).as_posix())
        else:
            with zipfile.ZipFile(full, "a") as archive:
                if failure == "archive_extra":
                    archive.writestr(module.SLUG + "/extra-runtime", b"untrusted")
                elif failure == "archive_traversal":
                    archive.writestr(module.SLUG + "/../escape", b"untrusted")
                elif failure == "archive_duplicate":
                    with warnings.catch_warnings():
                        warnings.simplefilter("ignore", UserWarning)
                        archive.writestr(module.SLUG + "/src/Version.php", b"override")
                elif failure == "archive_symlink":
                    entry = zipfile.ZipInfo(module.SLUG + "/linked-binary")
                    entry.create_system = 3
                    entry.external_attr = (stat.S_IFLNK | 0o777) << 16
                    archive.writestr(entry, b"/etc/passwd")
        try:
            module.split(build)
            raise AssertionError(f"untrusted source must fail: {failure}")
        except ValueError:
            pass
        assert not (build / (module.SLUG + "-slim-EXPERIMENTAL.zip")).exists()
        assert not (build / (module.SLUG + "-runtime-EXPERIMENTAL.zip")).exists()

print("OFFLINE_QEMU_SPLIT_ASSET_SMOKE_PASS")
