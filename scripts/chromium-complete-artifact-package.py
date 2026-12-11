#!/usr/bin/env python3
"""Package *complete* Chromium 159 research runtime from an actual source build.

Unlike old CI's status-only artifact, this contains headless_shell ELF,
resource files and bundled matching Ubuntu 22.04 GNU loader/shared libraries.
It is NOT a WordPress release or an approved sandbox configuration.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tarfile
import tempfile

PIN = "feb46ee808abee961e9321277b70b55697d3f8ad"
INTERP = "/__mcp_bridge_private_chromium_elf_interpreter__" + "_" * 360
SAFE_SO = re.compile(r"^lib[A-Za-z0-9_.+~-]+\.so(?:\.[0-9]+)*$")
DATA_SUFFIXES = (".pak", ".bin", ".dat")
EXTRA_FILES = {"chrome_crashpad_handler", "vk_swiftshader_icd.json"}
EXTRA_DIRS = {"locales", "swiftshader", "angledata", "MEIPreload"}


def sha256(path):
    digest = hashlib.sha256()
    with Path(path).open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def stage_resources(out, target):
    """Whitelist only runtime inputs; never archive build objects/source trees."""
    out, target = Path(out), Path(target)
    source_binary = out / "headless_shell"
    if not source_binary.is_file() or source_binary.is_symlink():
        raise ValueError("Missing or linked Chromium headless_shell executable")
    target.mkdir(parents=True, exist_ok=False)
    browser = target / "chrome-headless-shell"
    shutil.copyfile(source_binary, browser)
    os.chmod(browser, 0o755)
    copied = []
    for source in sorted(out.iterdir()):
        name = source.name
        if source.is_symlink():
            # Symlinks from GN outputs can point outside the runtime directory.
            if name in EXTRA_FILES or name in EXTRA_DIRS or name.endswith(DATA_SUFFIXES):
                raise ValueError("Refusing linked runtime resource: " + name)
            continue
        if source.is_file() and (name.endswith(DATA_SUFFIXES)
                                 or SAFE_SO.fullmatch(name)
                                 or name in EXTRA_FILES):
            dest = target / name
            shutil.copyfile(source, dest)
            copied.append(name)
            if name == "chrome_crashpad_handler":
                os.chmod(dest, 0o755)
        elif source.is_dir() and name in EXTRA_DIRS:
            dest = target / name
            # Copy names, not intermediate obj trees or toolchain files.
            shutil.copytree(source, dest, symlinks=False)
            copied.append(name + "/")
    if "icudtl.dat" not in copied:
        raise ValueError("No ICU data file in compiled Chromium runtime")
    return copied


def write_probe(browser_dir):
    script = browser_dir / "check-version-only.sh"
    script.write_text(
        '#!/usr/bin/env bash\n'
        'set -Eeuo pipefail\n'
        'here="$(cd "$(dirname "$0")" && pwd -P)"\n'
        'test "$#" -eq 0 || { echo "No arguments accepted" >&2; exit 64; }\n'
        'test -x "$here/runtime-libs/ld-linux-x86-64.so.2"\n'
        'test -x "$here/chrome-headless-shell"\n'
        'exec "$here/runtime-libs/ld-linux-x86-64.so.2" '
        '--library-path "$here/runtime-libs:$here" '
        '"$here/chrome-headless-shell" --version\n',
        encoding="utf-8"
    )
    os.chmod(script, 0o755)


def self_test():
    with tempfile.TemporaryDirectory() as d:
        temp = Path(d)
        out = temp / "out"
        out.mkdir()
        (out / "headless_shell").write_bytes(b"ELF test")
        (out / "icudtl.dat").write_bytes(b"ICU")
        (out / "headless_command_resources.pak").write_bytes(b"PAK")
        (out / "unrelated.obj").write_bytes(b"NEVER BUNDLE")
        (out / "obj").mkdir()
        (out / "obj" / "secret.o").write_bytes(b"NO")
        staged = temp / "stage"
        files = stage_resources(out, staged)
        assert sorted(files) == ["headless_command_resources.pak", "icudtl.dat"]
        assert (staged / "chrome-headless-shell").read_bytes() == b"ELF test"
        assert not (staged / "obj").exists()
        assert not (staged / "unrelated.obj").exists()
        write_probe(staged)
        assert " --version" in (staged / "check-version-only.sh").read_text()
        # Guard rejection of a release with a missing ICU resource.
        (out / "icudtl.dat").unlink()
        try:
            stage_resources(out, temp / "missing-icu")
        except ValueError:
            pass
        else:
            raise AssertionError("Missing ICU accepted")
        # No untrusted source symlink is followed.
        (out / "icudtl.dat").symlink_to("/etc/passwd")
        try:
            stage_resources(out, temp / "symlink")
        except ValueError:
            pass
        else:
            raise AssertionError("Linked resource accepted")
    print("complete_chromium_packaging_self_test=passed")


def main(argv):
    if argv == ["--self-test"]:
        self_test()
        return 0
    parser = argparse.ArgumentParser()
    parser.add_argument("--variant", choices=("A", "B", "C", "D", "F"), required=True)
    parser.add_argument("--src", type=Path, required=True)
    parser.add_argument("--destination", type=Path, required=True)
    args = parser.parse_args(argv)
    src = args.src.resolve(strict=True)
    if subprocess.check_output(["git", "-C", str(src), "rev-parse", "HEAD"],
                               text=True).strip() != PIN:
        raise ValueError("Refusing unpinned Chromium checkout")
    out = src / "out" / ("mcp-complete-" + args.variant)
    if not out.is_dir():
        raise ValueError("Missing compiled variant output")
    gn = out / "args.gn"
    if not gn.is_file():
        raise ValueError("Missing verified GN configuration")
    if args.variant == "D":
        patched = (src / "base/allocator/partition_allocator/src/partition_alloc/"
                   "partition_alloc_public_constants.h").read_text()
        if patched.count("constexpr size_t kPoolMaxSize = 1 * kGiB;") != 2:
            raise ValueError("Missing exact compact PartitionAlloc patch")
    work = args.destination
    if work.exists():
        raise ValueError("Refusing to overwrite existing release workspace")
    work.mkdir(parents=True)
    folder_name = f"chromium159-{args.variant}-complete-runtime"
    stage_root = work / folder_name
    browser_dir = stage_root / "browser" / "chrome-headless-shell-linux64"
    copied = stage_resources(out, browser_dir)
    exe = browser_dir / "chrome-headless-shell"
    original_binary_sha256 = sha256(exe)

    # Reuse the proven packaging closure already used by the beta.108 plugin.
    # This includes the matching glibc interpreter, NSS modules and licenses.
    script = Path(__file__).with_name("package-browser-libs.py")
    subprocess.run([sys.executable, str(script), str(exe)], check=True)
    library_manifest = browser_dir / "runtime-libs" / "manifest.json"
    if not library_manifest.is_file():
        raise ValueError("Bundled dynamic library closure missing")
    if shutil.which("patchelf") is None:
        raise ValueError("Missing patchelf")
    # Same sentinel as the official release. WordPress's existing guarded
    # interpreter binder replaces this slot *after* authorized extraction.
    subprocess.run(["patchelf", "--set-interpreter", INTERP, str(exe)], check=True)
    actual_interp = subprocess.check_output(
        ["patchelf", "--print-interpreter", str(exe)], text=True).strip()
    if actual_interp != INTERP:
        raise ValueError("Bundled PT_INTERP placeholder verification failed")
    handler = browser_dir / "chrome_crashpad_handler"
    if handler.is_file():
        subprocess.run(["patchelf", "--set-interpreter", INTERP, str(handler)],
                       check=True)
    write_probe(browser_dir)
    readme = stage_root / "RESEARCH-ONLY.txt"
    readme.write_text(
        "Chromium 159.0.8154.59 complete, pinned Linux x64 build.\n"
        "Contains actual executable, native runtime resources, matched Ubuntu\n"
        "22.04 glibc/ELF loader, non-glibc dependencies and per-file hashes.\n"
        "A/B/C/F disable the V8 heap sandbox. F enables V8 Lite Mode. D reduces allocator reservations.\n"
        "NOT PRODUCTION-SAFE. Do not visit untrusted URLs or serve user pages.\n"
        "Never install over the site's existing beta.108 automatically.\n"
        "The binary has the same PT_INTERP staging placeholder as the official\n"
        "plugin; it is NOT directly runnable until a trusted binder replaces\n"
        "the placeholder. check-version-only.sh invokes the bundled GNU loader\n"
        "for a safe, fixed --version probe, without altering WordPress.\n",
        encoding="utf-8"
    )
    (stage_root / "gn-args.gn").write_bytes(gn.read_bytes())
    meta = {
        "chromium_version": "159.0.8154.59",
        "chromium_git_commit": PIN,
        "variant": args.variant,
        "research_only": True,
        "production_approved": False,
        "v8_heap_sandbox_disabled": args.variant in ("A", "B", "C", "F"),
        "partitionalloc_compact_1g_pools": args.variant == "D",
        "v8_lite_mode_enabled": args.variant == "F",
        "source_binary_sha256": original_binary_sha256,
        "bundled_binary_sha256": sha256(exe),
        "gn_args_sha256": sha256(gn),
        "runtime_libraries_manifest_sha256": sha256(library_manifest),
        "resources": copied,
    }
    (stage_root / "PROVENANCE.json").write_text(
        json.dumps(meta, indent=2, sort_keys=True) + "\n", encoding="utf-8"
    )
    file_hashes = []
    for file in sorted(stage_root.rglob("*")):
        if file.is_symlink():
            raise ValueError("Refusing to package symlink in final runtime")
        if file.is_file():
            file_hashes.append(sha256(file) + "  " + file.relative_to(stage_root).as_posix())
    (stage_root / "SHA256SUMS").write_text(
        "\n".join(file_hashes) + "\n", encoding="utf-8"
    )
    tar_path = work / (folder_name + ".tar.gz")
    # Avoid huge build outputs, compiler intermediates, source or toolchain.
    subprocess.run(["tar", "-czf", str(tar_path), "-C", str(work), folder_name],
                   check=True)
    if not 1024 * 1024 < tar_path.stat().st_size < 1800 * 1024 * 1024:
        raise ValueError("Unexpected complete runtime package size")
    (work / (tar_path.name + ".sha256")).write_text(
        sha256(tar_path) + "  " + tar_path.name + "\n", encoding="utf-8"
    )
    print("complete_runtime_package=created")
    print("variant=" + args.variant)
    print("tarball_name=" + tar_path.name)
    print("tarball_sha256=" + sha256(tar_path))
    print("packaged_binary_sha256=" + sha256(exe))
    print("size_bytes=" + str(tar_path.stat().st_size))
    print("runtime_resource_files=" + str(len(copied)))
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main(sys.argv[1:]))
    except (OSError, ValueError, subprocess.CalledProcessError) as exc:
        # Keep GitHub Actions failure details, never disclose website paths.
        print("complete_runtime_packaging_failed: " + str(exc), file=sys.stderr)
        sys.exit(65)
