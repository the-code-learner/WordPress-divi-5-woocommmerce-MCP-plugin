#!/usr/bin/env python3
"""Bundle a Chromium-local GNU dynamic loader and matching runtime libraries.

Run on the Ubuntu 22.04 release builder after verifying the *pinned* Chrome
for Testing SHA256 archive. This is a build-time action only. At WordPress
runtime, no downloads, package manager, external renderer or host changes run.

Chromium is launched explicitly through the matching, bundled GNU ld-linux
interpreter with --library-path pointing exclusively at this plugin's
libraries. The PHP/WordPress process still uses the host loader and glibc.
The Chromium sandbox is NEVER disabled at WordPress runtime.
"""
import hashlib
import json
import os
import pathlib
import re
import shutil
import subprocess
import sys

CORE_LIBS = {"linux-vdso.so.1"}
# NSS/glibc load some of these modules via dlopen rather than ELF DT_NEEDED.
OPTIONAL_NSS = {
    "libfreebl3.so", "libsoftokn3.so", "libnssckbi.so",
    "libmvec.so.1", "libnss_files.so.2", "libnss_dns.so.2",
    "libnss_compat.so.2", "libresolv.so.2",
}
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

def elf_needed(path):
    """Read only ELF DT_NEEDED declarations, not runtime call stacks.

    A load requirement is normal startup metadata; it never implies an error
    or a real function call. No binaries from the website are executed.
    """
    probe = subprocess.run(
        ["readelf", "-d", str(path)],
        capture_output=True, text=True, timeout=10, check=False,
    )
    if probe.returncode:
        fail("readelf failed on packaged browser dependency: " + path.name)
    needed = re.findall(r"\(NEEDED\).*?Shared library: \[([^\]\n]+)\]", probe.stdout)
    return sorted(set(n for n in needed if SONAME.fullmatch(n)))


