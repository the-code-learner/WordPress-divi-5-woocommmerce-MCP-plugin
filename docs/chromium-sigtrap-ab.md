# Chromium SIGTRAP on Hostinger: isolated build A/B

**Historical observation at installed beta97 (superseded by beta100 diagnostics below):** On-host browser `--version` exits with `local_browser_sigtrap` even when launched via the bundled GNU loader. The bundled loader's own `--version`, ELF verification, dependency listing, and glibc self-test all pass. PHP worker reports `Seccomp: 0` and `NoNewPrivs: 1`; these are PHP worker observations, not proof about Chromium children. Chrome's raster probe is not run because the version probe fails.

## Hypotheses, explicitly unconfirmed

- Chrome binary bug in version 158.0.8127.107 or an incompatible CPU/OS assumption.
- Static initialization failure due to runtime library closure, allocator, loader flags or site host environment.
- Process policy/sandbox limitations, **not demonstrated by the SIGTRAP signal alone**, especially because `--version` fails before a document is loaded.

## Reproducible A/B

An isolated GitHub Actions matrix downloads **two fixed official Chrome for Testing headless-shell builds** (157.0.8103.78 and 159.0.8154.59), on Ubuntu 22.04 and 24.04. It records SHA-256 for the archived download and binary, tests `--version` and optionally a fixed inert `data:` PNG. No browser flags disable the sandbox. No WordPress site or private asset is accessed. Results from CI **do not prove** Hostinger runtime compatibility.

That early proposal has since been superseded: official beta98 adopted Chrome for Testing 159, and beta100 now tests isolated shared-library constructors while retaining normal sandbox restrictions. The alternative Chrome build experiment is not a proven Hostinger fix.

Never patch the production executable in place for experiments. Never use `--no-sandbox`, `--disable-setuid-sandbox`, arbitrary binary paths, user supplied flags or unsanitized stderr. Do not retain native crash dumps or disclose raw logs, signed post-preview URLs, filesystem paths, or credentials.

Even if both versions fail, the independent Go and in-process Dompdf/GD CSS-subset renderers are unaffected.

## Isolated library constructor experiment (diagnostic-only branch)

The on-host beta99 trace reports `libgpg-error.so.0` as the **last GNU
`calling init:` marker**, from a hashed library in the official bundle. It
does **not** locate the faulting instruction, prove that the constructor
returned, or establish that the named library itself caused SIGTRAP.

The proposed isolated constructor probe is a tiny, compile-time fixed C
program shipped with the official Chromium bundle. It is built on the same
Ubuntu 22.04 runner as the browser's private GNU loader/glibc and SHA-256
fingerprinted in `runtime-libs/manifest.json`. WordPress checks the complete
helper fingerprint and the individual library fingerprints before launching
any diagnostic. It tries three fixed `dlopen(RTLD_NOW | RTLD_LOCAL)` cases,
each in its **own** short-lived process:

- `libgpg-error.so.0` by itself.
- `libgcrypt.so.20` with its dependencies, only if bundled.
- `libglib-2.0.so.0` with its dependencies, only if bundled.

Results are only `passed`/`failed`/`not_run`, a small error-code enum,
and helper verification status. All output and errors remain inside the
existing short-lived private WordPress scratch directory. The helper has no
network code, does not render a page, has no path or URL options, and is
never compiled or fetched on the hosting server. The real browser executable,
its sandbox, screenshot contract, and Go/PHP fallbacks are unchanged.

**Interpretation:** If a dependency fails alone under the private loader,
the problem is already reproducible without Chromium's entry point. If all
three pass, the dependency itself has not been exonerated in combination;
continue analyzing initialization order, ABI closure, and the Chromium
startup code. Even an isolated failure still requires confirming the fault,
not blindly removing a library required by the runtime. CI passing on Ubuntu
does not establish Hostinger compatibility. This branch is not a new
published beta and is not installed on Hostinger until CI and the normal
release/updater gates pass.

## Is it an error handler, or normal startup? (beta.100 diagnostic)

The GNU `LD_DEBUG=libs` marker `calling init: .../libgpg-error.so.0`
is emitted during **ordinary library constructor initialization**; the
word "error" in the SONAME does not say that the application encountered
an error. Libgcrypt uses libgpg-error for reusable cryptographic error
codes, and may depend on it even for a normal launch. An initializer is
not the same as a `gpg_err_*` function invocation.

The official beta.100 build records a small static dependency graph by
parsing `DT_NEEDED` with `readelf -d` on the **packaged** Chromium
executable and each trusted bundled SONAME (the WordPress server never
runs `readelf`). Administrator-only diagnostics surface:

- `isolated_library_probes.static_linkage.direct_requesters`: names of
  packaged ELF objects that explicitly declare they need
  `libgpg-error.so.0`.
