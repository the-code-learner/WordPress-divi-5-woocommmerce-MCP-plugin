#!/usr/bin/env python3
"""Verify actual Chromium PNG pixels using only Python's standard library.

The test page's external CSS sets red; external JavaScript changes it to green.
A non-green center pixel is a failing screenshot, not a cosmetic warning.
"""
import pathlib
import struct
import sys
import zlib


def png_pixel(path, wanted_width, wanted_height, expected='green'):
    data = pathlib.Path(path).read_bytes()
    if not (33 <= len(data) <= 26214400) or data[:8] != b"\x89PNG\r\n\x1a\n":
        raise ValueError("not_a_bounded_png")
    position = 8
    width = height = channels = None
    compressed = bytearray()
    while position + 12 <= len(data):
        size = struct.unpack_from(">I", data, position)[0]
        chunk = data[position + 4:position + 8]
        end = position + 12 + size
        if size > 26214400 or end > len(data):
            raise ValueError("invalid_png_chunk_bounds")
        content = data[position + 8:position + 8 + size]
        if chunk == b"IHDR":
            width, height, depth, kind, compress, filt, interlace = struct.unpack(">IIBBBBB", content)
            if (width, height) != (wanted_width, wanted_height):
                raise ValueError("viewport_mismatch")
            if depth != 8 or kind not in (2, 6) or compress or filt or interlace:
                raise ValueError("unsupported_png_pixel_layout")
            channels = 3 if kind == 2 else 4
        if chunk == b"IDAT":
            compressed.extend(content)
        if chunk == b"IEND":
            break
        position = end
    if not channels or not compressed:
        raise ValueError("missing_png_pixels")
    row_size = width * channels
    raw = zlib.decompress(bytes(compressed), bufsize=height * (row_size + 1))
    if len(raw) != height * (row_size + 1):
        raise ValueError("unexpected_scanline_size")
    prev = bytearray(row_size)
    middle = None
    offset = 0
    for y in range(height):
        filt = raw[offset]
        offset += 1
        cur = bytearray(raw[offset:offset + row_size])
        offset += row_size
        for i in range(row_size):
            a = cur[i - channels] if i >= channels else 0
            b = prev[i]
            c = prev[i - channels] if i >= channels else 0
            if filt == 1:
                cur[i] = (cur[i] + a) & 255
            elif filt == 2:
                cur[i] = (cur[i] + b) & 255
            elif filt == 3:
                cur[i] = (cur[i] + ((a + b) // 2)) & 255
            elif filt == 4:
                p = a + b - c
                distances = (abs(p - a), abs(p - b), abs(p - c))
                predictor = (a, b, c)[distances.index(min(distances))]
                cur[i] = (cur[i] + predictor) & 255
            elif filt != 0:
                raise ValueError("invalid_png_filter")
        if y == height // 2:
            x = width // 2
            middle = tuple(cur[x * channels:x * channels + 3])
        prev = cur
    if expected == 'green':
        if not middle or middle[1] < middle[0] + 35 or middle[1] < middle[2] + 25:
            raise ValueError("real_js_css_green_pixel_missing")
        marker = "GUEST_CDP_REAL_CSS_JS_PNG_PASS"
    elif expected == 'red':
        if not middle or middle[0] < middle[1] + 35 or middle[0] < middle[2] + 35:
            raise ValueError("real_css_only_red_pixel_missing")
        marker = "GUEST_CDP_REAL_CSS_ONLY_PNG_PASS"
    elif expected == 'blue':
        if not middle or middle[2] < middle[0] + 35 or middle[2] < middle[1] + 35:
            raise ValueError("real_anchor_blue_pixel_missing")
        marker = "GUEST_CDP_REAL_ANCHOR_PNG_PASS"
    else:
        raise ValueError("invalid_expected_pixel_mode")
    print(marker, wanted_width, wanted_height,
          "center_rgb", middle, "png_bytes", len(data))


if __name__ == "__main__":
    if len(sys.argv) not in (4, 5):
        raise SystemExit("usage: verify-cdp-png.py file width height [red]")
    expected = sys.argv[4] if len(sys.argv) == 5 else 'green'
    png_pixel(sys.argv[1], int(sys.argv[2]), int(sys.argv[3]), expected)
