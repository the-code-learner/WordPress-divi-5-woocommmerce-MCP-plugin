#!/usr/bin/env python3
"""CI-only proof of a small capture-helper overlay on the exact pinned runtime."""
import argparse
import gzip
import hashlib
import io
import pathlib
import re
import stat
import zipfile

PIN = "f6a878021ba976e32e36eef0238d7a4a16095cb4a1514f4b67a536f4b18f8e69"
BYTES = 175172105
MAX_HELPER = 4 * 1024 * 1024
MAX_INIT = 8 * 1024 * 1024


def digest(path):
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()


def extract_pinned(archive, target):
    if archive.is_symlink() or archive.stat().st_size != BYTES or digest(archive) != PIN:
        raise ValueError("untrusted runtime archive")
    target.mkdir(mode=0o700, parents=True, exist_ok=False)
    with zipfile.ZipFile(archive) as z:
        entries = z.infolist()
        if len(entries) != 61:
            raise ValueError("unexpected runtime inventory")
        seen = set()
        for e in entries:
            name = e.filename
            if (not re.fullmatch(r"[a-zA-Z0-9._/-]{1,200}", name)
                or any(x in ("", ".", "..") for x in name.split("/"))
                or name in seen or stat.S_IFMT(e.external_attr >> 16) != stat.S_IFREG
                or not 0 < e.file_size <= 750000000):
                raise ValueError("invalid pinned runtime inventory")
            seen.add(name)
            path = target / name
            path.parent.mkdir(parents=True, exist_ok=True)
            with z.open(e) as inp, path.open("xb") as out:
                for chunk in iter(lambda: inp.read(1024 * 1024), b""):
                    out.write(chunk)
            path.chmod((e.external_attr >> 16) & 0o777)


def original_init(compressed):
    # Parse only verified cpio data; never extract to host paths.
    with gzip.GzipFile(fileobj=io.BytesIO(compressed)) as f:
        data = f.read(MAX_INIT + 1)
    if len(data) > MAX_INIT:
        raise ValueError("unexpected initramfs size")
    pos = 0
    while pos + 110 <= len(data):
        header = data[pos:pos + 110]
        if header[:6] != b"070701":
            raise ValueError("unexpected cpio format")
        fields = [int(header[6 + i * 8:14 + i * 8], 16) for i in range(13)]
        size, namesize = fields[6], fields[11]
        pos += 110
        name = data[pos:pos + namesize]
        if not name.endswith(b"\0"):
            raise ValueError("invalid cpio name")
        pos = (pos + namesize + 3) & ~3
        payload = data[pos:pos + size]
        if len(payload) != size:
            raise ValueError("truncated cpio entry")
        pos = (pos + size + 3) & ~3
        if name in (b"init\0", b"./init\0"):
            if not stat.S_ISREG(fields[1]) or not size:
                raise ValueError("invalid init script")
            return payload
        if name == b"TRAILER!!!\0":
            break
    raise ValueError("missing init script")


def entry(name, payload, mode, ino):
    name = name.encode("ascii") + b"\0"
    fields = [ino, mode, 0, 0, 1, 0, len(payload), 0, 0, 0, 0, len(name), 0]
    out = b"070701" + b"".join(f"{n:08x}".encode("ascii") for n in fields) + name
    out += b"\0" * ((-len(out)) % 4)
    out += payload
    return out + b"\0" * ((-len(out)) % 4)


def build_overlay(runtime, helper, output):
    original = (runtime / "guest-small.cpio.gz").read_bytes()
    init = original_init(original)
    anchor = b"exec /bin/busybox switch_root /newroot /init"
    if init.count(anchor) != 1:
        raise ValueError("pinned early init contract changed")
    payload = helper.read_bytes()
    if not 0 < len(payload) <= MAX_HELPER or payload[:4] != b"\x7fELF":
        raise ValueError("invalid static helper")
    # Only the ephemeral QEMU -snapshot guest root receives the replacement.
    # A missing copy/check must terminate rather than quietly use old code.
    inject = b'''if ! /bin/busybox cp /mcp-capture-helper /newroot/bin/mcp-cdp-capture ||
   ! /bin/busybox chmod 0755 /newroot/bin/mcp-cdp-capture ||
   ! /bin/busybox cmp /mcp-capture-helper /newroot/bin/mcp-cdp-capture >/dev/null 2>&1; then
  echo GUEST_CAPTURE_OVERLAY_FAILED
  /bin/busybox poweroff -f
  exit 1
fi
echo GUEST_CAPTURE_OVERLAY_APPLIED
'''
    patched = init.replace(anchor, inject + anchor)
    archive = entry("mcp-capture-helper", payload, stat.S_IFREG | 0o755, 1)
    archive += entry("init", patched, stat.S_IFREG | 0o755, 2)
    archive += entry("TRAILER!!!", b"", 0, 3)
    combined = original + gzip.compress(archive, compresslevel=9, mtime=0)
    if len(combined) > MAX_INIT:
        raise ValueError("overlay exceeds small initramfs bound")
    with output.open("xb") as f:
        f.write(combined)
    print(f"CAPTURE_OVERLAY_BUILT base_bytes={len(original)} combined_bytes={len(combined)} helper_sha256={digest(helper)}")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("archive", type=pathlib.Path)
    parser.add_argument("runtime", type=pathlib.Path)
    parser.add_argument("helper", type=pathlib.Path)
    parser.add_argument("output", type=pathlib.Path)
    args = parser.parse_args()
    extract_pinned(args.archive, args.runtime)
    build_overlay(args.runtime, args.helper, args.output)


if __name__ == "__main__":
    main()
