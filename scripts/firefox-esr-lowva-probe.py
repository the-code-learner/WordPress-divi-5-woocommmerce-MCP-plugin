#!/usr/bin/env python3
"""Compare Firefox Gecko/SpiderMonkey startup and inert PNG against Hostinger RLIMIT_AS.
Research-only: no real site, no sandbox bypass, no WordPress code or runtime changes.
"""
import hashlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import re
import resource
import shutil
import signal
import struct
import subprocess
import sys
import tarfile
import urllib.request

VERSIONS = {"esr140": "140.17.0esr", "esr128": "128.14.0esr"}
LIMITS = (1024, 2048, 3072, 4096, 8192, 16384, 32768, 65536)
PNG_HEADER = b"\x89PNG\r\n\x1a\n"

def fetch(url, max_size):
    if not url.startswith("https://ftp.mozilla.org/pub/firefox/releases/"):
        raise ValueError("unapproved download host")
    with urllib.request.urlopen(url, timeout=160) as remote:
        data = remote.read(max_size + 1)
    if not data or len(data) > max_size:
        raise ValueError("invalid download size")
    return data

def checksum_for(manifest, relative):
    found = []
    for line in manifest.decode("utf8").splitlines():
        m = re.fullmatch(r"([0-9a-fA-F]{64})\s+\*?(.+)", line.strip())
        if m and m.group(2).removeprefix("./") == relative:
            found.append(m.group(1).lower())
    if len(found) != 1:
        sample = manifest.decode("utf8").splitlines()
        # Only public checksum-format samples are shown; no secret/site content.
        print("mozilla_checksum_format", repr(sample[:2]), "relative_path_found", sum(relative in v for v in sample), file=sys.stderr)
        raise ValueError("no unique official Mozilla checksum")
    return found[0]

def target(root, name):
    rel = PurePosixPath(name)
    if rel.is_absolute() or ".." in rel.parts or "\\" in name or not rel.parts or rel.parts[0] != "firefox":
        raise ValueError("invalid archive path")
    return root.joinpath(*rel.parts)

def extract(archive, root):
    with tarfile.open(fileobj=io.BytesIO(archive), mode="r:*") as tf:
        members = tf.getmembers()
        if len(members) > 25000 or sum(item.size for item in members) > 1000000000:
            raise ValueError("oversized tar")
        links = []
        for m in members:
            out = target(root, m.name)
            if m.isdir():
                out.mkdir(parents=True, exist_ok=True)
            elif m.isfile():
                out.parent.mkdir(parents=True, exist_ok=True)
                with tf.extractfile(m) as inp, out.open("wb") as file:
                    shutil.copyfileobj(inp, file)
                out.chmod(m.mode & 0o755)
            elif m.issym() or m.islnk():
                links.append((m,out))
            else:
                raise ValueError("invalid file type in tar")
        for m,out in links:
            out.parent.mkdir(parents=True, exist_ok=True)
            src = out.parent / m.linkname if m.issym() else root / m.linkname
            if not src.resolve().is_relative_to(root.resolve()):
                raise ValueError("link would leave archive root")
            if m.issym():
                os.symlink(m.linkname, out)
            elif src.exists() and src.is_file():
                os.link(src,out)
            else:
                raise ValueError("invalid hardlink")

def launch(argv, limit_mib, cwd, profile, timeout):
    def restrict():
        resource.setrlimit(resource.RLIMIT_CORE, (0,0))
        if limit_mib is not None:
            v = limit_mib * 1048576
            resource.setrlimit(resource.RLIMIT_AS, (v,v))
    env = {"HOME":str(profile),"TMPDIR":str(profile),"XDG_CONFIG_HOME":str(profile),
           "PATH":"/usr/bin:/bin","LANG":"C","MOZ_HEADLESS":"1",
           "MOZ_CRASHREPORTER_DISABLE":"1","MOZ_TELEMETRY_REPORTING":"0"}
    with (cwd/"probe.stdout").open("wb") as stdout,(cwd/"probe.stderr").open("wb") as stderr:
        try:
            p = subprocess.Popen(argv,cwd=cwd,env=env,stdout=stdout,stderr=stderr,
                                 preexec_fn=restrict,start_new_session=True)
        except OSError:
            return 127
        try:
            return p.wait(timeout=timeout)
        except subprocess.TimeoutExpired:
            os.killpg(p.pid,signal.SIGKILL)
            p.wait()
            return 124

def state(rc):
    return {0:"passed",124:"timeout",127:"launch_failed",-5:"sigtrap",
            -6:"sigabrt",-9:"sigkill",-11:"sigsegv"}.get(rc,"failed")

