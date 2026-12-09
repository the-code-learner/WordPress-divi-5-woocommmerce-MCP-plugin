#!/usr/bin/env python3
"""Bundle resolved, non-glibc Chromium runtime libraries in the official ZIP.

Run on the Ubuntu 22.04 release builder after verifying the *pinned* Chrome
for Testing SHA256 archive. This is a build-time action only. At WordPress
runtime, no library downloads, package manager or external renderer runs.

We intentionally exclude glibc and the ELF loader. Mixing glibc versions via
LD_LIBRARY_PATH is unsafe and cannot bypass the hosting kernel's sandbox rules.
"""
import hashlib
import json
import os
import pathlib
import re
import shutil
import subprocess
import sys

CORE_LIBS = {
    "libc.so.6", "libm.so.6", "libdl.so.2", "libpthread.so.0",
    "librt.so.1", "libresolv.so.2", "libanl.so.1", "libutil.so.1",
    "ld-linux-x86-64.so.2", "linux-vdso.so.1",
}
# NSS loads some of these modules via dlopen rather than ELF DT_NEEDED.
OPTIONAL_NSS = {"libfreebl3.so", "libsoftokn3.so", "libnssckbi.so"}
SONAME = re.compile(r"^lib[A-Za-z0-9_.+~-]{1,95}\.so(?:\.[0-9]{1,4}){0,4}$")
LD_DD = re.compile(r"^\s*(\S+)\s+=>\s+(/\S+)\s+\(")
SYSTEM_PREFIXES = ("/usr/lib/", "/lib/", "/lib64/")

def fail(message):
    raise SystemExit("Portable Chromium bundle: " + message)

def sha256(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        while True:
            chunk = stream.read(1024 * 1024)
            if not chunk:
                break
            digest.update(chunk)
    return digest.hexdigest()

def verified_system_file(path):
    source = pathlib.Path(path).resolve(strict=True)
    if not any(str(source).startswith(prefix) for prefix in SYSTEM_PREFIXES):
        fail("Resolved dependency is not a trusted system library: " + str(source))
    if not source.is_file():
        fail("Resolved dependency is not a file: " + str(source))
    if source.stat().st_size <= 100:
        fail("Resolved dependency is unexpectedly small: " + str(source))
    return source

def package_copyright(source, copyright_dir):
    # Debian/Ubuntu distribution package metadata is the source of the
    # licensing notices. Do not fetch a mutable web page to replace them.
    probe = subprocess.run(
        ["dpkg-query", "-S", str(source)], capture_output=True, text=True, check=False
    )
    if probe.returncode:
        # Some system libraries are exposed under symlink aliases.
        return None
    package = probe.stdout.split(": ", 1)[0].split(",", 1)[0]
    package = package.split(":", 1)[0].strip()
    if not re.fullmatch(r"[a-z0-9][a-z0-9+.-]{0,80}", package):
        return None
    notice = pathlib.Path("/usr/share/doc") / package / "copyright"
    if not notice.is_file():
        return None
    destination = copyright_dir / (package + ".copyright")
    if not destination.exists():
        shutil.copyfile(notice, destination)
    return destination.name

def main():
    if len(sys.argv) != 2:
        fail("Usage: package-browser-libs.py /path/to/chrome-headless-shell")
    executable = pathlib.Path(sys.argv[1]).resolve(strict=True)
    if executable.name != "chrome-headless-shell":
        fail("Expected the verified Chrome headless-shell executable")
    output = executable.parent / "runtime-libs"
    if output.exists():
        fail("Refusing to overwrite an existing runtime library directory")
    output.mkdir(mode=0o755)
    copyright_dir = output / "licenses"
    copyright_dir.mkdir()

    proc = subprocess.run(["ldd", str(executable)], capture_output=True, text=True, check=False)
    if proc.returncode or "not found" in proc.stdout or "not found" in proc.stderr:
        fail("The pinned browser has unresolved build-host dependencies")
    libraries = {}
    for line in proc.stdout.splitlines():
        match = LD_DD.match(line)
        if not match:
            continue
        name, path = match.groups()
        if name in CORE_LIBS:
            continue
        if not SONAME.fullmatch(name):
            fail("Unexpected runtime library name: " + name)
        libraries[name] = verified_system_file(path)

    # Locate optional NSS modules by their system linker cache, if present.
    cache = subprocess.run(["ldconfig", "-p"], capture_output=True, text=True, check=False)
    if cache.returncode == 0:
        for line in cache.stdout.splitlines():
            match = LD_DD.match(line)  # cache format: soname (libc6,x86-64) => /path
            if match:
                continue
            # The cache includes architecture info before the arrow.
            special = re.match(r"^\s*(lib\w[\w.+~-]*\.so(?:\.\d+)*)\s+\(.*\)\s+=>\s+(/\S+)$", line)
            if special and special.group(1) in OPTIONAL_NSS:
                libraries.setdefault(special.group(1), verified_system_file(special.group(2)))

    if len(libraries) < 12:
        fail("Dependency closure is suspiciously small: " + str(len(libraries)))
    manifest = {
        "format": "mcp-wordpress-chromium-system-library-bundle-v1",
        "source_os": subprocess.check_output(["lsb_release", "-rs"], text=True).strip(),
        "libraries": {},
        "excluded_glibc_and_loader": sorted(CORE_LIBS),
    }
    for soname, source in sorted(libraries.items()):
        destination = output / soname
        shutil.copyfile(source, destination)
        os.chmod(destination, 0o644)
        license_file = package_copyright(source, copyright_dir)
        manifest["libraries"][soname] = {
            "sha256": sha256(destination),
            "bytes": destination.stat().st_size,
            "license_notice": license_file,
        }
    # Never leave the executable browser with a runtime that lacks NSS.
    for expected in ("libnss3.so", "libnspr4.so", "libglib-2.0.so.0"):
        if expected not in libraries:
            fail("Essential browser dependency absent from bundle: " + expected)
    (output / "manifest.json").write_text(
        json.dumps(manifest, indent=2, sort_keys=True) + "\n", encoding="utf-8"
    )
    print(
        "Bundled", len(libraries), "Linux shared libraries from",
        manifest["source_os"], "excluding glibc and loader."
    )
    print("Runtime library manifest:", output / "manifest.json")

if __name__ == "__main__":
    main()
