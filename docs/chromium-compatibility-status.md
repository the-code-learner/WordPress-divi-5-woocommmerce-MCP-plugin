# Chromium on-host compatibility — verified status and acceptance gates

**Status snapshot: 11 December 2026.** This is an operational guide for
the published WordPress plugin; not a claim that an experimental browser is
released or that its memory behavior will generalize to other hosts.

## What is actually installed

- The authorized Hostinger development installation was checked through
  `divi5-woocommerce-mcp/get-status`: **1.4.0-beta.109** is installed.
- Official plugin ZIPs bundle Chrome for Testing **159.0.8154.59** and its
  matching runtime/ELF loader. The WordPress site does not contact an
  external rendering browser, remote screenshot service, or visitor's browser.
- Admin-only `divi-browser-diagnostics` still reports Chromium
  `--version` fails with `local_browser_sigtrap`. The real browser's
  fixed inert raster test is therefore **not run** and no browser screenshot
  has passed on this installation. The same verified beta.109 also shipped the linear full-snapshot journal and the PHP/Go historical CSS-subset PNG Abilities; those do not require or fix real Chromium startup.
- The same on-host probe reports a **2–4 GiB** `RLIMIT_AS` ceiling for
  both soft and hard limits; 256 MiB `mmap(PROT_NONE)` works, and 16/32 GiB
  reservations fail with `ENOMEM`. These are **virtual address space**
  reservations, not committed RAM requirements.
- Instrumented exported-libc `mmap64` calls include **two exact 32 GiB**
  failed reservations before a preinitialization marker. This does not
  encompass direct syscalls or private libc implementations.

## Why the signal is attributed to Chromium's allocator

Static analysis of the hash-verified beta.108 bundled binary maps the
Hostinger ELF file offset `0x84057f6` to VMA `0x84067f6`; an `INT3`
byte is present at VMA `0x84067f5` (RIP-1). The nearby instruction sequence
passes an `error` string matching `PartitionAlloc`'s
`HandlePoolAllocFailure()` implementation, which deliberately calls
`PA_CHECK(false)`.

In the *pinned* Chromium source, a normal 64-bit Linux
`PartitionAddressSpace::Init()` reserves
`2 * kCorePoolSize = 2 * 16 GiB = 32 GiB` for adjacent regular/BRP
allocator pools. Together these independent findings strongly support an
intentional **PartitionAlloc allocation-failure trap**. This is not a
symbolized source-level stack trace and does not guarantee that only
PartitionAlloc prevents Chromium from rendering under 4 GiB.

