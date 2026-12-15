#!/usr/bin/env python3
"""Build the small production capture-helper overlay from the exact published runtime."""
import argparse
import gzip
import hashlib
import io
import json
import pathlib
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


def pinned_initramfs(archive):
    if archive.is_symlink() or archive.stat().st_size != BYTES or digest(archive) != PIN:
        raise ValueError("untrusted runtime archive")
    with zipfile.ZipFile(archive) as z:
        if len(z.infolist()) != 61:
            raise ValueError("unexpected runtime inventory")
        entry = z.getinfo("guest-small.cpio.gz")
        if not 0 < entry.file_size <= MAX_INIT or stat.S_IFMT(entry.external_attr >> 16) != stat.S_IFREG:
            raise ValueError("invalid pinned initramfs")
        return z.read(entry)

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


def build_overlay(original, helper, output):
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
    # devtmpfs moves over /dev, hiding the disk's /dev/shm.
    # Recreate it in the active device filesystem before mounting tmpfs.
    # Production requires the verified 64MiB mount.
    size = b"64"
    old = b"/bin/busybox mount -t tmpfs -o size=64m tmpfs /dev/shm"
    new = (b"if ! /bin/busybox mkdir -p /dev/shm || "
           b"! /bin/busybox mount -t tmpfs -o size=" + size +
           b"m,mode=1777 tmpfs /dev/shm; then echo GUEST_CAPTURE_SHM_MOUNT_FAILED; "
           b"/bin/busybox poweroff -f; exit 1; fi")
    # Replace the pinned command in the ephemeral guest snapshot.
    inject += (b"if ! /bin/busybox grep -Fqx '" + old + b"' /newroot/init ||\n"
               b"   ! /bin/busybox sed -i 's@^" + old + b"$@" +
               new + b"@' /newroot/init ||\n"
               b"   ! /bin/busybox grep -Fqx '" + new + b"' /newroot/init; then\n"
               b"  echo GUEST_CAPTURE_OVERLAY_FAILED\n"
               b"  /bin/busybox poweroff -f\n"
               b"  exit 1\nfi\n")
    launcher = (output.parent / "capture-launcher").read_bytes()
    if not 0 < len(launcher) <= MAX_HELPER or launcher[:4] != b"\x7fELF":
        raise ValueError("invalid static capture launcher")
    inject += b'''if ! /bin/busybox cp /mcp-capture-launcher /newroot/bin/chrome-launch ||
   ! /bin/busybox chmod 0755 /newroot/bin/chrome-launch ||
   ! /bin/busybox cmp /mcp-capture-launcher /newroot/bin/chrome-launch >/dev/null 2>&1; then
  echo GUEST_CAPTURE_OVERLAY_FAILED
  /bin/busybox poweroff -f
  exit 1
fi
echo GUEST_BEGINFRAME_LAUNCHER_APPLIED
'''
    proxy = (output.parent / "serial-proxy").read_bytes()
    if not 0 < len(proxy) <= MAX_HELPER or proxy[:4] != b"\x7fELF":
        raise ValueError("invalid static serial proxy")
    inject += b'''if ! /bin/busybox cp /mcp-capture-serial-proxy /newroot/bin/mcp-serial-proxy ||
   ! /bin/busybox chmod 0755 /newroot/bin/mcp-serial-proxy ||
   ! /bin/busybox cmp /mcp-capture-serial-proxy /newroot/bin/mcp-serial-proxy >/dev/null 2>&1; then
  echo GUEST_CAPTURE_OVERLAY_FAILED
  /bin/busybox poweroff -f
  exit 1
fi
echo GUEST_SERIAL_PROXY_OVERLAY_APPLIED
'''
    # Exact anchors on the verified immutable initramfs; no changes to
    # mount semantics or security, only fixed phase markers.
    before = b"""exec </dev/console >/dev/console 2>&1
/bin/busybox mount -t proc proc /proc
/bin/busybox mount -t sysfs sysfs /sys
/bin/busybox mount -t devtmpfs devtmpfs /dev
echo GUEST_EARLY_INIT_STARTED"""
    after = b"""exec </dev/console >/dev/console 2>&1
echo GUEST_INIT_ENTERED
echo GUEST_INIT_PROC_BEGIN
/bin/busybox mount -t proc proc /proc
if [ "$?" -eq 0 ]; then echo GUEST_INIT_PROC_OK; else echo GUEST_INIT_PROC_FAILED; fi
echo GUEST_INIT_SYS_BEGIN
/bin/busybox mount -t sysfs sysfs /sys
if [ "$?" -eq 0 ]; then echo GUEST_INIT_SYS_OK; else echo GUEST_INIT_SYS_FAILED; fi
echo GUEST_INIT_DEV_BEGIN
/bin/busybox mount -t devtmpfs devtmpfs /dev
if [ "$?" -eq 0 ]; then echo GUEST_INIT_DEV_OK; else echo GUEST_INIT_DEV_FAILED; fi
echo GUEST_EARLY_INIT_STARTED"""
    if init.count(before) != 1:
        raise ValueError("pinned early mount contract changed")
    patched = init.replace(before, after).replace(anchor, inject + anchor)
    archive = entry("mcp-capture-helper", payload, stat.S_IFREG | 0o755, 1)
    archive += entry("init", patched, stat.S_IFREG | 0o755, 2)
    archive += entry("mcp-capture-launcher", launcher, stat.S_IFREG | 0o755, 4)
    archive += entry("mcp-capture-serial-proxy", proxy, stat.S_IFREG | 0o755, 5)
    archive += entry("TRAILER!!!", b"", 0, 3)
    combined = original + gzip.compress(archive, compresslevel=9, mtime=0)
    if len(combined) > MAX_INIT:
        raise ValueError("overlay exceeds small initramfs bound")
    with output.open("xb") as f:
        f.write(combined)
    manifest = {
        "format": 2,
        "watchdog_sha256": digest(output.parent / "watchdog"),
        "watchdog_bytes": (output.parent / "watchdog").stat().st_size,
        "runtime_archive_sha256": PIN,
        "guest_abi": "chromium159-cdp-fullpage-v1",
        "profile": "cdp-bounded-boot-recovery-shm64-proxy-v8",
        "base_initrd_sha256": hashlib.sha256(original).hexdigest(),
        "overlay_sha256": hashlib.sha256(combined).hexdigest(),
        "overlay_bytes": len(combined),
    }
    with (output.parent / "manifest.json").open("x", encoding="utf-8") as f:
        json.dump(manifest, f, sort_keys=True, separators=(",", ":"))
        f.write("\n")
    print(f"CAPTURE_OVERLAY_BUILT base_bytes={len(original)} combined_bytes={len(combined)} helper_sha256={digest(helper)} overlay_sha256={manifest['overlay_sha256']}")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("archive", type=pathlib.Path)
    parser.add_argument("helper", type=pathlib.Path)
    parser.add_argument("output", type=pathlib.Path)
    args = parser.parse_args()
    build_overlay(pinned_initramfs(args.archive), args.helper, args.output)


if __name__ == "__main__":
    main()
