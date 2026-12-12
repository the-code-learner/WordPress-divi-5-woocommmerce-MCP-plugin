# Firefox ESR headless under Hostinger-like RLIMIT_AS — 12 December 2026

**Verified GitHub Actions run:** [48908568211](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48908568211). Both research jobs passed after Mozilla archive checksums were verified. Source: `scripts/firefox-esr-lowva-probe.py`. These are **GitHub CI measurements**, NOT tests run on Hostinger.

| RLIMIT_AS | Firefox 128.14.0esr `--version` | Firefox 128 screenshot | Firefox 140.17.0esr `--version` | Firefox 140 screenshot |
| --- | --- | --- | --- | --- |
| 1 GiB | Pass | SIGSEGV | Pass | SIGSEGV |
| 2 GiB | Pass | SIGSEGV | Pass | SIGSEGV |
| 3 GiB | Pass | Timeout | Pass | Timeout |
| 4 GiB | Pass | Timeout | Pass | Timeout |
| 8 GiB | Pass | Timeout | Pass | Timeout |
| 16 GiB | Pass | PNG 390×360 | Pass | Timeout |
| 32 GiB | Pass | PNG 390×360 | Pass | PNG 390×360 |
| 64 GiB | Pass | PNG 390×360 | Pass | PNG 390×360 |

An inert **local** HTML file (CSS responsive and basic JavaScript), default browser sandbox, fixed profile, no website access, and image-signature/dimension validation were used. A headless Firefox `--version` requires much less virtual address space than Chromium 159, but **neither standard Firefox ESR tested could produce a PNG under Hostinger's 2–4 GiB limit in this CI setup**. A successful screenshot at 16/32 GiB does **not** show why a lower-memory run failed or that native Firefox cannot be further optimized.

Artifact identities:
- ESR 128 Mozilla tar archive SHA256 `f497aa512bebd0b1e4fc64f9bc4f487219bcb597d1ad37aaa7ca92112792aeab`, launcher SHA256 `9a6b3219049f91c6551f75f10951110383fe9855ba8f2ba59d4394130903a701`.
- ESR 140 Mozilla tar archive SHA256 and launcher fingerprint are included in GitHub Actions artifacts.

**Next:** WPE WebKit 2.54 native headless trial (PR #140), continuing custom Chromium low-VA and V8 Lite research. Do not deploy Firefox to WordPress based on a successful `--version` alone. Real Hostinger testing requires a vetted, installed on-host package and success under 4 GiB on a CI preflight.
