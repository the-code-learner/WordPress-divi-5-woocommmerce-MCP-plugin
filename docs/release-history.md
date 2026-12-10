# Published plugin releases — chronological history

This is the **complete GitHub Releases inventory** for MCP Bridge for Divi 5 and WooCommerce as checked on **10 December 2026**. It is sorted by the actual GitHub `published_at` timestamp, **newest first**, not by GitHub's list position or alphabetical tag order.

A `beta` is a prerelease, not a stable build. The separate `ci-divi-5.20.1` asset is a **Divi test fixture**, not a release of MCP Bridge, and is intentionally excluded from the plugin count.

| Published (UTC) | Plugin release | Type | Main change |
| --- | --- | --- | --- |
| 2026-12-10 12:32:37 | [`v1.4.0-beta.99`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.99) | Beta | Admin-only Chromium startup diagnostics identify verified bundled `libgpg-error.so.0` as the last initialized library before SIGTRAP on Hostinger; not yet confirmed as root cause. Go and Dompdf/GD previews remain functional. |
| 2026-12-10 11:37:52 | [`v1.4.0-beta.98`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.98) | Beta | Verified official Chromium 159 headless shell and safer redacted ELF loader diagnostics. Installed on Hostinger via plugin updater; SIGTRAP still occurs during shared-library initialization, while Go and Dompdf/GD PNG previews remain functional. |
| 2026-12-10 02:43:24 | [`v1.4.0-beta.97`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.97) | Beta | Fix Georgia serif in the Go CSS subset and first-fold headline pagination in PHP Dompdf/GD. Released by verified CI and installed on Hostinger via the plugin updater; on-host native Divi PNG comparisons passed, Chromium remains SIGTRAP. |
| 2026-12-10 02:28:00 | [`v1.4.0-beta.96`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.96) | Beta | Three explicit on-host engines: Chromium real screenshots, pinned Go CSS subset and Dompdf/GD pure-PHP subset. Hostinger updated via built-in updater and Go/PHP native Divi PNG tests passed; Chromium SIGTRAP remains. |
| 2026-12-09 23:34:17 | [`v1.4.0-beta.95`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.95) | Beta | Bound and wrap native Divi PHP approximation headlines to responsive column widths; Hostinger PHP PNG QA at 390/768/1440 passed, Chromium remains SIGTRAP. |
| 2026-12-09 23:20:18 | [`v1.4.0-beta.94`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.94) | Beta | Fix native top-level Divi content/button attr paths; verified real copy in on-host PHP visual approximation. |
| 2026-12-09 23:08:04 | [`v1.4.0-beta.93`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.93) | Beta | Native Divi PHP visual approximation and on-host PHP worker security hints; real-host visual QA found text attribute path regression. |
| 2026-12-09 22:20:25 | [`v1.4.0-beta.92`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.92) | Beta | Base64/JSON-safe PHP structural PNG transport for MCP; verified mobile and desktop on Hostinger; Chromium still SIGTRAP. |
| 2026-12-09 22:03:14 | [`v1.4.0-beta.91`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.91) | Beta | On-host Chromium ELF/libc diagnostics plus a separately labelled pure-PHP structural preview (initial MCP image transport required follow-up). |
| 2026-12-09 21:08:55 | [`v1.4.0-beta.90`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.90) | Beta | Semantic GitHub release selection; legacy self-update bridge for two-digit beta versions. |
| 2026-12-09 20:55:04 | [`v1.4.0-beta.10`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.10) | Beta | Private GNU loader, ELF verification and direct-loader startup diagnostics. |
| 2026-12-09 20:41:47 | [`v1.4.0-beta.9`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.9) | Beta | Administrator-only on-host Chromium version and inert PNG preflight. |
| 2026-12-09 18:44:58 | [`v1.4.0-beta.8`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.8) | Beta | Sanitized Chromium exit signal and crash classification. |
| 2026-12-09 18:26:06 | [`v1.4.0-beta.7`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.7) | Beta | Bundled private GNU ELF loader and GLIBC for on-host Chromium. |
| 2026-12-09 16:35:35 | [`v1.4.0-beta.6`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.6) | Beta | Portable Chromium runtime libraries bundled inside plugin ZIP. |
| 2026-12-09 16:18:30 | [`v1.4.0-beta.5`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.5) | Beta | Safe error classification for Chromium startup and hosting restrictions. |
| 2026-12-09 14:37:21 | [`v1.4.0-beta.4`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.4) | Beta | Repair executable permissions after WordPress updates and report browser readiness. |
| 2026-12-09 14:22:58 | [`v1.4.0-beta.3`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.3) | Beta | Bundle on-host Chromium and WordPress Preview Studio; native Divi visual QA. |
| 2026-12-09 13:06:25 | [`v1.4.0-beta.2`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.2) | Beta | Acknowledged weekly heartbeat and privacy-bounded event telemetry. |
| 2026-12-09 11:16:34 | [`v1.4.0-beta.1`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.1) | Beta | Installed beta display and per-WordPress-user MCP permission restrictions. |
| 2026-12-08 20:40:01 | [`v1.3.0`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.3.0) | Stable | Stable/beta update channels, connected site identity and read-only WooCommerce products. |
| 2026-08-31 23:07:56 | [`v1.2.0`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.2.0) | Stable | Real-pixel screenshot contract, signed preview targeting and locked Composer dependencies. |
| 2026-08-31 18:24:44 | [`v1.1.1`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.1.1) | Stable | Correct native Divi Custom Attribute persistence. |
| 2026-08-31 02:16:50 | [`v1.1.0`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.1.0) | Stable | Runtime registries, native mutation and server-side Divi render inspection. |
| 2026-08-30 23:52:42 | [`v1.0.0`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.0.0) | Stable | Clean-break runtime/document API and optimistic document tokens. |
| 2026-08-30 21:33:57 | [`v0.4.0`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.4.0) | Stable | Recursive native Divi module insertion and validated block relationships. |
| 2026-08-30 21:00:30 | [`v0.3.2`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.3.2) | Stable | Fix parameterless Divi module catalog Ability registration. |
| 2026-08-30 20:48:47 | [`v0.3.1`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.3.1) | Stable | Accept null input for parameterless Divi catalog callbacks. |
| 2026-08-30 20:38:04 | [`v0.3.0`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.3.0) | Stable | Native Divi module discovery and structural authoring operations. |
| 2026-08-30 15:39:31 | [`v0.2.2`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.2.2) | Stable | Preserve plugin activation state during MCP self-updates. |
| 2026-08-30 15:02:11 | [`v0.2.1`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.2.1) | Stable | Reject unsupported shortcode conversion fallback in Divi authoring. |
| 2026-08-30 13:57:50 | [`v0.2.0`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.2.0) | Stable | Introduce native Divi 5 authoring over MCP. |
| 2026-08-30 12:25:17 | [`v0.1.9`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.1.9) | Stable | Fix RFC 9728 live status and OAuth metadata caching. |
| 2026-08-30 11:00:27 | [`v0.1.8`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.1.8) | Stable | Fix ChatGPT OAuth token exchange and protected resource validation. |
| 2026-08-30 10:41:33 | [`v0.1.7`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.1.7) | Stable | Fix WordPress MCP tools/list discovery registration timing. |
| 2026-08-30 10:12:53 | [`v0.1.6`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.1.6) | Stable | Add guarded private_key_jwt support and OAuth discovery metadata. |
| 2026-08-30 02:20:14 | [`v0.1.5`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.1.5) | Stable | Fix ChatGPT Client ID Metadata Document authentication compatibility. |
| 2026-08-30 01:40:27 | [`v0.1.4`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.1.4) | Stable | Add OAuth MCP endpoint with PKCE S256 and token rotation. |
| 2026-08-29 23:40:46 | [`v0.1.3`](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.1.3) | Stable | Initial published plugin release; MCP-scoped updater and early platform bootstrap. |

**Total: 39 published plugin releases.** The first separately published GitHub plugin release is `v0.1.3`. Versions `0.1.0`, `0.1.1` and `0.1.2` are earlier *development milestones documented in the changelog*, not separately published GitHub Releases.

## Chronology versus version numbers

In the December 2026 development cycle, `v1.4.0-beta.10` was published after `v1.4.0-beta.9`, and `v1.4.0-beta.90` after both. Some GitHub list/API views place `beta.10` beneath `beta.2` because of non-semantic tag ordering. **Use `published_at` for historical chronology, and semantic `version_compare()` for updates.** They answer different questions.

## Current acceptance caveat

The plugin bundles Chromium in its official beta ZIP and does not use external screenshot services. On the Hostinger test installation, `1.4.0-beta.90` still reports `local_browser_sigtrap` before Chromium can render actual page pixels. Server-side native Divi rendering is operational; full browser screenshot QA and stable promotion remain blocked. See [browser compatibility issue #78](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/issues/78) and [full change descriptions](../CHANGELOG.md).

To keep this historical ledger accurate, add new published plugin releases at the top after publication. Do not copy the alphabetical ordering of the GitHub Releases listing.
