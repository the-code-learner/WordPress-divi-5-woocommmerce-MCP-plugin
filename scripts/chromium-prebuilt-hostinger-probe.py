#!/usr/bin/env python3
"""Strictly fixed-source, research-only browser startup comparison.
No user URLs, no sandbox bypass, no WordPress runtime changes.
"""
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import resource
import shutil
import signal
import struct
import subprocess
import sys
import tarfile
import urllib.request
import zipfile

OFFICIAL_SHA = "175781202ddace36fc99c5f7ea3d610bb43a6e0bebe318ac61fd4480b0d3f693"
CHROMEDP_CONFIG_DIGEST = "sha256:073883f3bbc17f6fe79d20f9d123a4e6ad6432416a012596e9c97dc2eab5c00a"
GABION_ASSET_SHA = {
    "chromium-headless-shell-linux-amd64.tar.gz": "c41cf7dc1cd63be182f5058baf5abcc72f174c61835d8f96d80bdbc2a38f2597",
    "chromium-headless-shell-libs-linux-amd64.tar.gz": "3ef71621514c99bcfc4842dae8cf611074c5a5a729138c54feed295f506dc66d",
}
ALLOWED = ("official159", "chromedp159", "gabion157")
LIMITS_MIB = (2048, 3072, 4096, 8192, 16384, 32768, 65536)
MAX_ARCHIVE = 240_000_000
MAX_EXPANDED = 750_000_000


def download(url, output):
    if not url.startswith("https://"):
        raise ValueError("https required")
    with urllib.request.urlopen(url, timeout=150) as response, output.open("wb") as target:
        copied = 0
        while True:
            block = response.read(1024 * 1024)
            if not block:
                break
            copied += len(block)
            if copied > MAX_ARCHIVE:
                raise ValueError("archive oversized")
            target.write(block)
    minimum = 65 if output.name.endswith(".sha256") else 512
    if copied < minimum:
        raise ValueError("download undersized")