- `isolated_library_probes.static_linkage.chromium_static_chain`: one
  bounded shortest normal-linkage path from headless-shell to the library,
  if one exists.
- `isolated_library_probes.gpg_error` and sibling isolated constructor
  results, which run via the exact bundled private loader/glibc without
  invoking Chromium and without opening the website.

If `direct_requesters` includes `libgcrypt.so.20`, that is a
**startup dependency**, not proof of error handling. An empty static
chain may mean dynamic `dlopen` or incomplete static capture; it is
NOT proof that libgpg-error was called as a response to an error.

If the isolated libgpg-error test fails: reproduce at constructor
level and inspect ABI/ELF/glibc before touching Chromium. If it passes
while Chromium fails before `transferring control`: investigate library
combination, initialization order, relocations and other constructors.
If all isolated tests pass, **do not remove libgpg-error**; it remains
required by the packaged dependency graph whenever `DT_NEEDED` proves
the edge. This diagnostic is not a debugger backtrace and cannot
identify the faulting instruction or prove a runtime error callback.

## Confirmed on Hostinger, beta.100 (10 December 2026)

Release `v1.4.0-beta.100` published at **13:31:40 UTC** from verified
commit `606bbd8e28a03e7735566a111103b554ab462433`. Installed on the
existing Hostinger WordPress site via the plugin's own `update-self`
Ability and checked using the administrator-only diagnostic endpoint.

| Local test | Actual result |
| --- | --- |
| Bundled private GNU loader, ELF verification, dependency listing, libc self-test | passed |
| Chromium 159 `--version` and direct-loader `--version` | `local_browser_sigtrap` |
| GNU loader trace last event | `calling init: libgpg-error.so.0`, bundled SHA verified, not truncated; no `transferring control` milestone |
| Isolated `dlopen(libgpg-error.so.0)` via private loader | passed |
| Isolated `dlopen(libgcrypt.so.20)` via private loader | passed |
| Isolated `dlopen(libglib-2.0.so.0)` via private loader | passed |
| Actual browser raster | not run (version probe failed) |
| Go CSS subset PNG, real editable Divi post 231 | passed, 390×1588, 63,162 bytes |
| Dompdf/GD PHP CSS subset PNG, same post | passed, 390×800, 20,869 bytes; no native child process |

The build-time verified normal linkage chain is:

```text
chrome-headless-shell
  -> libdbus-1.so.3
  -> libsystemd.so.0
  -> libgcrypt.so.20
  -> libgpg-error.so.0
```

**Conclusion:** `libgpg-error` is required as a normal startup ELF
dependency (declared by `libgcrypt`), not loaded *because* an error
occurred. Its successful isolated initialization makes a stand-alone
fault less likely, but does not exonerate it under full Chromium's symbol
namespace, relocation, ABI or constructor ordering. The last GNU
`calling init` marker does not identify a faulting instruction.

**Next focused experiment:** test isolated `dlopen` of the upstream
`libsystemd.so.0` and `libdbus-1.so.3` chain under the same bundled
loader, then if all pass compare fixed-argument Chromium startup with
bounded `LD_DEBUG=libs,files` stage classification and build-time
relocations. Do not remove `libgpg-error` or change the browser sandbox.
No actual browser pixel acceptance on Hostinger has passed.


## Hostinger beta106 address-space result and beta107 exported-mmap experiment

The beta106 test was executed on the installed Hostinger WordPress site: bundled
helper integrity verified, RLIMIT_AS soft limit in the 256 MiB–8 GiB bucket,
RLIMIT_DATA unlimited; independent anonymous PROT_NONE 32 GiB and 16 GiB
requests both returned ENOMEM, while 256 MiB succeeded. Mappings were
immediately unmapped; no physical pages were touched.

That confirms a reproducible **address-space limit in the test process**, not
which exact Chromium call failed. Beta107 separately instruments exported
mmap and mmap64 calls under the bundled loader --preload, fixed
chrome-headless-shell --version only. Event output is an allowlisted
request-size category plus outcome, with no addresses/raw stderr. The module
is verified against a release manifest before launching. GNU loader
--preload does not propagate to newly exec'd children. Normal raster,
WordPress and both fallback renderers are untouched.

**Interpretation caution:** An intercepted ENOMEM immediately preceding
SIGTRAP strengthens the allocation-path hypothesis but cannot independently
establish a C++ call stack or causal branch. The preloaded run is instrumented,
so compare its browser exit classification with the unmodified run. Hidden
glibc allocation calls and direct syscalls are not intercepted,
and no_calls_observed is therefore inconclusive. Do not remove required
shared libraries, disable sandboxing or patch the production executable.
