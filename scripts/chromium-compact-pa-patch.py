#!/usr/bin/env python3
"""Experimental, exact-revision PartitionAlloc pool reduction for isolated CI only.

Never package or deploy this modified browser. Chromium's allocator relies on
the size, alignment and separation of its pools for security and correctness.
"""
from pathlib import Path
import subprocess
import sys

CHROME_SHA = "feb46ee808abee961e9321277b70b55697d3f8ad"
CONSTANTS = Path("base/allocator/partition_allocator/src/partition_alloc/partition_alloc_public_constants.h")
OLD_8G = "constexpr size_t kPoolMaxSize = 8 * kGiB;"
OLD_16G = "constexpr size_t kPoolMaxSize = 16 * kGiB;"
NEW = "constexpr size_t kPoolMaxSize = 1 * kGiB;"


def compact(text):
    # This is intentionally a very narrow source patch. The selected Chromium
    # tag has two 64-bit branches and a separate untouched 32-bit 4 GiB branch.
    if text.count(OLD_8G) != 1 or text.count(OLD_16G) != 1:
        raise ValueError("Unexpected Chromium PartitionAlloc constant layout")
    if "constexpr size_t kPoolMaxSize = 4 * kGiB;" not in text:
        raise ValueError("Missing unchanged 32-bit pool constant")
    return text.replace(OLD_8G, NEW).replace(OLD_16G, NEW)


def main(argv):
    if argv == ["--self-test"]:
        fixture = "\n".join([OLD_8G, OLD_16G,
                             "constexpr size_t kPoolMaxSize = 4 * kGiB;"])
        patched = compact(fixture)
        assert patched.count(NEW) == 2
        assert "constexpr size_t kPoolMaxSize = 4 * kGiB;" in patched
        for invalid in [fixture.replace(OLD_8G, ""),
                        fixture.replace(OLD_16G, ""),
                        fixture + "\n" + OLD_16G]:
            try:
                compact(invalid)
            except ValueError:
                continue
            raise AssertionError("Invalid source layout accepted")
        print("compact_pa_source_smoke=passed")
        return 0
    if len(argv) != 1:
        print("Expected exact Chromium checkout directory", file=sys.stderr)
        return 64
    src = Path(argv[0]).resolve(strict=True)
    actual_sha = subprocess.check_output(
        ["git", "-C", str(src), "rev-parse", "HEAD"], text=True).strip()
    if actual_sha != CHROME_SHA:
        raise ValueError("Refusing source other than exact Chromium 159.0.8154.59")
    target = src / CONSTANTS
    if not target.is_file() or target.is_symlink():
        raise ValueError("Missing regular PartitionAlloc constants source file")
    dirty = subprocess.run(
        ["git", "-C", str(src), "diff", "--quiet", "--", str(CONSTANTS)],
        check=False)
    if dirty.returncode != 0:
        raise ValueError("Refusing to overwrite modified PartitionAlloc source")
    original = target.read_text(encoding="utf-8")
    patched = compact(original)
    target.write_text(patched, encoding="utf-8")
    print("partitionalloc_compact_pool=applied")
    print("chromium_source=159.0.8154.59")
    print("pool_size_gib_each=1")
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main(sys.argv[1:]))
    except (OSError, ValueError, subprocess.CalledProcessError) as exc:
        # Fixed category only. No local paths, private command output or source.
        print("compact_pa_source_patch=failed", file=sys.stderr)
        sys.exit(65)
