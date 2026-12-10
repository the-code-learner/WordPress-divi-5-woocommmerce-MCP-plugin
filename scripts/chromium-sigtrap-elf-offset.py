#!/usr/bin/env python3
"""Read-only, bounded ELF64 x86-64 mapping for the published browser's SIGTRAP.

Input is a verified official public release binary on ephemeral GitHub Actions.
No WordPress URL, credentials, signals, process attachment or browser execution.
"""
import pathlib
import struct
import sys

OFFSET = 0x84057F6
RECORDED_VMA = 0x84067F6
PT_LOAD = 1
PF_X = 1


def map_offset(blob, offset):
    if blob[:4] != b"\x7fELF" or blob[4] != 2 or blob[5] != 1:
        raise ValueError("Not little-endian ELF64")
    if len(blob) < 64 or struct.unpack_from("<H", blob, 18)[0] != 62:
        raise ValueError("Not ELF64 x86-64")
    phoff = struct.unpack_from("<Q", blob, 32)[0]
    phentsize = struct.unpack_from("<H", blob, 54)[0]
    phnum = struct.unpack_from("<H", blob, 56)[0]
    if phentsize < 56 or not 1 <= phnum <= 256:
        raise ValueError("Invalid program headers")
    for idx in range(phnum):
        loc = phoff + idx * phentsize
        if loc + 56 > len(blob):
            raise ValueError("Truncated program headers")
        ptype, flags, poff, vaddr, _, filesz, _, _ = struct.unpack_from(
            "<IIQQQQQQ", blob, loc
        )
        if ptype == PT_LOAD and (flags & PF_X) and poff <= offset < poff + filesz:
            if offset >= len(blob):
                raise ValueError("ELF mapping extends past file")
            return vaddr + offset - poff, poff, vaddr
    raise ValueError("Fault offset does not fall in an executable PT_LOAD")


# Read a *fixed* read-only ELF address referenced by the verified disassembly.
# The preceding instructions load this five-character label immediately before
# the intentional INT3. On the exact Chromium 159 source,
# HandlePoolAllocFailure() uses PA_DEBUG_DATA_ON_STACK("error", ...).
DEBUG_LABEL_VMA = 0x0E57835
DEBUG_LABEL_LENGTH = 5


def read_readonly_elf_bytes(blob, vma, length):
    if blob[:4] != bytes((0x7f, 0x45, 0x4c, 0x46)) or blob[4] != 2 or blob[5] != 1:
        raise ValueError("Not ELF64 little-endian")
    phoff = struct.unpack_from("<Q", blob, 32)[0]
    phentsize = struct.unpack_from("<H", blob, 54)[0]
    phnum = struct.unpack_from("<H", blob, 56)[0]
    if phentsize < 56 or not 1 <= phnum <= 256:
        raise ValueError("Invalid program headers")
    for idx in range(phnum):
        loc = phoff + idx * phentsize
        if loc + 56 > len(blob):
            raise ValueError("Truncated program headers")
        ptype, flags, poff, addr, _, filesz, _, _ = struct.unpack_from(
            "<IIQQQQQQ", blob, loc
        )
        if (ptype == PT_LOAD and (flags & 4) and not (flags & PF_X)
                and addr <= vma and vma + length <= addr + filesz):
            offset = poff + vma - addr
            if offset + length > len(blob):
                raise ValueError("RO data extends beyond input")
            return blob[offset:offset + length]
    return None


def inspect(blob, file_offset):
    pc, segment_offset, segment_vma = map_offset(blob, file_offset)
    before = blob[file_offset - 1] if file_offset else None
    at_pc = blob[file_offset]
    window = blob[max(0, file_offset - 24):file_offset + 24]
    return {
        "elf_fault_offset": f"0x{file_offset:x}",
        "mapped_vma": f"0x{pc:x}",
        "recorded_hostinger_vma": f"0x{RECORDED_VMA:x}",
        "hostinger_vma_match": "yes" if pc == RECORDED_VMA else "no",
        "executable_segment_offset": f"0x{segment_offset:x}",
        "executable_segment_vma": f"0x{segment_vma:x}",
        "instruction_byte_preceding_rip": f"0x{before:02x}" if before is not None else "none",
        "instruction_byte_at_rip": f"0x{at_pc:02x}",
        "preceding_byte_int3": "yes" if before == 0xCC else "no",
        "rip_byte_int3": "yes" if at_pc == 0xCC else "no",
        "hex_window_24_before_after": window.hex(),
    }


def self_test():
    data = bytearray(0x2100)
    data[:6] = b"\x7fELF\x02\x01"
    struct.pack_into("<H", data, 18, 62)
    struct.pack_into("<Q", data, 32, 64)
    struct.pack_into("<H", data, 54, 56)
    struct.pack_into("<H", data, 56, 1)
    struct.pack_into("<IIQQQQQQ", data, 64,
                     PT_LOAD, 5, 0x1000, 0x2000, 0, 0x1000, 0x1000, 0x1000)
    data[0x110F] = 0xCC
    data[0x1110] = 0x90
    result = inspect(bytes(data), 0x1110)
    assert result["mapped_vma"] == "0x2110"
    assert result["preceding_byte_int3"] == "yes"
    assert result["rip_byte_int3"] == "no"
    assert result["hostinger_vma_match"] == "no"
    try:
        map_offset(bytes(data), 0x0500)
    except ValueError:
        pass
    else:
        raise AssertionError("Non-executable offset accepted")
    print("elf_pc_mapping_self_test=passed")


def main():
    if len(sys.argv) == 2 and sys.argv[1] == "--self-test":
        self_test()
        return 0
    if len(sys.argv) != 2:
        print("usage: chromium-sigtrap-elf-offset.py BINARY", file=sys.stderr)
        return 64
    blob = pathlib.Path(sys.argv[1]).read_bytes()
    try:
        out = inspect(blob, OFFSET)
    except ValueError:
        print("elf_offset_verification=failed", file=sys.stderr)
        return 65
    print("elf_offset_verification=passed")
    try:
        label = read_readonly_elf_bytes(blob, DEBUG_LABEL_VMA, DEBUG_LABEL_LENGTH)
    except ValueError:
        label = None
    # Finite whitelist: do not print arbitrary bytes, paths, or strings.
    out["suspected_partitionalloc_debug_label"] = (
        "error" if label == b"error" else "not_confirmed"
    )
    for k, v in out.items():
        print(f"{k}={v}")
    # Output is only public, fixed-version binary metadata. Do not equate an
    # INT3 byte with a confirmed PartitionAlloc source-level stack trace.
    return 0


if __name__ == "__main__":
    sys.exit(main())
