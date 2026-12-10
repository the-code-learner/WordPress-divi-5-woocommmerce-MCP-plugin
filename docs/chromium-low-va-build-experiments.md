# Chromium 159 low virtual address space: experimental A/B/C

## Evidence and risk

Hostinger on plugin beta107 has hard RLIMIT_AS below 8 GiB. During a
separate instrumented Chromium 159.0.8154.59 --version, two mmap64
reservations of exactly 32 GiB and one 256 MiB–16 GiB request return
ENOMEM before the interposer constructor. Both unmodified and
instrumented Chromium --version runs terminate with SIGTRAP.

This demonstrates virtual-address allocation failures inside Chromium.
It is not proof of the specific caller or that any one allocation
caused the SIGTRAP. Physical RAM usage is a different quantity.
Current upstream V8 has configurations with an 8 GiB minimum sandbox
reservation; therefore attributing all 32 GiB calls to V8 is premature.

## Phase 1 — hosted CI experiment

The existing experimental Chromium startup A/B workflow now tests
the stock, pinned Chrome 159 headless-shell on Ubuntu 22.04 at these
fixed per-child RLIMIT_AS ceilings (MiB): 512, 1024, 2048, 4096,
8192, 16384, 32768, 65536. A bounded private log is reduced to one
of passed, timeout, sigtrap, sigabrt, killed, failed. No sandbox
bypass, arbitrary URLs or real WordPress pages. This tests CI hosting,
not the full Hostinger environment.

## Phase 2 — manually provisioned source builder

Compiling Chromium requires >=100 GiB of free disk according to
official Chromium Linux documentation, so a standard GitHub-hosted
runner cannot be assumed sufficient. The optional GitHub workflow
chromium-low-va-build.yml uses only a pre-provisioned Linux x64 runner
labelled chromium-builder, with Chromium source at /opt/chromium-159/src,
depot_tools, GN and autoninja already installed.

Prepare source on that runner following official Chromium checkout
instructions, then select and synchronize the fixed tag:

    cd /opt/chromium-159/src
    git fetch origin refs/tags/159.0.8154.59
    git checkout --detach FETCH_HEAD
    cd ..
    gclient sync -D

Before build, the script requires that HEAD equals tag 159.0.8154.59,
source paths are present, tools are installed, and >=100 GiB is free.
It invokes GN with --fail-on-unused-args, builds the actual
headless_shell target and tests the resulting binary. It prints only
fixed states and SHA256 hashes; NO binary artifact or production
WordPress release is created.

The workflow_dispatch input permits exactly one variant per run:

- A: v8_enable_sandbox = false. Tests removing the V8 heap sandbox
  reservation, with Chromium process sandbox switches unchanged.
- B: A plus use_partition_alloc_as_malloc = false and
  enable_backup_ref_ptr_support = false. Tests CEF-like allocator
  configuration, reducing additional allocator hardening.
- C: A plus v8_enable_pointer_compression = false. Compatibility
  experiment only; may fail GN checks or compile.

These variants intentionally weaken or alter protections.
They MUST NOT automatically replace official Chromium. No variant
may be enabled for untrusted websites without a separate security
review, process sandbox verification and strict same-site constraints.

## Acceptance

1. GN arg validation, complete compile and normal --version.
2. Version probe under bounded RLIMIT_AS, with no SIGTRAP.
3. PNG screenshot of an inert local HTML/CSS/JS fixture with pixel check.
4. Pixel-by-pixel comparison of real Divi draft screenshots with
   official Chromium, on an authorized hosting installation.
5. Separate security review before any opt-in exposure to website
   content or any release asset.

The current WordPress release remains official Chromium with existing
Go and Dompdf/GD fallback renderers. No Cloud browser or remote page
rendering is added.

References:
- https://chromium.googlesource.com/chromium/src/+/main/docs/linux/build_instructions.md
- https://v8.dev/blog/sandbox
- https://github.com/chromiumembedded/cef/blob/master/tools/gn_args.py
- https://gn.googlesource.com/gn/+/main/docs/reference.md