def shortest_linkage_chain(graph, source, target):
    """BFS through fixed package SONAMEs; empty means no static path proven."""
    pending = [[source]]
    visited = {source}
    while pending:
        path = pending.pop(0)
        if path[-1] == target:
            return path
        for child in graph.get(path[-1], ()):
            if child not in visited and child in graph:
                visited.add(child)
                pending.append(path + [child])
    return []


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
                soname, soname_path = special.groups()
                # ldconfig on CI also lists 32-bit multilib variants.
                # Never attempt to package an i386 ELF in an x86_64 browser.
                if "/x86_64-linux-gnu/" not in soname_path and not soname_path.startswith("/lib64/"):
                    continue
                if soname not in libraries:
                    libraries[soname] = verified_system_file(soname_path)

    # The binary's ELF .interp normally points at the HOST loader even if
    # LD_LIBRARY_PATH supplies a private libc. Therefore ship and explicitly
    # execute the MATCHING loader from the same Ubuntu release as libc.
    loader_name = "ld-linux-x86-64.so.2"
    loader_path = pathlib.Path("/lib64") / loader_name
    if not loader_path.is_file():
        fail("Release builder is missing the matching x86_64 glibc loader")
    libraries[loader_name] = verified_system_file(loader_path)
    for expected in ("libc.so.6", "libm.so.6", loader_name):
        if expected not in libraries:
            fail("Missing necessary matched glibc component: " + expected)
    if len(libraries) < 15:
        fail("Dependency closure is suspiciously small: " + str(len(libraries)))
    manifest = {
        "format": "mcp-wordpress-chromium-isolated-elf-runtime-v2",
        "source_os": subprocess.check_output(["lsb_release", "-rs"], text=True).strip(),
        "glibc_package_version": subprocess.check_output(
            ["dpkg-query", "-W", "-f=${Version}", "libc6"], text=True
        ).strip(),
        "loader": loader_name,
        "libraries": {},
        "excluded": sorted(CORE_LIBS),
    }
    for soname, source in sorted(libraries.items()):
        destination = output / soname
        shutil.copyfile(source, destination)
        os.chmod(destination, 0o755 if soname == loader_name else 0o644)
        license_file = package_copyright(source, copyright_dir)
        manifest["libraries"][soname] = {
            "sha256": sha256(destination),
            "bytes": destination.stat().st_size,
            "license_notice": license_file,
        }
    # Build a deterministic, provenance-limited ELF DT_NEEDED graph.
    # This proves who declared a startup dependency, NOT who called a
    # libgpg-error function or emitted an error at runtime. dlopen edges
    # are not represented. Only packaged SONAMEs and the browser root
    # are exposed, never host library paths.
    graph = {"chrome-headless-shell": elf_needed(executable)}
    for soname in sorted(libraries):
        graph[soname] = elf_needed(output / soname)
    target = "libgpg-error.so.0"
    manifest["diagnostic_linkage"] = {
        "format": "elf-dt-needed-v1",
        "target": target,
        "direct_requesters": sorted(
            name for name, needed in graph.items() if target in needed
        )[:16],
        "chromium_static_chain": shortest_linkage_chain(
            graph, "chrome-headless-shell", target
        )[:16],
    }
    # Never leave the executable browser with a runtime that lacks NSS.
    for expected in ("libnss3.so", "libnspr4.so", "libglib-2.0.so.0"):
        if expected not in libraries:
            fail("Essential browser dependency absent from bundle: " + expected)
    # Build the *diagnostic-only* loader probe using the same build-host
    # toolchain and matched glibc as the packaged libraries. WordPress never
    # compiles or downloads this helper. It is not a screenshot engine.
    probe_source = pathlib.Path(__file__).with_name("loader-dlopen-probe.c")
    probe_output = output / "mcp-loader-dlopen-probe"
    if not probe_source.is_file() or shutil.which("cc") is None:
        fail("Missing local diagnostic helper source or compiler")
    subprocess.run(
        [
            "cc", "-O2", "-Wall", "-Wextra", "-Werror",
            "-fPIE", "-pie", "-fstack-protector-strong",
            "-Wl,-z,relro,-z,now", "-o", str(probe_output),
            str(probe_source), "-ldl",
        ],
        check=True,
    )
    os.chmod(probe_output, 0o755)
    size = probe_output.stat().st_size
    if size < 4096 or size > 262144:
        fail("Unexpected diagnostic helper size")
    manifest["diagnostic_probe"] = {
        "name": probe_output.name,
        "sha256": sha256(probe_output),
        "bytes": size,
    }
    # A second fixed-scope helper traces ONLY its own freshly execve'd
    # Chromium --version child with ptrace; it cannot attach to any other PID.
    # Hostinger never compiles a binary, downloads tools, disables sandbox
    # settings, accepts runtime paths, or stores a raw crash dump.
    rip_source = pathlib.Path(__file__).with_name("chromium-rip-probe.c")
    rip_output = output / "mcp-chromium-rip-probe"
    if not rip_source.is_file():
        fail("Missing fixed on-host SIGTRAP diagnostic source")
    subprocess.run(
        [
            "cc", "-O2", "-Wall", "-Wextra", "-Werror",
            "-fPIE", "-pie", "-fstack-protector-strong",
            "-Wl,-z,relro,-z,now", "-o", str(rip_output),
            str(rip_source), "-ldl",
        ],
        check=True,
    )
    os.chmod(rip_output, 0o755)
    size = rip_output.stat().st_size
    if size < 4096 or size > 262144:
        fail("Unexpected SIGTRAP diagnostic helper size")
    manifest["diagnostic_tracer"] = {
        "name": rip_output.name,
        "sha256": sha256(rip_output),
        "bytes": size,
    }
    # Diagnostic-only GNU LD_AUDIT module, used only if the unmodified
    # Chromium --version fails. No ptrace and no audit module in real
    # WordPress/raster launch. Bundled, fingerprinted and offline compiled.
    audit_source = pathlib.Path(__file__).with_name("chromium-audit-probe.c")
    audit_output = output / "mcp-chromium-audit-probe.so"
    if not audit_source.is_file():
        fail("Missing fixed no-ptrace SIGTRAP audit module source")
    subprocess.run(
        [
            "cc", "-O2", "-Wall", "-Wextra", "-Werror",
            "-fPIC", "-shared", "-fstack-protector-strong",
            "-Wl,-z,relro,-z,now", "-o", str(audit_output),
            str(audit_source), "-ldl",
        ],
        check=True,
    )
    os.chmod(audit_output, 0o644)
    size = audit_output.stat().st_size
    if size < 4096 or size > 262144:
        fail("Unexpected GNU audit diagnostic module size")
    manifest["diagnostic_audit"] = {
        "name": audit_output.name,
        "sha256": sha256(audit_output),
        "bytes": size,
    }
    # Diagnostic-only DSO, loaded only in one Chromium --version subprocess
    # by bundled GNU loader --preload, never in actual page raster.
    mmap_source = pathlib.Path(__file__).with_name("chromium-mmap-probe.c")
    mmap_output = output / "mcp-chromium-mmap-probe.so"
    if not mmap_source.is_file():
        fail("Missing fixed no-ptrace mmap observation module source")
    subprocess.run(
        [
            "cc", "-O2", "-Wall", "-Wextra", "-Werror",
            "-fPIC", "-shared", "-fstack-protector-strong",
            "-Wl,-z,relro,-z,now", "-o", str(mmap_output),
            str(mmap_source),
        ],
        check=True,
    )
    os.chmod(mmap_output, 0o644)
    size = mmap_output.stat().st_size
    if size < 4096 or size > 262144:
        fail("Unexpected mmap diagnostic module size")
    manifest["diagnostic_mmap"] = {
        "name": mmap_output.name,
        "sha256": sha256(mmap_output),
        "bytes": size,
    }
    (output / "manifest.json").write_text(
        json.dumps(manifest, indent=2, sort_keys=True) + "\n", encoding="utf-8"
    )
    print(
        "Bundled", len(libraries), "Linux shared libraries from",
        manifest["source_os"], "with a private matching glibc and ELF loader."
    )
    print("Runtime library manifest:", output / "manifest.json")

if __name__ == "__main__":
    main()
