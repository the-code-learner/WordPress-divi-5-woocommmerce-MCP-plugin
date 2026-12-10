# Divi 5 dual-renderer evaluation — 10 December 2026

> **Historical assessment.** The candidate comparison below predates the
> release of the three on-host renderer modes in **1.4.0-beta.96**. The
> statement that no candidate had passed a live Hostinger draft applied
> **at the time of this evaluation**. On installed beta.108, verified Go
> WebEngine (390×1588) and Dompdf/GD (390×800) CSS-subset PNGs were returned
> for Divi 5 draft #231. Neither is browser-faithful, and Chromium still
> fails to start on that host. For current information use
> [host compatibility](chromium-compatibility-status.md) and
> [three renderer modes](three-renderer-architecture.md).

This document records **executed** tests, not the upstream projects' claimed compatibility. See GitHub Actions **Experimental renderer compatibility (offline fixture)** and `tests/RendererBench`. Experimental runners use only synthetic, offline HTML and no WordPress credentials or private drafts.

## The requirement is three technical categories, not just two product labels

1. **Real browser:** accurate rendering of Divi frontend CSS/JavaScript with Chromium, if an on-host sandboxed browser is permitted. The plugin already provides this interface; Hostinger currently returns `local_browser_sigtrap` before Chromium `--version` can complete.
2. **Browserless raster renderer:** an independently implemented HTML/CSS painter, e.g. Go or WebCore-based ShotKit. It is not necessarily a browser. **It can still require a native executable, native library, or PHP process-launch permission.**
3. **No-native-process PHP:** usable even if PHP cannot spawn an executable. **Dompdf's optional GD Canvas outputs PNG directly**, without child processes, when the PHP GD extension is available. It supports a CSS 2.1 subset but not modern flex/grid faithfully. The existing PHP/zlib diagrams remain available without GD, and are explicitly *not* visually faithful Divi screenshots.

This last limitation must never be disguised as an accurate screenshot. Two product-level options (real visual preview and structural diagnostics) may map to more than two internal engines.

## Actual CI probe observations

GitHub Actions test runner: Ubuntu 24.04. Source repos pinned to reviewed commits and packages pinned to exact tested versions. Test HTML uses generic red/black editorial sections, serif display typography, CSS grid/flex, media breakpoints and no remote resources. **It is not the actual Divi frontend**, so these passes do not certify Divi compatibility.

| Candidate | Observed result | Native-process independence | Assessment |
| --- | --- | --- | --- |
| Existing bundled Chromium | Hostinger beta95: `local_browser_sigtrap` on version and capture probes; sandboxed raster pixels unavailable. | No | Retain for complete browser fidelity when supported; diagnose startup safely, never relax sandbox on shared hosts. |
| Portable Chromium (gabion-dev) | CI SHA-256 verified bundles; `--version` succeeds (Chromium 157.0.8103.27); screenshot crashes SIGTRAP with *explicit* `No usable sandbox` on this CI runner. | No | Different CI failure stage from Hostinger, cannot claim common root cause. Not a proven fix. |
| go-webengine (commit `f889cf71069e2a572ba690001effe63310be3a7e`) | CI **pass**: PNG 390×1936 (67,470 bytes), 768×1982 (86,358 bytes), 1440×2224 (143,928 bytes). Cold test including Go build/dependencies: 35 sec. Render passes: 145–665ms. | No: uses native standalone Go executable, although `CGO_ENABLED=0`. | Preferred **experimental browserless engine** for next isolated security and Divi-on-host benchmark. Not yet integrated/deployed. |
| PageCore (commit `8de9c42e09b282c4069867e8cf41bdf179da0ea6`) | CI **pass**: PNG 390×800 (1,248,963 bytes), 768×800 (2,458,653 bytes), 1440×800 (4,609,218 bytes). Compile+test approx. 92 sec, requires multiple C++ dependencies. Visual inspection found much smaller display headline at desktop than the CSS formula intends. | No | Keep as investigated alternative, not preferred for shared hosting portability. |
| ShotKit `@pixel.js/shotkit@0.4.1` | Installs on CI, but native binding cannot load because first `libGLESv2.so.2`, then after supplying EGL/GLES `libwoff2dec.so.1.0.2` is missing. **No PNG generated.** | No: native WebCore binding plus host libraries. | Not a suitable release candidate: npm package currently says `UNLICENSED` and upstream repository states complete licensing/NOTICE inventory is unfinished. |
| Dompdf `>=3.1.6` with GD backend | CI **pass**: direct PHP GD PNG at 390×800 (22,394 bytes), 768×800 (21,479 bytes), 1440×800 (24,075 bytes) **with all process launch functions disabled**. The first experiment also produced PDF using CPDF. | **Yes** for PNG when PHP has GD/DOM and memory; no child process. | **Preferred browserless/no-executable PNG fallback candidate.** Font and CSS layout differences versus browsers remain substantial; test actual Divi and hosting requirements. |
| Fagus `^1.3` | CI **pass**: outputs PDF, but PHP package starts a native Rust worker via `proc_open`. | No | Not a no-executable fallback; PDF-oriented, so no Divi screenshot selection. |