def checksum(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def safe_path(root, name):
    parts = PurePosixPath(name)
    if parts.is_absolute() or ".." in parts.parts or "\\" in name:
        raise ValueError("unsafe archive entry")
    return root.joinpath(*parts.parts)


def extract_zip(source, root):
    with zipfile.ZipFile(source) as arc:
        items = arc.infolist()
        if len(items) > 2000 or sum(i.file_size for i in items) > MAX_EXPANDED:
            raise ValueError("zip expansion limit")
        for entry in items:
            if not entry.filename.startswith("chrome-headless-shell-linux64/"):
                raise ValueError("unexpected archive prefix")
            kind = (entry.external_attr >> 16) & 0o170000
            if kind not in (0, 0o040000, 0o100000):
                raise ValueError("nonregular zip member")
            target = safe_path(root, entry.filename)
            if entry.is_dir():
                target.mkdir(parents=True, exist_ok=True)
            else:
                target.parent.mkdir(parents=True, exist_ok=True)
                with arc.open(entry) as inp, target.open("wb") as out:
                    shutil.copyfileobj(inp, out)


def extract_tar(source, root):
    with tarfile.open(source, "r:gz") as arc:
        items = arc.getmembers()
        if len(items) > 2000 or sum(i.size for i in items) > MAX_EXPANDED:
            raise ValueError("tar expansion limit")
        for item in items:
            if not (item.isfile() or item.isdir()):
                raise ValueError("nonregular tar member")
            target = safe_path(root, item.name)
            if item.isdir():
                target.mkdir(parents=True, exist_ok=True)
            else:
                target.parent.mkdir(parents=True, exist_ok=True)
                with arc.extractfile(item) as inp, target.open("wb") as out:
                    shutil.copyfileobj(inp, out)


def setup(candidate, root, report):
    browser = root / "browser"
    browser.mkdir()
    if candidate == "official159":
        archive = root / "google159.zip"
        download("https://storage.googleapis.com/chrome-for-testing-public/159.0.8154.59/linux64/chrome-headless-shell-linux64.zip", archive)
        if checksum(archive) != OFFICIAL_SHA:
            raise ValueError("Google official SHA256 mismatch")
        extract_zip(archive, browser)
        binary = browser / "chrome-headless-shell-linux64" / "chrome-headless-shell"
        report["source_sha256"] = OFFICIAL_SHA
    elif candidate == "chromedp159":
        image = "chromedp/headless-shell:159.0.8154.59"
        subprocess.run(["docker", "pull", "--platform", "linux/amd64", image], check=True, stdout=subprocess.DEVNULL)
        report["source_image_id"] = subprocess.check_output(
            ["docker", "image", "inspect", "--format={{.Id}}", image], text=True).strip()
        if report["source_image_id"] != CHROMEDP_CONFIG_DIGEST:
            raise ValueError("chromedp image config digest mismatch")
        cid = subprocess.check_output(
            ["docker", "create", "--platform", "linux/amd64", image], text=True).strip()
        try:
            subprocess.run(["docker", "cp", cid + ":/headless-shell/.", str(browser)], check=True)
        finally:
            subprocess.run(["docker", "rm", "-f", cid], check=False, stdout=subprocess.DEVNULL)
        binary = browser / "headless-shell"
    else:
        stem = "https://github.com/gabion-dev/chromium-headless-shell/releases/download/chromedp-157.0.8103.27/"
        for name, folder in (
            ("chromium-headless-shell-linux-amd64.tar.gz", browser),
            ("chromium-headless-shell-libs-linux-amd64.tar.gz", root / "libs")
        ):
            arc = root / name
            sig = root / (name + ".sha256")
            download(stem + name, arc)
            download(stem + name + ".sha256", sig)
            expected = sig.read_text().split()[0].lower()
            if len(expected) != 64 or checksum(arc) != expected or expected != GABION_ASSET_SHA[name]:
                raise ValueError("gabion asset SHA256 mismatch")
            extract_tar(arc, folder)
            report[name + "_sha256"] = expected
        binary = browser / "headless-shell"
    if not binary.is_file() or binary.is_symlink() or binary.stat().st_size < 8_000_000:
        raise ValueError("missing executable")
    binary.chmod(0o755)
    report["binary_sha256"] = checksum(binary)
    report["binary_bytes"] = binary.stat().st_size
    return binary


def execute(args, limit_mib, root, name, seconds):
    limit = None if limit_mib is None else limit_mib * 1024 * 1024
    def constrain():
        if limit is not None:
            resource.setrlimit(resource.RLIMIT_AS, (limit, limit))
        resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
    env = {"PATH": "/usr/bin:/bin", "LANG": "C", "HOME": str(root / "home"),
           "XDG_CONFIG_HOME": str(root / "home"), "LD_LIBRARY_PATH": str(root / "libs")}
    with (root / (name + ".stdout")).open("wb") as out, (root / (name + ".stderr")).open("wb") as err:
        proc = subprocess.Popen(args, stdout=out, stderr=err, env=env,
                                cwd=root, preexec_fn=constrain, start_new_session=True)
        try:
            return proc.wait(timeout=seconds)
        except subprocess.TimeoutExpired:
            os.killpg(proc.pid, signal.SIGKILL)
            proc.wait()
            return 124


def describe(code):
    return {0: "passed", 124: "timeout", -5: "sigtrap",
            -6: "sigabrt", -9: "sigkill", -11: "sigsegv"}.get(code, "failed")


def probe(candidate, root, binary, report):
    (root / "home").mkdir(exist_ok=True)
    report["unlimited_version_exit"] = execute([str(binary), "--version"], None, root, "version-unlimited", 9)
    report["unlimited_version_result"] = describe(report["unlimited_version_exit"])
    records = []
    for mib in LIMITS_MIB:
        version = execute([str(binary), "--version"], mib, root, "version-" + str(mib), 9)
        result = {"as_mib": mib, "version_exit": version, "version_result": describe(version),
                  "raster_exit": None, "raster_result": "not_run"}
        if version == 0:
            screenshot = root / ("inert-" + str(mib) + ".png")
            args = [str(binary), "--headless", "--disable-gpu",
                    "--disable-background-networking", "--disable-extensions",
                    "--no-first-run", "--no-default-browser-check",
                    "--user-data-dir=" + str(root / ("profile-" + str(mib))),
                    "--window-size=390,360", "--screenshot=" + str(screenshot),
                    "data:text/html,%3Chtml%3E%3Cbody%3EMCP%20test%3C%2Fbody%3E%3C%2Fhtml%3E"]
            raster = execute(args, mib, root, "raster-" + str(mib), 22)
            result["raster_exit"] = raster
            result["raster_result"] = "failed"
            if raster == 0 and screenshot.is_file():
                img = screenshot.read_bytes()
                if len(img) > 32 and img[:8] == b"\x89PNG\r\n\x1a\n" and struct.unpack(">II", img[16:24]) == (390, 360):
                    result["raster_result"] = "passed"
            screenshot.unlink(missing_ok=True)
            shutil.rmtree(root / ("profile-" + str(mib)), ignore_errors=True)
        records.append(result)
    report["results"] = records


def main():
    if len(sys.argv) != 2 or sys.argv[1] not in ALLOWED:
        raise ValueError("allowed candidate names only")
    candidate = sys.argv[1]
    root = Path(os.environ["RUNNER_TEMP"]) / "prebuilt-hostinger" / candidate
    root.mkdir(parents=True, exist_ok=True)
    report = {"candidate": candidate, "reference_host_rlimit_as": "2g_to_4g",
              "research_only": True, "browser_sandbox_bypass": False,
              "hostinger_test": False}
    dest = root / "report"
    dest.mkdir(exist_ok=True)
    try:
        binary = setup(candidate, root, report)
        probe(candidate, root, binary, report)
        report["setup"] = "passed"
    except Exception as error:
        report["setup"] = "failed"
        report["error_class"] = type(error).__name__
        # Do not publish private paths, stack traces or arbitrary stderr.
        print("prebuilt_candidate_setup_failed=" + type(error).__name__, file=sys.stderr)
        raise
    finally:
        (dest / "results.json").write_text(json.dumps(report, indent=2, sort_keys=True) + "\n")
        summary = os.environ.get("GITHUB_STEP_SUMMARY")
        if summary:
            with open(summary, "a") as out:
                out.write("### " + candidate + " / Hostinger-like RLIMIT_AS (CI only)\n\n")
                for row in report.get("results", []):
                    out.write(str(row["as_mib"]) + " MiB: --version=" + row["version_result"]
                              + ", inert PNG=" + row["raster_result"] + "\n\n")


if __name__ == "__main__":
    if sys.argv[1:] == ["--self-test"]:
        assert len(OFFICIAL_SHA) == 64
        assert len(ALLOWED) == 3 and 3072 in LIMITS_MIB
        assert describe(-5) == "sigtrap"
        assert safe_path(Path("/tmp"), "foo/bar") == Path("/tmp/foo/bar")
        print("prebuilt_hostinger_offline_smoke=passed")
    else:
        main()
