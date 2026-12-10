# Virtual address-space investigation: Hostinger versus V8 d8

Status: 2026-12-10, diagnostic research only. No insecure build is installed.

## Ground truth from the installed WordPress site

The authorized `divi5-woocommerce-mcp/get-status` Ability reports
**1.4.0-beta.108** on Hostinger. An admin-only
`divi5-woocommerce-mcp/divi-browser-diagnostics` probe from that exact
installation reports:

- `RLIMIT_AS` soft and hard limits: **2 GiB to 4 GiB** (finite range, not exact bytes).
- A PROT_NONE 256 MiB reservation succeeds; 16 GiB/32 GiB fail ENOMEM.
- Official Chrome for Testing 159 `--version` fails SIGTRAP with both normal
  exec and the verified private GNU loader.
- In the instrumented run, two exact 32 GiB `mmap64` attempts and one
  256 MiB–16 GiB request return ENOMEM before the constructor marker.
- All independent bundled startup libraries tested via `dlopen` pass.

This implicates a virtual-address reservation failure, **not RAM exhaustion**.
The specific SIGTRAP C++ branch is not proven. Signals under an instrumented
interposer may differ from an unmodified process.

## Independent V8-only results (no browser; free GitHub-hosted CI)

Exact V8 revision `f2f87d7723b08e31fde6cca9148937ce907309cf`
from the Chromium 159 pin, `d8 -e 'print(2+2)'`, real isolated processes,
unconstrained baseline first:

| RLIMIT_AS ceiling | v8_enable_sandbox=true | v8_enable_sandbox=false |
|---|---|---|
| 4 GiB | SIGTRAP | SIGTRAP |
| 32 GiB | SIGTRAP | SIGTRAP |
| 64 GiB | SIGTRAP | SIGTRAP |
| 128 GiB | SIGTRAP | passed |
| 1 TiB | SIGTRAP | passed |
| 2 TiB | passed | passed |
| Unrestricted | passed | passed |

Run: https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48639040669
Artifact names: `v8-d8-sandbox-on`, `v8-d8-sandbox-off`.

These are V8 `d8` tests, not complete Chromium startup or PNG tests.
The V8 heap sandbox protects against V8 memory-corruption attacks. Its 1 TiB
virtual reservation is upstream documented; disabling it in production solely
for memory savings would be a security regression. Since official Chromium
159 `--version` previously passed with 64 GiB on a standard CI runner while
the V8 `d8` sandbox-disabled binary required 128 GiB, **do not equate V8
standalone thresholds with Chromium process thresholds**.

## Controlled follow-up

Two exact, isolated GN comparisons on standard free public-repo Ubuntu runners:

- `ptr-off`: V8 sandbox disabled and V8 pointer compression disabled.
- `ptr-cppgc-off`: same, plus CppGC caged heap and its pointer compression disabled.

Both compile only `d8`, validate GN flags with `--fail-on-unused-args`,
run a fixed one-line JavaScript expression under bounded RLIMIT_AS, and upload
only a finite CSV of status classifications. No production binary, host
installation, real URL, screenshot or page content is touched.

### Completed comparison (2026-12-10 to 2026-12-11 UTC)

The pinned V8 `d8` workflow **completed successfully**, run
[48654195117](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48654195117),
including both GN builds and real `d8 -e 'print(2+2)'` processes.

The exact 7-day-retention workflow artifacts are
`v8-cage-ptr-off` (ID 16466546833) and
`v8-cage-ptr-cppgc-off` (ID 16465242971). Persisting the observed CSV
rows here prevents expiration from erasing the result:

| RLIMIT_AS (MiB) | ptr-off | ptr-cppgc-off |
| ---: | :---: | :---: |
| unlimited | passed | passed |
| 512 | SIGTRAP | SIGTRAP |
| 1024 | SIGTRAP | SIGTRAP |
| **2048** | SIGTRAP | **passed** |
| 4096 | SIGTRAP | passed |
| 8192 | SIGTRAP | passed |
| 16384 | SIGTRAP | passed |
| 32768 | SIGTRAP | passed |
| **65536** | **passed** | passed |
| 131072 | passed | passed |
| 262144 | passed | passed |
| 524288 | passed | passed |
| 1048576 | passed | passed |
| 2097152 | passed | passed |

**Result:** disabling pointer compression **without** disabling CppGC
cage did not meet the Hostinger 2–4 GiB limit in `d8`. Disabling both
made this *standalone* V8 configuration start at 2 GiB. This does
**not** mean Chromium is usable at 2 GiB: PartitionAlloc reserves its own
large pools, full Chrome has more memory mappings and page renderers,
and the two V8 builds run **without V8's heap sandbox**. They are
diagnostic only and must not be used to serve untrusted WordPress content.

On the authorized Hostinger install, both bundled fallback engines
also generated PNG images for existing Divi 5 test draft #231:
`dompdf-gd-php` yielded 390x800 and `bundled-go-webengine`
yielded 390x1588 at a nominal 390px viewport. Both reported
`network_requests=0`; both are CSS subset approximations, not
browser-faithful screenshots. Chromium beta.108 still reports SIGTRAP.

Neither branch modifies the WordPress plugin or its Go/PHP fallback.

Upstream context:
- https://v8.dev/blog/sandbox
- https://chromium.googlesource.com/v8/v8/+/main/docs/heap/pointer-compression.md
- https://chromium.googlesource.com/chromium/src/+/main/base/allocator/partition_allocator/build_config.md
