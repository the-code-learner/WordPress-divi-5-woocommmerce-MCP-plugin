# Chromium 159 PartitionAlloc 32 GiB reservation: source-matched hypothesis

Status: 2026-12-10, diagnostic research only; **no modified browser is distributed**.

## Why this may explain the pre-preinit Hostinger SIGTRAP

Installed WordPress plugin 1.4.0-beta.108 on Hostinger reports
`RLIMIT_AS` soft and hard limits between 2 GiB and 4 GiB. Its bounded,
instrumented Chromium --version probe intercepted two exact **32 GiB**
`mmap64` attempts returning `ENOMEM` before the preload constructor.
The original uninstrumented Chromium version call also fails with SIGTRAP,
and the loader audit maps the trap to `chrome-headless-shell` before
`la_preinit`.

The exact pinned Chromium 159.0.8154.59 source at
`feb46ee808abee961e9321277b70b55697d3f8ad` contains:

- `base/allocator/partition_allocator/src/partition_alloc/partition_alloc_public_constants.h`:
  for ordinary Linux x86_64 without PartitionAlloc pointer compression,
  `kPoolMaxSize = 16 * kGiB`.
- `base/allocator/partition_allocator/src/partition_alloc/partition_address_space.h`:
  `kCorePoolSize = kPoolMaxSize`.
- `base/allocator/partition_allocator/src/partition_alloc/partition_address_space.cc`:
  `PartitionAddressSpace::Init()` computes `glued_pool_sizes =
  core_pool_size * 2` and passes it to `AllocPages` for one adjacent
  regular+BRP mapping. This is exactly **32 GiB**.

This is a **size and startup-stage match**, not a proven C++ call stack:
our exported `mmap64` interposer does not identify a source caller, and
different allocators or retries can request the same size.

Pinned upstream source links:
- https://github.com/chromium/chromium/blob/159.0.8154.59/base/allocator/partition_allocator/src/partition_alloc/partition_alloc_public_constants.h#L163-L173
- https://github.com/chromium/chromium/blob/159.0.8154.59/base/allocator/partition_allocator/src/partition_alloc/partition_address_space.h#L308-L334
- https://github.com/chromium/chromium/blob/159.0.8154.59/base/allocator/partition_allocator/src/partition_alloc/partition_address_space.cc#L147-L170

## Experiment: reduce only the PartitionAlloc pool capacity

On a disposable public GitHub-hosted free Ubuntu 22.04 VM, checkout the
exact Chromium 159 source commit and run `scripts/chromium-compact-pa-patch.py`.
This edits **only** the two 64-bit branches of `kPoolMaxSize`, from
8/16 GiB to 1 GiB. It leaves the 32-bit value unchanged.
Two adjacent core pools would then request **2 GiB** of virtual address
space rather than 32 GiB at `PartitionAddressSpace::Init()`.

Strict safeguards:
- The patch refuses any other Chromium commit, unexpected source layout,
  dirty target source, symlink, or missing path.
- Offline self-test verifies exactly two source changes and the unchanged
  32-bit branch.
- GN fails on unused arguments. The build does **not** disable V8 sandbox,
  V8 pointer compression, Chromium process sandbox, BRP, or arbitrary
  runtime protections.
- Only a fixed `--version` RLIMIT_AS matrix and an inert local PNG test
  are allowed. Never upload modified browser binaries, user HTML or logs.
- The experiment may fail GN, compile, runtime allocator invariants or
  performance. A pass at `--version` is not a real-page acceptance test.

Important: this change does NOT solve the additional large V8 sandbox
reservation needed to render JavaScript. A full Divi page on a 2–4 GiB
`RLIMIT_AS` account may still be impossible with stock V8. No claim
of screenshot success is made.

A modified allocator is **not production safe by default**. Before any
deployment it would need allocator hardening, process isolation, real
Divi screenshot parity and independent security review. Official Chrome,
browserless Go, and in-process PHP/GD remain unchanged on Hostinger.
