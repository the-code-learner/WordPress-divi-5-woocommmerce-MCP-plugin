# Prebuilt Chromium 159/157 vs Hostinger virtual-address ceiling (12 Dec 2026)

This research is **not** a WordPress release or an on-host test of the third-party candidates. Its purpose is to avoid replacing a working WordPress installation with an unvalidated external executable.

## Exact evidence

Reproducible, sandbox-unchanged CI: [Actions run 48903541359](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48903541359), generated from head `8ea2a918`. Offline smoke and the three research jobs succeeded at producing **diagnostics**; no production browser runtime is implied. Source: `scripts/chromium-prebuilt-hostinger-probe.py`.

| Candidate | 2 GiB | 3 GiB | 4 GiB | 8 GiB | 16 GiB | 32 GiB | 64 GiB |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Official Chrome for Testing headless shell 159.0.8154.59 | SIGTRAP | SIGTRAP | SIGTRAP | SIGTRAP | SIGTRAP | SIGTRAP | `--version` passes; inert PNG fails |
| chromedp/headless-shell 159.0.8154.59 | SIGTRAP | SIGTRAP | SIGTRAP | SIGTRAP | SIGTRAP | SIGTRAP | `--version` passes; inert PNG fails |
| gabion-dev portable chromedp 157.0.8103.27 | SIGTRAP | SIGTRAP | SIGTRAP | SIGTRAP | SIGTRAP | SIGTRAP | `--version` passes; inert PNG fails |

No `--no-sandbox` bypass, live URL, network page rendering, or WordPress site content was used. A fixed inert `data:` document was used for the PNG probe. Executables were downloaded/verified and run **inside throwaway GitHub Actions runners**, not on Hostinger. The results are **not** measurements of physical resident RAM or a claim that the PNG failure at 64 GiB is caused by the address-space limit.

**Pinning/fingerprints**

- Google ZIP `175781202ddace36fc99c5f7ea3d610bb43a6e0bebe318ac61fd4480b0d3f693`; extracted ELF `b133931445d6038cf0a929f82b9b8f10b67904366df54d294c09affcdd0bda61`.
- chromedp Docker image `sha256:073883f3bbc17f6fe79d20f9d123a4e6ad6432416a012596e9c97dc2eab5c00a`; extracted ELF `f55e17097ef529f538163e57f714416400bf59067a864be28dfb95edeb7da417`.
- gabion browser TAR `c41cf7dc1cd63be182f5058baf5abcc72f174c61835d8f96d80bdbc2a38f2597`; libs TAR `3ef71621514c99bcfc4842dae8cf611074c5a5a729138c54feed295f506dc66d`; ELF `56f8b2e78870de484a2ea989332eef4e6e2dd7d1f7ca78b305518b53d3b794e3`. Both release checksums were verified before extraction.

## Real Hostinger baseline

On the connected site, `divi5-woocommerce-mcp/divi-browser-diagnostics` was invoked with installed **1.4.0-beta.109**. The official bundled Chrome for Testing 159 still returns `local_browser_sigtrap` for `--version`, while bundled private loader/ELF/dependencies checks pass. The host reports `RLIMIT_AS` and hard-limit buckets `2g_to_4g`; anonymous 16 GiB and 32 GiB `mmap(PROT_NONE)` reservations both return `ENOMEM`.

Thus Google 159 has been tested **directly** on Hostinger, but chromedp 159 and gabion 157 have **not**: the installed MCP Ability accepts only its bundled, trusted Chromium, and no separate host-side candidate package was installed. Never label the Actions runner measurements as Hostinger results.

## Engineering decision and follow-up

Three independent prebuilt binaries exhibit a version-startup threshold between 32 and 64 GiB of **virtual address space** on a runner when `RLIMIT_AS` is enforced. Hostinger has 2–4 GiB. Merely switching prebuilt brands is therefore not a plausible fix for this hosting limit. Do not spend site storage or distribute a diagnostic beta containing these known incompatible executables merely to reproduce the same crash, unless additional host-specific evidence suggests a meaningful difference.

Prioritize **custom, low-VA builds (E and a safe V8 Lite+low-VA combination)** and require (a) genuine complete executable, (b) `--version` success at **<=4 GiB RLIMIT_AS** on CI, (c) validated inert PNG under the same resource ceiling, and finally (d) isolated on-host version/raster tests. Keep production sandbox protections enabled before any user-page rendering. A passing V8 `mksnapshot` alone does not satisfy these requirements.
