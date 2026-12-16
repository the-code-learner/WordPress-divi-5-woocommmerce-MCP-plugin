# Chromium 159 low virtual address space: experimental A/B/C

> **Historical A/B/C design and fixed runner observations.** This report
> predates the complete A/B/C/D runtime-archive workflow and the
> source-matched Hostinger `PartitionAlloc` diagnosis. Current build
> status, package handling and production restrictions are documented in
> [Chromium compatibility status](chromium-compatibility-status.md).
> Unmerged PR experiments are **not installed plugin releases**.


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

## Host-specific address-space budget: finer bounded buckets

The initial Hostinger run only classified the soft and hard `RLIMIT_AS`
as somewhere between 256 MiB and 8 GiB. Without knowing which side of
4 GiB the host allows, a V8 build experiment cannot be accepted for
on-host use. The standalone, manifest-verified local probe now uses
fixed, privacy-bounded ranges: 256–512 MiB, 512 MiB–1 GiB, 1–2 GiB,
2–4 GiB, and 4–8 GiB (with the prior larger buckets unchanged).
There is no exact byte count, path, process identifier, browser URL,
or memory dump exposed through the WordPress Ability. The parser
recognizes the previous 256 MiB–8 GiB enum for older bundled probes.

A runner smoke test sets exactly six `RLIMIT_AS` boundaries for its
OWN child only, checks the returned enumeration, and exits. All
anonymous allocations are PROT_NONE and immediately unmapped; this
is NOT a test of physical RAM consumption. Hostinger results will
require a separately tested and installed WordPress diagnostic release.

## Phase 1 — hosted CI experiment

The existing experimental Chromium startup A/B workflow now tests
the stock, pinned Chrome 157 and 159 headless-shell binaries on Ubuntu 22.04 at these
fixed per-child RLIMIT_AS ceilings (MiB): 512, 1024, 2048, 4096,
8192, 16384, 32768, 65536. A bounded private log is reduced to one
of passed, timeout, sigtrap, sigabrt, killed, failed. No sandbox
bypass, arbitrary URLs or real WordPress pages. This tests CI hosting,
not the full Hostinger environment.

## Observed official Chromium 159 behavior in isolated GitHub CI

The first automated A/B workflow (run 48612423434, pinned Chrome for
Testing 159.0.8154.59 on Ubuntu 22.04) completed successfully.
The original headless-shell --version, without any sandbox bypass,
was classified as follows:

| RLIMIT_AS (MiB) | Result |
| ---: | --- |
| 512 | SIGTRAP |
| 1024 | SIGTRAP |
| 2048 | SIGTRAP |
| 4096 | SIGTRAP |
| 8192 | SIGTRAP |
| 16384 | SIGTRAP |
| 32768 | SIGTRAP |
| 65536 | passed |

This proves an address-space ceiling of 32 GiB is sufficient to trigger
the trap in a different Linux environment. It does NOT prove the exact
same failing call, security context or program counter as Hostinger.
It also does NOT establish that 64 GiB will work for all rendering tasks.
Therefore experiment B may be particularly important if a global
allocator reserves memory before V8 initialization.

Reference run:
https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48612423434

## Comparison with Chromium 157

A second pinned test of the official 157.0.8103.78 headless-shell
on Ubuntu 22.04 returned exactly the same startup classifications:
SIGTRAP at every tested limit from 512 MiB through 32768 MiB;
passed at 65536 MiB. This rules out simply reverting to Chromium
157 as a low-VA solution and also avoids distributing an older,
less secure browser. The identical thresholds in versions 157 and
159 do not identify which source component initiated the failure.

Run: https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48612889517

## Free GitHub Actions runner discovery — December 10, 2026

**Confirmed on actual standard, free-for-public GitHub-hosted runners**, not
speculative disk sizes:

| Runner | Free before cleanup | Free after bounded cleanup | Total root | RAM | CPUs |
| --- | ---: | ---: | ---: | ---: | ---: |
| ubuntu-22.04 | 86 GiB | **114 GiB** | 145 GiB | 16 GiB | 4 |
| ubuntu-24.04 | 84 GiB | **113 GiB** | 144 GiB | 16 GiB | 4 |

Evidence: https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48616682445

Free Linux hosted runners have sufficient disk *at job start after cleanup*
to attempt the >=100 GB recommended Chromium source build. This is measured
availability, not a GitHub guarantee: hosted images change and a build may
exceed disk, RAM or 6-hour per-job limits. Larger runners are billable even
for public repositories and are not used in this experiment.

Workflow chromium-free-build-a.yml performs an ACTUAL experimental
Chromium source checkout + GN + headless_shell build for variant A on
Ubuntu 22.04. It pins the source to the exact Chromium 159 tag commit
feb46ee808abee961e9321277b70b55697d3f8ad, which contains V8
f2f87d7723b08e31fde6cca9148937ce907309cf in DEPS. To limit
build footprint it sets symbol_level = 0, compiles at most two
translation units concurrently, and measures virtual-address startup.
The output remains a private CI diagnostic, NOT a browser release.

Because sandbox V8 is disabled in this variant, no compiled browser is
automatically distributed or exposed to actual WordPress/Divi content.
Hostinger stays on the official bundled Chromium with Go/PHP fallbacks.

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
