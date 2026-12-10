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
