# Chromium SIGTRAP on Hostinger: isolated build A/B

**Observation at installed beta97:** On-host browser `--version` exits with `local_browser_sigtrap` even when launched via the bundled GNU loader. The bundled loader's own `--version`, ELF verification, dependency listing, and glibc self-test all pass. PHP worker reports `Seccomp: 0` and `NoNewPrivs: 1`; these are PHP worker observations, not proof about Chromium children. Chrome's raster probe is not run because the version probe fails.

## Hypotheses, explicitly unconfirmed

- Chrome binary bug in version 158.0.8127.107 or an incompatible CPU/OS assumption.
- Static initialization failure due to runtime library closure, allocator, loader flags or site host environment.
- Process policy/sandbox limitations, **not demonstrated by the SIGTRAP signal alone**, especially because `--version` fails before a document is loaded.

## Reproducible A/B

An isolated GitHub Actions matrix downloads **two fixed official Chrome for Testing headless-shell builds** (157.0.8103.78 and 159.0.8154.59), on Ubuntu 22.04 and 24.04. It records SHA-256 for the archived download and binary, tests `--version` and optionally a fixed inert `data:` PNG. No browser flags disable the sandbox. No WordPress site or private asset is accessed. Results from CI **do not prove** Hostinger runtime compatibility.

Next stage is to package one vetted alternative *diagnostic-only* into a candidate WordPress beta with a separately verified fixed SHA-256, strict admin-only diagnostics and no user-controlled process arguments. Compare Chromium version startup on Hostinger, keeping Chrome 158 as the production browser; only promote a candidate to production if the on-host raster test succeeds with sandbox intact.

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