Exact pinned upstream source:
- [Pool sizes](https://github.com/chromium/chromium/blob/159.0.8154.59/base/allocator/partition_allocator/src/partition_alloc/partition_alloc_public_constants.h#L163-L173)
- [Pool initialization and fatal check](https://github.com/chromium/chromium/blob/159.0.8154.59/base/allocator/partition_allocator/src/partition_alloc/partition_address_space.cc#L64-L86)
- [32 GiB allocation site](https://github.com/chromium/chromium/blob/159.0.8154.59/base/allocator/partition_allocator/src/partition_alloc/partition_address_space.cc#L147-L170)

The `libgpg-error.so.0` ELF library is a normal dependency through
`libdbus-1.so.3 → libsystemd.so.0 → libgcrypt.so.20` and passed isolated
loading tests. It is not demonstrated to cause the trap.

## Four full Chromium source variants: research only

All variants target **Chromium 159.0.8154.59**, source commit
`feb46ee808abee961e9321277b70b55697d3f8ad`.
Compilation and short-version tests happen on standard free GitHub Actions
runners for a **public** repository. The variants are **not included in
beta.109** and are not installed on Hostinger.

| Variant | Source/build changes | Risk / goal |
| --- | --- | --- |
| A | `v8_enable_sandbox=false` | Tests the effect of V8's large virtual reservation; **not production safe** for untrusted content |
| B | A plus alternate PartitionAlloc allocation settings (`use_partition_alloc_as_malloc=false`, backup-ref-pointer and alloc-token options) | Tests allocator behavior; retains **V8 sandbox-disabled risk** |
| C | A plus `v8_enable_pointer_compression=false` | Isolates pointer-compression cage; retains **V8 sandbox-disabled risk** |
| D | Reduces two 64-bit `PartitionAlloc` core-pool sizes from 8/16 GiB to 1 GiB | Tests a 2 GiB glued-pool reservation **without disabling the V8 heap sandbox**, but modified allocator requires full security validation and V8 can still need huge address space |

Independent V8-only (not Chromium browser) build/run results on the pinned
`d8` revision:
- With V8 sandbox disabled and pointer compression disabled but CppGC cage
  enabled, actual JavaScript startup succeeded first at **64 GiB** in the
  fixed matrix.
- Also disabling CppGC caged heap and its pointer compression made isolated
  `d8` start at **2 GiB**. This is not a safe-production configuration or
  evidence that Chromium itself can render Divi at 2 GiB.
- With its heap sandbox on, standalone V8 `d8` previously required
  substantially greater virtual address space. These thresholds cannot
  simply be transferred to Chromium's multi-component process model.

See [V8 d8 evidence](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/pull/116),
[exact INT3 identification](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/pull/119),
[PartitionAlloc D experiment](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/pull/118),
and [full binary artifact workflow PR](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/pull/120).

## Binary artifact handling

The early diagnostic-only A/B/C/D jobs intentionally uploaded **CSV/status,
not executable artifacts**. An independent, concurrently running
[complete binary and runtime archive workflow](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48672710259)
was started for A/B/C/D without interrupting existing builds.
Its archives are conditional on successful source compilation and packaging.
Expected artifact retention is 14 days.

A successful archive must include the actual `chrome-headless-shell` ELF,
ICU and Chrome data resources, matched Ubuntu loader and library closure,
license notices, source/GN provenance, and SHA-256 manifests. The
`PT_INTERP` slot is a staging placeholder and requires the verified trusted
WordPress installer/binder before normal execution. **Do not unpack and run
the modified research binaries against unknown URLs or substitute them for a
public release.** Binary artifacts from this workflow are not WordPress
installation ZIPs.

## Safe and complete acceptance plan

1. **On CI:** pin and verify source revision, GN flags, binaries and archive
   digests. Record version-only `RLIMIT_AS` matrix. An exit code of zero at
   `--version` is a *diagnostic*, not visual validation.
2. **Before Hostinger:** review allocator invariants, effective sandbox
   configuration, native-library licensing and supply-chain integrity.
   Reject unsafe versions for untrusted pages; never bypass host quotas
   or directly edit a production plugin binary.
3. **On the authorized test host only:** with explicitly reviewed package
   staging, check private ELF loader, fixed inert `--version`, and an
   inert `data:` HTML PNG test first.
4. **Only after a secure inert test succeeds:** test an authorized same-site
   Divi draft on narrow/mobile and desktop widths and compare computed
   visual layout/typography with actual intended frontend output.
5. Preserve rollback to the known beta.108 plugin and the three non-browser
   preview options. Do not mark `divi-screenshot` supported merely because a
   binary exists on disk.

## Current working fallback modes

On the installed Hostinger beta.109, both independently returned genuine
on-host PNGs for **existing Divi draft #231** at a 390px request:

| Mode | Verified output | Scope |
| --- | --- | --- |
| Go WebEngine | 390 × 1588 PNG | Native Divi **CSS subset**, no site JS, no external browser |
| Dompdf/GD inside PHP | 390 × 800 PNG | Native Divi **CSS 2.1 subset**, no subprocess or external browser |
| PHP/zlib wireframe and layout | Available separately | Structural diagnostics; **not** faithful pixels |
| Official Chromium `divi-screenshot` | **Unavailable** on this host | Needs a successfully launched, secure real on-host browser |

Do not silently substitute one of these subset/structural PNGs for a
`divi-screenshot` result. Hosting platforms that forbid all native process
creation may still support the PHP-only modes when the necessary extensions
are present. See [three-renderer architecture](three-renderer-architecture.md)
and [screenshot contract](divi-screenshot.md).
