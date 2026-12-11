#!/usr/bin/env python3
"""Offline Chromium-E rendering / V8 smoke; never deploy the weakened browser.

Runs only a synthetic repository fixture and a locally generated JS page.
The test emits bounded outcome records plus synthetic PNGs; it never
contacts a remote render service or disables Chromium's process sandbox.
"""
import csv
import pathlib
import struct
import subprocess
import sys
import zlib

PNG_SIGNATURE = bytes((137, 80, 78, 71, 13, 10, 26, 10))
HEIGHT = 800


def png_chunk(kind, payload):
    chunk = kind + payload
    return (struct.pack(">I", len(payload)) + chunk
            + struct.pack(">I", zlib.crc32(chunk) & 0xFFFFFFFF))


def validate_png(path, width):
    data = path.read_bytes()
    if not (PNG_SIGNATURE == data[:8] and 150 < len(data) < 4000000):
        raise ValueError("Invalid/oversize PNG signature or size")
    offset, idat, image = 8, [], None
    while offset + 12 <= len(data):
        size = struct.unpack_from(">I", data, offset)[0]
        if size > 4000000 or offset + size + 12 > len(data):
            raise ValueError("Invalid chunk bounds")
        kind = data[offset + 4:offset + 8]
        payload = data[offset + 8:offset + 8 + size]
        expected = struct.unpack_from(">I", data, offset + 8 + size)[0]
        if zlib.crc32(kind + payload) & 0xFFFFFFFF != expected:
            raise ValueError("Invalid chunk CRC")
        offset += size + 12
        if kind == b"IHDR":
            if len(payload) != 13:
                raise ValueError("Invalid IHDR size")
            w, h, depth, typ, compression, filtering, interlace = struct.unpack(">IIBBBBB", payload)
            if (w, h) != (width, HEIGHT) or depth != 8 or typ not in (2, 6):
                raise ValueError("Unexpected PNG dimensions or color format")
            if compression or filtering or interlace:
                raise ValueError("Unexpected PNG compression/interlace")
            image = (w, h, 3 if typ == 2 else 4)
        elif kind == b"IDAT":
            idat.append(payload)
        elif kind == b"IEND":
            break
    if image is None or not idat:
        raise ValueError("Incomplete PNG")
    w, h, bpp = image
    stride = w * bpp
    raw = zlib.decompress(b"".join(idat))
    if len(raw) != (stride + 1) * h:
        raise ValueError("Invalid uncompressed PNG length")
    previous = bytearray(stride)
    sample_header = sample_red = None
    pos = 0
    # Decode just enough scanlines to verify actual white header/red hero CSS.
    for y in range(101):
        filt = raw[pos]
        pos += 1
        src = raw[pos:pos + stride]
        pos += stride
        cur = bytearray(stride)
        for i, value in enumerate(src):
            left = cur[i - bpp] if i >= bpp else 0
            above = previous[i]
            upper_left = previous[i - bpp] if i >= bpp else 0
            if filt == 0:
                predictor = 0
            elif filt == 1:
                predictor = left
            elif filt == 2:
                predictor = above
            elif filt == 3:
                predictor = (left + above) // 2
            elif filt == 4:
                p = left + above - upper_left
                a, b, c = abs(p - left), abs(p - above), abs(p - upper_left)
                predictor = left if a <= b and a <= c else above if b <= c else upper_left
            else:
                raise ValueError("Unsupported PNG filter")
            cur[i] = (value + predictor) & 255
        if y == 10:
            sample_header = tuple(cur[10 * bpp:10 * bpp + 3])
        if y == 100:
            sample_red = tuple(cur[10 * bpp:10 * bpp + 3])
        previous = cur
    if not (sample_header and all(x >= 225 for x in sample_header)):
        raise ValueError("White header not present")
    if not (sample_red and sample_red[0] >= 165
            and sample_red[1] < 95 and sample_red[2] < 95):
        raise ValueError("Red CSS hero not present")
    return "png_css_pixels_verified"


def self_test():
    width, h = 390, HEIGHT
    def line(y):
        rgb = b"\xff\xff\xff" if y < 52 else b"\xd3\x00\x00"
        return b"\x00" + rgb * width
    packed = zlib.compress(b"".join(line(y) for y in range(h)), 6)
    buf = (PNG_SIGNATURE
           + png_chunk(b"IHDR", struct.pack(">IIBBBBB", width, h, 8, 2, 0, 0, 0))
           + png_chunk(b"IDAT", packed)
           + png_chunk(b"IEND", b""))
    import tempfile
    with tempfile.TemporaryDirectory() as td:
        target = pathlib.Path(td) / "generated.png"
        target.write_bytes(buf)
        assert validate_png(target, width) == "png_css_pixels_verified"
        try:
            validate_png(target, 768)
        except ValueError:
            pass
        else:
            raise AssertionError("Mismatched width was accepted")
        target.write_bytes(buf[:28] + b"bad" + buf[31:])
        try:
            validate_png(target, width)
        except ValueError:
            pass
        else:
            raise AssertionError("Corrupt PNG was accepted")
    print("chromium_E_png_probe_self_test=passed")