**Tests are not yet a production acceptance:** No contender has passed a live Hostinger Divi draft screenshot on actual page 231. The existing PHP PNG remains diagnostic only.

## Selection and implementation gates

- **Production real screenshot:** retain existing `divi-screenshot` with sandboxed on-host Chromium. Keep precise error reporting. Never substitute a non-browser PNG for this contract.
- **Browserless no-process PNG fallback:** evaluate **Dompdf 3.1.6+ with GD Canvas** as a separate user-selected `php_css_subset` renderer on hosting that provides GD, DOM and mbstring. It produces PNG inside the WordPress PHP process, without launching native executables. Limit pixels, memory and operations; turn off PHP code, JavaScript and all remote resource loading; restrict file chroot to controlled assets; do not claim CSS flex/grid fidelity.
- **Optional no-Chromium native renderer:** evaluate **go-webengine** as an explicitly named `css_subset_renderer` backend on hosts where a native binary is allowed but Chromium is blocked. Go is *not* the mandatory zero-exec fallback. Never silently downgrade real screenshot requests to Go or PHP.
- **Absolute no-process/no-GD fallback:** retain the existing PHP/zlib previews with `approximate_only`/`schematic_only`, independently of any Go or Chrome executable. They work with PHP 7.4 and 8.4 when exec/proc_open are disabled, as proven by a dedicated CI job at 390/768/1440. Never certify them as screenshots.
- **Security before shipping Dompdf:** use >=3.1.6 due to known 2026 image resource-exhaustion advisories (https://github.com/advisories/GHSA-8hg6-c449-896m); enforce input size/pixel/memory/time bounds, disable remote requests/embedded PHP/JS, no arbitrary file paths, and audit GD/DOM extension availability on Hostinger.
- **Security before shipping Go:** review dependencies/redistribution licenses and binary reproducibility; restrict the native executable path to a package-controlled verified binary; cap CPU, memory, pixel count and output size; prohibit arbitrary MCP URLs, local files, redirects and SSRF; restrict untrusted page scripts and resource fetching; preserve edit-post permission and same-site draft signing; build/test on supported architectures, and keep it opt-in until Hostinger proves safety.
- **Deployment:** any beta must pass main CI, ephemeral WordPress/Divi/WooCommerce, package integrity and on-host probing, then be published as an official prerelease. Upgrade Hostinger only using the plugin's built-in `update-self`, never manual ZIP, SSH deployment or external browser service.
- **No false universality:** if a host lacks GD, Dompdf's PNG backend is unavailable, though PHP/zlib diagnostics still function. Even with GD, modern Divi CSS and JavaScript are not reproduced exactly. Fully faithful Divi PNG rendering under strict server-only/no-executable constraints is **not currently available**.

The source user's real-page screenshot remains private; only the synthesized test fixture and generic comparison metrics are committed.