def probe(name):
    version=VERSIONS[name]
    root=Path(os.environ["RUNNER_TEMP"])/"firefox-lowva"/name
    root.mkdir(parents=True,exist_ok=True)
    repdir=root/"report"
    repdir.mkdir(exist_ok=True)
    result={"version":version,"engine":"Gecko/SpiderMonkey","candidate":name,
            "research_only":True,"hostinger_test":False,"sandbox_bypass":False,
            "reference_host_rlimit_as":"2g_to_4g","matrix":[]}
    try:
        base="https://ftp.mozilla.org/pub/firefox/releases/"+version+"/"
        ext=".tar.bz2" if name=="esr128" else ".tar.xz"
        relative="linux-x86_64/en-US/firefox-"+version+ext
        manifest=fetch(base+"SHA256SUMS",2500000)
        expected=checksum_for(manifest,relative)
        archive=fetch(base+relative,180000000)
        actual=hashlib.sha256(archive).hexdigest()
        if actual!=expected:
            raise ValueError("official Mozilla checksum mismatch")
        result["archive_sha256"]=actual
        extract(archive,root)
        del archive
        browser=root/"firefox"/"firefox"
        result["launcher_is_file"]=browser.is_file()
        result["launcher_is_symlink"]=browser.is_symlink()
        result["launcher_size"]=browser.stat().st_size if browser.exists() else None
        if not browser.is_file() or browser.stat().st_size==0:
            raise ValueError("missing Mozilla executable")
        browser.chmod(0o755)
        result["binary_sha256"]=hashlib.sha256(browser.read_bytes()).hexdigest()
        home=root/"home"
        home.mkdir()
        result["unlimited_version"]=state(launch([str(browser),"--version"],None,root,home,12))
        page=root/"inert.html"
        page.write_text(
            '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
            '<style>body{margin:0;background:#f2f4f8;font:18px sans-serif}'
            '.cols{display:flex;gap:12px;padding:12px}'
            '.tile{background:#176aba;color:white;padding:22px;border-radius:12px}'
            '@media(max-width:500px){.cols{flex-direction:column}}</style>'
            '<main class="cols"><div class="tile">Divi fixture</div>'
            '<div class="tile" id="js">No JS</div></main>'
            '<script>document.getElementById("js").textContent="JS executed"</script>',
            encoding="utf-8"
        )
        for limit in LIMITS:
            vrc=launch([str(browser),"--version"],limit,root,home,12)
            row={"as_mib":limit,"version_exit":vrc,"version":state(vrc),"png":"not_run"}
            if vrc==0:
                profile=root/("profile-"+str(limit))
                profile.mkdir()
                png=root/("inert-"+str(limit)+".png")
                cmd=[str(browser),"--headless","--no-remote","--profile",str(profile),
                     "--screenshot",str(png),"--window-size","390,360",page.as_uri()]
                rrc=launch(cmd,limit,root,home,35)
                row["png_exit"]=rrc
                row["png"]="failed"
                if rrc==0 and png.is_file():
                    with png.open("rb") as f: header=f.read(24)
                    if len(header)==24 and header[:8]==PNG_HEADER:
                        dimensions=struct.unpack(">II",header[16:24])
                        row["png_dims"]=list(dimensions)
                        row["png"]="passed" if dimensions==(390,360) else "wrong_dimensions"
                png.unlink(missing_ok=True)
                shutil.rmtree(profile,ignore_errors=True)
            result["matrix"].append(row)
        result["finished"]=True
    except Exception as exc:
        result["finished"]=False
        result["error_class"]=type(exc).__name__
        raise
    finally:
        (repdir/"results.json").write_text(json.dumps(result,indent=2,sort_keys=True)+"\n")
        if "GITHUB_STEP_SUMMARY" in os.environ:
            with open(os.environ["GITHUB_STEP_SUMMARY"],"a") as summary:
                summary.write("### Firefox "+version+" (CI only, not Hostinger)\n\n")
                summary.write("Unlimited --version: "+result.get("unlimited_version","not_run")+"\n\n")
                for row in result["matrix"]:
                    summary.write(str(row["as_mib"])+" MiB: --version "+row["version"]+
                                  ", inert PNG "+row["png"]+"\n\n")

if __name__=="__main__":
    if sys.argv[1:]==["--self-test"]:
        assert len(VERSIONS)==2 and 3072 in LIMITS
        example=b"a"*64+b"  linux-x86_64/en-US/firefox-140.17.0esr.tar.xz\n"
        assert checksum_for(example,"linux-x86_64/en-US/firefox-140.17.0esr.tar.xz")=="a"*64
        assert state(-5)=="sigtrap"
        assert target(Path("/tmp"),"firefox/a")==Path("/tmp/firefox/a")
        print("firefox_esr_lowva_self_test=passed")
    elif len(sys.argv)!=2 or sys.argv[1] not in VERSIONS:
        sys.exit("Specify esr140 or esr128")
    else:
        probe(sys.argv[1])