def classify_code(rc):
    if rc == 0:
        return "process_success"
    if rc is None:
        return "timeout"
    if rc in (-5, 133):
        return "sigtrap"
    if rc in (-6, 134):
        return "sigabrt"
    if rc in (-11, 139):
        return "sigsegv"
    return "failed"


def main(args):
    if args == ["--self-test"]:
        self_test()
        return 0
    if len(args) != 2:
        print("usage: chromium-e-offline-raster.py BINARY OUTPUT_DIR", file=sys.stderr)
        return 64
    binary = pathlib.Path(args[0]).resolve(strict=True)
    outdir = pathlib.Path(args[1]).resolve()
    if not binary.is_file() or not (binary.stat().st_mode & 0o111):
        print("Executable Chromium E required", file=sys.stderr)
        return 64
    fixture = pathlib.Path("tests/RendererBench/offline-divi-like.html").resolve(strict=True)
    if not fixture.is_file():
        return 65
    outdir.mkdir(parents=True, exist_ok=True)
    js_fixture = outdir / "v8-inert.html"
    js_fixture.write_text(
        '<!doctype html><meta charset="utf-8"><body>'
        '<script>document.body.setAttribute("data-mcp-v8","ready");</script>'
        '</body>', encoding="utf-8")
    records = []

    def probe(kind, width, ceiling_mib):
        label = f"{kind}-{width}-{ceiling_mib}"
        profile = outdir / ("profile-" + label)
        target = outdir / (label + ".png")
        cli = [str(binary), "--headless", "--disable-gpu",
               "--disable-background-networking", "--disable-extensions",
               "--no-first-run", f"--user-data-dir={profile}",
               f"--window-size={width},{HEIGHT}"]
        if kind == "raster":
            cli.extend([f"--screenshot={target}", fixture.as_uri()])
        else:
            cli.extend(["--dump-dom", js_fixture.as_uri()])
        if ceiling_mib != "unlimited":
            size = int(ceiling_mib) * 1048576
            cli = ["prlimit", f"--as={size}:{size}", "--"] + cli
        try:
            result = subprocess.run(cli, stdout=subprocess.PIPE,
                                    stderr=subprocess.DEVNULL,
                                    timeout=25, check=False)
            code = result.returncode
            status = classify_code(code)
            if code == 0:
                if kind == "raster":
                    try:
                        status = validate_png(target, width)
                    except (ValueError, OSError, zlib.error):
                        status = "invalid_png_or_css"
                else:
                    status = ("js_dom_verified" if
                              b'data-mcp-v8="ready"' in result.stdout
                              else "js_not_executed")
        except subprocess.TimeoutExpired:
            code, status = 124, "timeout"
        records.append((kind, width, ceiling_mib, status, code))
        print(f"probe={kind} width={width} limit_mib={ceiling_mib} result={status}")

    for width in (390, 768, 1440):
        probe("raster", width, "unlimited")
    for cap in (512, 1024, 2048, 4096, 8192, 32768):
        probe("raster", 390, cap)
    for cap in ("unlimited", 512, 1024, 2048, 4096):
        probe("javascript", 390, cap)

    with (outdir / "results.csv").open("w", newline="", encoding="utf-8") as f:
        writer = csv.writer(f)
        writer.writerow(("test", "width", "virtual_as_mib", "status", "exit_code"))
        writer.writerows(records)
    must_pass = {("raster", w, "unlimited"): "png_css_pixels_verified"
                 for w in (390, 768, 1440)}
    must_pass[("javascript", 390, "unlimited")] = "js_dom_verified"
    passed = all(
        next((status for kind, width, ceiling, status, rc in records
              if (kind, width, ceiling) == key), None) == expected
        for key, expected in must_pass.items()
    )
    print("chromium_E_unrestricted_visual_and_js=" +
          ("passed" if passed else "failed"))
    # Unlike '--version', this proves that the Chromium renderer and V8 JS
    # actually ran under a fixed virtual-address ceiling. Report each limit
    # separately without treating this weakened E variant as deployable.
    for cap in (512, 1024, 2048, 4096):
        outcomes = [
            status for kind, width, ceiling, status, rc in records
            if (kind, width, ceiling) in (
                ("raster", 390, cap),
                ("javascript", 390, cap),
            )
        ]
        low_va_ok = set(outcomes) == {"png_css_pixels_verified", "js_dom_verified"}
        print(f"chromium_E_lowva_raster_and_js_{cap}MiB=" +
              ("passed" if low_va_ok else "not_verified"))
    return 0 if passed else 1


if __name__ == "__main__":
    try:
        sys.exit(main(sys.argv[1:]))
    except (OSError, ValueError, subprocess.SubprocessError) as exc:
        print("chromium_E_probe_setup=failed", file=sys.stderr)
        sys.exit(65)
