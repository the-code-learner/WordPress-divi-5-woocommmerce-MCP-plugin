# Changelog

All notable changes to this project will be documented in this file.

The format follows Keep a Changelog principles and the project uses Semantic Versioning.

**Published-release sections below are ordered newest first by GitHub publication timestamp (UTC), not alphabetically by tag.** Current release candidates appear first before publication and are recorded in the historical ledger only after official publication. The [complete 103-release timestamped inventory](docs/release-history.md) includes only official plugin releases. The `ci-divi-5.20.1` GitHub asset is a Divi CI fixture and is not a plugin release. Versions 0.1.0 through 0.1.2 were development milestones included in the first separately published `v0.1.3`.

## [Unreleased]

### Planned

- WordPress CRUD Abilities.
- Optional WooCommerce capabilities.
- Browser-based preview and DOM/CSS inspection.
- Runtime-proven state/preset write mappings.
- Revision-aware publish gate and persistent audit logging.

## [1.4.0-beta.164] - 2026-12-16

### Changed (candidate; mandatory Hostinger QA pending)

- Allow public cross-origin CDN styles, scripts and dynamic GET resources for external screenshots through guest-only CDP interception and the DNS-pinned HTTPS relay. Remove external resource extension, query and MIME allowlists while retaining internal WordPress restrictions.
- Preserve isolated guest networking, public IP/TLS verification, bounded transfers, no cookies or forwarded authentication, and actual document readiness/PNG acceptance. Exercise CDN stylesheet, extensionless script and dynamic JSON GET in the real Chromium pixel fixture.
- Recover missing telemetry delivery schedules from persisted queues without bypassing retry deadlines and preserve successful heartbeat acknowledgements until usage telemetry is disabled. Mandatory live Hostinger CDN screenshot QA pending.

## [1.4.0-beta.163] - 2026-12-16

### Changed (Published 2026-12-16 12:33:57 UTC; installed and tested on Hostinger; real internal PNG and failed external Monument diagnostic both acknowledged and observed in Cloudflare D1. A missing telemetry schedule was observed; Monument rendering remains unresolved.)

- Observe external CDP network events using bounded counters for cross-origin requests, HTTP failures and failed resource categories; keep the existing isolated network and screenshot readiness policy.
- Queue privacy-filtered terminal capture diagnostics and runtime installation phase/error transitions using acknowledged telemetry delivery, including abandoned screenshot workers at cleanup or replacement.
- Extend the Cloudflare event collector with an additive diagnostic JSON field, strict schema validation and preserved legacy event compatibility; verify consent, queue delivery and redaction. Live success and failure diagnostic delivery verified in Cloudflare D1.

## [1.4.0-beta.162] - 2026-12-16

### Changed (Published 2026-12-16 11:29:38 UTC; installed on Hostinger; Example.com screenshot passed readiness and actual PNG, Monument returned explicit document-not-ready instead of a blank PNG. Retained existing browser runtime and screenshot history.)

- Wait up to 48 seconds for external document readiness after the initial navigation drain; require main-document load and contentful paint before accepting external PNGs.
- Expose bounded relay counters while retaining existing host watchdog and DNS/TLS/SSRF isolation.
- Add real Chromium slow-resource pixel and empty-frame rejection fixtures; mandatory live Monument QA pending.

## [1.4.0-beta.161] - 2026-12-16

### Changed (Published 2026-12-16 02:33:31 UTC; installed on Hostinger; workflow guide, simple external viewport and internal mobile full-page PNG verified. Monument viewport yielded premature blank frames and full-page explicitly failed readiness.)

- Keep the latest ten private screenshot results with signed metadata and shared history; failed jobs do not rotate the history.
- Require bounded full-page document readiness before capture.
- Expose five advisory workflow recipes and cross-tool usage hints without expanding permissions.
- Add external public HTTPS homepage capture through a separate administrator-only MCP ability, without a manually configured host allowlist, with public IPv4 DNS pinning, TLS validation and restricted same-origin assets. No redirects, cookies, proxies or direct guest networking. Retain external PNGs alongside local captures. Initial version intentionally excludes arbitrary paths, cross-origin CDNs and custom external geometry.

## [1.4.0-beta.160] - 2026-12-16

### Changed (published 2026-12-16 00:30:14 UTC; installed on Hostinger; both screen presets verified, incomplete mobile full-page not accepted)

- Add four named PNG geometries and retain custom width/height/full-page compatibility in both screenshot abilities.
- Cap named full-page captures at 6000px before rasterization and return an explicit truncation flag; custom retains existing engine safety limits.
- Accept optional local HTML anchor IDs, verify the target in Chromium, position it without injecting page JavaScript, and capture anchored full-page images from the actual scrolled viewport. Missing anchors fail explicitly.
- Require real pixels for all four geometries, deep anchor viewport and full-page captures, missing-ID rejection, signed job preservation and unchanged runtime integrity.

## [1.4.0-beta.159] - 2026-12-15

### Changed (published 2026-12-15 22:50:06 UTC; installed on Hostinger; two genuine PNG captures succeeded)

- Discard bounded HTTP headers before forwarding the request line to the isolated guest relay; prevent reproduced TCP reset and truncated HTTP responses. No headers, cookies or credentials are forwarded.
- Build the corrected static guest proxy into verified v8 initramfs overlay; require installation evidence and retain immutable persistent runtime and capture acceptance gates.
- Test exact response bytes and graceful TCP closure, reject incomplete and oversized headers before forwarding, and verify subsequent valid requests.

## [1.4.0-beta.158] - 2026-12-15

### Changed (published 2026-12-15 22:07:01 UTC; installed on Hostinger; first boot succeeded, PNG absent; compact validation verified live)

- Use fixed QEMU `-icount shift=auto,align=off,sleep=on` to stabilize virtual time under host CPU contention; no runtime archive change or extension to the wall-clock deadline.
- Require real CSS-only, JavaScript and full-page PNGs under competing CPU load; retain natural and forced recovery checks. Virtual-time timing changes need live verification.
- Add optional `include_blocks=false` to native and semantic validation responses only; same planner, permission and token guards, full response remains default.

## [1.4.0-beta.157] - 2026-12-15

### Changed (published 2026-12-15 20:45:19 UTC; installed on Hostinger; all three live captures lacked observed paint and PNG)

- Explicit BeginFrame only: invalidate viewport height by one pixel, restore the requested dimensions before readback, and acknowledge layout. Resize events may occur; no page script is injected.
- Observe fixed document navigation/commit/load and main-frame paint markers without logging event bodies or private identifiers; observations are diagnostic, not proof of correct pixels.
- Retain real PNG validation, warning cap and immutable runtime; full-page and automatic modes unchanged.

## [1.4.0-beta.156] - 2026-12-15

### Changed (published 2026-12-15 20:00:32 UTC; installed on Hostinger; no screenshot data on CSS-only and JS BeginFrame)

- Request actual Chromium PNG on the first BeginFrame and every bounded subsequent attempt rather than consuming initial unsampled frames.
- Retain earlier valid pixels only when the next acknowledged frame explicitly reports no damage; invalidate on new damage and delete temporary output on errors.
- Exercise eight protocol cases, keep existing root-document/PNG gates, runtime and full-page behavior unchanged.

## [1.4.0-beta.155] - 2026-12-15

### Changed (published 2026-12-15 18:00:39 UTC; installed on Hostinger; deferred preview authorization verified, graphic capture still blocked)

- Capture additional fixed kernel checkpoints at loglevel 7 and retain both failed boot attempts.
- Preserve strict root-document rejection diagnostics and final relay counters at PNG decode.
- Omit Page.stopLoading only for BeginFrame; restore beta.140 View capture command without optimizeForSpeed.
- Sign private preview URLs only at the pinned root relay request, retaining the original 60s lifetime and rechecking the initiating user and delegated permission.
- Preserve real-PNG and document acceptance, current deadlines, full-page surface and immutable runtime.

## [1.4.0-beta.154] - 2026-12-15

### Changed (published 2026-12-15 16:57:33 UTC; installed on Hostinger; CLI admission and boot recovery verified, screenshot fidelity still blocked)

- One bounded pre-request QEMU boot retry, explicit child reap and shared capture deadline.
- Detailed initramfs entry and early mount checkpoints; verified overlay profile v7.
- Restore signed effective WordPress home and site URL in the local CLI only after HMAC, independent installation identity and permission checks.
- Six negative admission cases exercised in real disposable WordPress; natural and forced recovery real-pixel research passed.
- No Chromium rebuild, no capture default change.

## [1.4.0-beta.153] - 2026-12-15

### Changed (published 2026-12-15 15:55:18 UTC; installed on Hostinger, site identity mismatch and early boot stall observed)

- Retry missing BeginFrame image data up to four bounded attempts, retaining PNG validation and explicit error evidence.
- Persist kernel, early init and root mount checkpoints in the worker heartbeat.
- Recreate validated effective home hostname and port in CLI; classify mismatch without changing signed site identity or authorization.
- No Chromium rebuild or capture default change.

## [1.4.0-beta.152] - 2026-12-15

### Changed (published 2026-12-15 15:01:19 UTC; installed on Hostinger, local directory admission failed)

- Preserve fixed WordPress-derived HTTPS context in the local PHP child; retain signed site and owner checks.
- Classify nine early worker admission errors using fixed exit codes; detached mismatch and real WordPress acceptance tests cover rejection and successful admission.
- No changes to Chromium or capture defaults.

## [1.4.0-beta.151] - 2026-12-15

### Changed (published 2026-12-15 14:10:53 UTC; installed on Hostinger, capture QA pending)

- Add opt-in BeginFrame viewport mode with fixed guest-local launcher flags, two priming frame ACKs and actual PNG response verification.
- Keep existing viewport and full-page defaults and immutable runtime unchanged. All eleven synthetic pixel modes and isolated actual Divi published/draft HTTP tests passed before candidate version increment.

## [1.4.0-beta.150] - 2026-12-15

### Changed (published 2026-12-15 13:34:22 UTC; Hostinger QA pending)

- Add actual guest pre/post memory and free shared memory buckets, fixed browser log failure classes (memory, GPU, renderer, storage, none, unknown).
- Add bounded private detached shell, PHP entry, WordPress bootstrap, worker-return and exit-class evidence. Do not retain raw output or expose local paths.
- Require actual guest health markers with real pixel proof for immutable-runtime CI.

## [1.4.0-beta.149] - 2026-12-15

### Changed (published 2026-12-15 11:50:15 UTC; Hostinger installed and tested)

- Real View CSS-only capture timed out after all resources were delivered; local-only worker expired without entry. Disposable WordPress and Divi real HTTP published/draft pixel tests passed.

- Add allowlisted per-request viewport path selection, preserving full-page surface capture and immutable runtime. Record distinct screencast ACK, frame and valid PNG evidence.
- Support explicit local-only signed job dispatch. Preserve fixed bounded WordPress DB environment values locally, as proven in disposable real WordPress, without logging or exposing them.

## [1.4.0-beta.148] - 2026-12-15

### Changed (published 2026-12-15 11:06:50 UTC; Hostinger installed and tested)

- Two real viewport Screencast attempts timed out after complete resource transfer; both workers released their locks.

- Use genuine Chromium screencast PNG frames for viewport capture, validating exact dimensions and path markers; retain surface capture for full-page PNG. Independent 2GiB experiment verified real CSS and JavaScript pixels, including 92 requests.
- Add bounded owner-authorized missing-event recovery and local PHP CLI dispatch, using the existing signed job, original TTL and permission checks. Preserve the watchdog, immutable runtime and duplicate-render exclusion.

## [1.4.0-beta.147] - 2026-12-15

### Changed (published 2026-12-15 10:10:38 UTC; Hostinger installed and tested)

- Real Hostinger capture confirmed 64MiB guest tmpfs but timed out at capture ACK. Two asynchronous jobs lost their cron events before worker entry; no PNG from these beta.147 tests.

- Create /dev/shm after the devtmpfs pivot, require successful 64MiB tmpfs mount with mode 1777 and verify actual capacity in the capture helper; reject unverified persistent captures. Keep the original runtime immutable and add the 92-request compositor pixel gate.
- Expose bounded WP-Cron dispatch and pending-event/lock evidence without clearing locks or returning tokens. Live screenshot acceptance remains unproven.

## [1.4.0-beta.146] - 2026-12-15

### Changed

- Published 2026-12-15 01:33:49 UTC; installed on Hostinger via MCP. Two real-page jobs timed out at capture ACK and released their locks; a later minimum viewport job stalled before starting. No live PNG.
- Persist signed worker heartbeat, bounded fixed-enum checkpoints and numeric relay/guest progress. Observe the existing lock without breaking it; record a fixed PHP fatal marker when shutdown permits. Check the capture deadline before another upstream request.
- Include a release-owned static QEMU watchdog, SHA-256/size bound to the overlay manifest. Bind watchdog to its PHP parent and QEMU child to watchdog with Linux parent-death signals, and enforce an independent 145-second deadline on the owned direct child. Preserve inherited lock until child exit; no caller-selected PID, arbitrary MCP command or forced unlock. Test parent death and lock release with disposable subprocesses.
- This is a containment and diagnosis change, not a proven real-page rendering fix. The old unsupervised beta.145 lock subsequently cleared without forced unlock; real-page pixel acceptance remains unproven.

## [1.4.0-beta.145] - 2026-12-15

### Changed (published 2026-12-15 00:13:25 UTC; actual Hostinger overlay verified, capture stalled)

- Build a small release-owned capture initramfs from the exact published digest-pinned Chromium159 runtime. Verify ABI, archive identity, base initramfs hash and overlay SHA-256/size; QEMU snapshot mode applies the new CDP helper to the temporary guest only. A missing, tampered or unapplied overlay fails closed for persistent captures; no old-helper fallback.
- Strict top-level CDP response ID/error handling, speed-oriented PNG encoding and bounded 45-second capture ACK experiment. Keep isolated guest network, existing relay and PNG bounds unchanged. Expose verified profile and actual guest application evidence.
- Test the actual slim distribution and all five viewport/stress/full-page CSS/JS pixel modes on the pinned runtime installed by the production installer, including original guest disk/initramfs hash checks. Release workflows ship only the overlay and ordinary plugin code/Go renderer, not a new browser.
- Actual Hostinger update via MCP succeeded first try (21,971,717-byte ZIP), 61 verified persistent runtime files retained and overlay profile verified. Draft #259 job stalled, no terminal guest diagnostic or PNG, subsequent start returned busy. Current-token native dry-run remains broken.

## [1.4.0-beta.144] - 2026-12-14

### Added (published 2026-12-14 23:40:56 UTC; live async lifecycle passed, visual and dry-run acceptance failed)

- Private asynchronous real Chromium PNG start/status/result abilities, initial administrator-only single-job scope, owner and live post permission checks, signed site-bound state, expiration, and optional bounded Base64 chunk retrieval with SHA-256 reconstruction verification. Existing sync screenshot path remains available.
- Faster bounded multi-member runtime extraction, correct authenticated member count and progress timestamp. Future sidecar-aware releases remain below 30 MB and reuse the exact pinned runtime.
- Scope semantic and native validation descriptors to used and inserted module types; skip unnecessary breakpoint discovery for set/unset/preset while retaining existing validation checks. Live dry-run acceptance still required.
- No new browser binary or ABI. Live Hostinger MCP update succeeded first try (20,426,961-byte ZIP), 61 verified persistent files retained. All three live asynchronous jobs exposed structured capture ACK failures, not an MCP disconnect. Both current-token dry-runs still failed. All official betas require live Hostinger upgrade and QA, not CI alone.

## [1.4.0-beta.143] - 2026-12-14

### Changed (published 2026-12-14 19:06:45 UTC; persistent runtime migration verified, real-page PNG acceptance pending)

- Separate the WordPress plugin code and Go fallback renderer from Chromium/QEMU. The official **beta.143 plugin ZIP is required to remain below 30 MB**; browser binaries and the Chromium guest image must not be bundled.
- Use the **175,172,105-byte** sidecar `mcp-qemu-chromium159-runtime-v1.zip` from the official beta.142 release, derived reproducibly from its SHA-256-pinned 195 MB archive. Sidecar SHA-256: `f6a878021ba976e32e36eef0238d7a4a16095cb4a1514f4b67a536f4b18f8e69`. Fixed guest ABI: `chromium159-cdp-fullpage-v1`.
- Check automatically for a verified private runtime on WordPress, retaining it between plugin updates. On absence or incompatibility, WP Cron resumes strict HTTP 206 4 MiB download chunks and 16 MiB ZIP-member extraction, verifies source hash, file CRCs, file SHA-256 and site-specific HMAC, then atomically activates the persistent runtime. Expose sanitized `get-status.runtime_module` progress; quarantine tampered installations.
- Both main and tag release publishers **refuse beta.143** until GitHub confirms the exact pinned sidecar hash and size. CI proved real CDN HTTP 206 and real PHP verification of all **61 sidecar files**.
- Published official 20,419,380-byte ZIP; actual Hostinger installation completed all 61 private runtime files and verified HMAC. Offline QEMU/Chromium PNG and JavaScript diagnostics passed. Real-page captures on drafts #259/#231 and Shop #211 still failed at capture ACK or MCP timeout; installation performance and dry-run defects are tracked in #224/#232.

## [1.4.0-beta.142] - 2026-12-14

### Added (candidate; genuine Hostinger full-page acceptance pending)

- Return a real Chromium159/QEMU PNG for `full_page=true` at the existing viewport widths using guest-only CDP layout height and `Page.captureScreenshot(captureBeyondViewport=true)` with bounded numeric clip; viewport CSS width and independent signed PHP origin relay unchanged.
- Enforce 30,000px max page height, 100 million pixels and 25 MiB PNG on both isolated guest and host. No guest NIC, no external browser, no new WordPress privileges.
- Verified real Chromium QEMU PHP serial-relay fixture PNGs at 390×1,835 pixels: JavaScript-enabled 9,211 bytes, CSS-only 9,020 bytes. Retain all viewport, 30-resource, native WordPress/Divi/WooCommerce CI checks. The research stability probe may retry once only on a proven infrastructure QEMU thread-creation error, never accepting incomplete executions.
- Hostinger remained on beta.140 when checked; QA #259 returned an all-white valid 390×360 PNG, which is not an acceptable proof of WordPress visual fidelity. Deployment and full-page site pixels require separate verification.

## [1.4.0-beta.141] - 2026-12-14

### Changed (published; genuine heavy-page Hostinger screenshot pixels pending)

- Actual installed beta.140 on Hostinger served root HTML and first-party assets to published Shop #211 and private Divi draft #231, acknowledged Page.getLayoutMetrics, but then timed out specifically at Page.captureScreenshot (capture/ack_timeout). This is a heavy-page compositor-stage failure, not a universal WordPress draft authentication, QEMU boot or serial relay outage.
- After layout ACK, activate ONLY the existing, owned guest-local CDP tab with acknowledged Page.bringToFront, drain one bounded second for a compositor frame, and request standard stock Chromium fromSurface=true viewport capture. No new browser target, host listener, guest NIC, arbitrary URL, Chrome binary change or sandbox bypass.
- Add a fixed ACTIVATE diagnostic stage while preserving the original private signed PHP same-origin relay, no raw page/CDP content, 25 MiB PNG/dimension bounds, guest 105s and host 135s watchdogs.
- Genuine QA draft #259 **did produce real WordPress/Divi Chromium PNGs at 390x360 on Hostinger beta.140**, both with JavaScript enabled and explicit CSS-only mode; its visible site navigation, search and QA snapshot heading prove capture can work for some real WordPress pages. This positive evidence does not establish a fix for heavier Shop or Divi pages.
- Preserve mandatory real Chromium159 QEMU JS-green, CSS-red and 3000-DOM/30-resource JS-green PNG tests, independent WordPress/Divi/WooCommerce integration and official GitHub release gates. Mark heavy-page screenshot acceptance only after the actual Hostinger pixels are inspected.

## [1.4.0-beta.140] - 2026-12-14

### Changed (published; genuine QA PNGs succeed but heavy Shop/Divi capture remains blocked)

- Change the guest-only Chrome DevTools Protocol client from fire-and-forget commands plus a fixed sleep into **explicit matching command-response acknowledgments**. Wait for navigation to commit before the rendering interval, drain unsolicited WebSocket notifications during loading, confirm stopLoading and Page.getLayoutMetrics, and request a genuine Chromium `Page.captureScreenshot` with `fromSurface=false` instead of the previous stalled surface-compositor path.
- Emit only bounded, privacy-safe `cdp_stage` and `cdp_error` enums on failures, distinguishing page, viewport, script, navigate, drain, stop, layout and capture phases. No native CDP frames, HTML, signed draft preview URLs, browser output, file paths or credentials leave the isolated guest.
- Require actual Chromium159 PNG pixels through the original PHP virtio-serial origin relay in **three** independent QEMU CI boots: default JavaScript-green, opt-in CSS-only red, and a new first-party **30-resource / 3,000-DOM-element** large HTML/CSS/JavaScript load (390×360 screenshot, center RGB 0,160,80, PNG 5,241 bytes). Maintain authorization, no guest NIC, resource and 25MiB image limits, guest 105s and host 135s execution watchdogs.
- Official beta.140 was published 2026-12-14 14:04:17 UTC and installed on Hostinger. Shop #211 and draft #231 still reached layout ACK and then failed capture/ack_timeout after valid authorized resource delivery, but QA draft #259 returned real 390x360 Chromium site PNGs in both full-JavaScript and CSS-only modes. A complete asynchronous screenshot job remains unimplemented.

## [1.4.0-beta.139] - 2026-12-14

### Added (published; actual Hostinger CSS-only page still failed CDP read timeout)

- Introduce **explicit, permission-gated `javascript=false`** for the existing `divi-screenshot` Ability, defaulting to `true` for full JavaScript behavior. The same isolated Chromium159 guest uses `Emulation.setScriptExecutionDisabled` on its guest-local CDP target **before** authorized page navigation. No guest NIC, external debugger, arbitrary URL, draft publishing, host cookies or changed HMAC authorization.
- Return only genuine browser-rendered PNG data from this mode, explicitly labelled `javascript_enabled=false` and `render_method=...-css-only`, with a warning that dynamic widgets/layouts can be absent. This is a reduced-fidelity diagnostic path, **not** a pixel-perfect full-JavaScript solution or a server-side drawing.
- Strengthen distribution CI: a second real QEMU/Chromium/CDP/virtio-serial PNG boot must preserve first-party CSS-red center pixels when JS is explicitly disabled, while the existing primary JavaScript-enabled green-pixel test remains mandatory.
- Hostinger beta.138 is proven to serve Shop #211 HTTP200 with 30 first-party resources, but `Page.stopLoading` and a 24s read deadline still returned `rc92;cdp_error=read_timeout` and **no PNG**. Beta.139 is a targeted alternative to isolate complex page JavaScript from browser compositor progress; actual live pixels remain pending.

## [1.4.0-beta.138] - 2026-12-14

### Fixed (published; real Hostinger PNG still blocked by CDP read timeout)

- On genuine Hostinger beta.137, both a published WooCommerce Shop (#211, 30 accepted asset frames, root 316,972 bytes) and private Divi draft (#231, 92 accepted frames, root 311,473 bytes) completed the PHP virtio-serial relay but the guest CDP client timed out waiting for `Page.captureScreenshot` (`rc92`, no PNG). This validates the precise remaining blocker is the CDP/compositor stage, **not** authorized root loading, QEMU boot, HMAC draft permissions, nor the MCP transport.
- In the same sealed Chromium159 guest, issue `Page.stopLoading` after 14s of genuine CSS/JavaScript rendering and `Page.captureScreenshot` 2s later rather than relying on continuing navigation at the previous 25s capture point. Preserve the original browser, JavaScript execution, no guest NIC, fixed guest-only CDP port, allowed origin, bounded relay and binary-safe PNG checks.
- Shorten stuck CDP WebSocket frame reads from 50s to 24s and classify fixed `read_timeout`, `peer_closed`, or `protocol` states; the guest emits only fixed vocabulary and the public MCP diagnostic appends a bounded `cdp_error` enum. No native logs, page HTML, signed URLs or credentials are exposed.
- Retain real 390×360 QEMU/Chromium159/CDP HTML+external CSS/JS **green-pixel** regression as a mandatory package gate. CI success does not equal authentic Hostinger screenshot acceptance.

## [1.4.0-beta.137] - 2026-12-14

### Added (published; genuine Hostinger page capture failed with CDP rc92)

- Package a static C Chrome DevTools Protocol screenshot client inside the **same network-isolated QEMU guest** as official Chromium159. Launch unprivileged Chromium with a guest-only 127.0.0.1:9222 endpoint, set device metrics and navigate to the exact fixed guest-local relay before invoking `Page.captureScreenshot` directly. This avoids dependence on `--screenshot` page-load/virtual-time completion while preserving the original CLI path without the opt-in trusted kernel flag.
- Preserve the original HMAC-protected, same-origin first-party PHP virtio-serial relay, no guest NIC, no external CDP host port, 25MiB binary-safe PNG limit and bounded 105s guest/135s host watchdogs. No site content or credentials enter CDP command line, and only exact PNG signature/dimensions pass to MCP.
- Add a mandatory real QEMU/Chromium159/CDP acceptance that loads over 300 KiB original WordPress-like HTML and external CSS/JavaScript via PHP serial; both primary GitHub CI runs produced an independently decoded 390×360 PNG with **center RGB (0,160,80)** after JavaScript changed the background. Official page screenshot acceptance on Hostinger is still pending; this is **not** an asynchronous PHP job implementation.

## [1.4.0-beta.136] - 2026-12-13

### Added (published; detached worker persistence verified on Hostinger)

- Introduce two admin-only, bounded MCP abilities to test whether an inert detached `/bin/sleep` child survives a completed MCP request; start returns an opaque 128-bit identifier, status inspects it on a separate authorized request. No user commands, WordPress content, guest network or screenshot bytes are processed.
- Require a two-independent-PHP-process CI smoke and an explicit allowlist security audit for the fixed new process launch; keep asynchronous QEMU/Chromium screenshot implementation gated behind actual Hostinger detached-worker persistence and subsequent PHP CLI bootstrap checks.
- Document the intended durable screenshot job protocol with owner-bound status/result, expiry, concurrency limits, just-in-time private HMAC draft authorization and full PHP relay ownership. Synchronous real-browser capture remains unchanged; genuine beta.135 Divi/WooCommerce pixels have **not** passed acceptance.

## [1.4.0-beta.135] - 2026-12-13

### Fixed (published; genuine Hostinger Divi/WooCommerce PNG acceptance pending)

- Add Chromium Headless Shell's official `--timeout=60000` screenshot wall-clock fallback alongside the existing 5000ms JavaScript virtual-time budget. Full Divi/WooCommerce requests can keep the virtual-time budget paused while 90+ first-party assets load; a bounded Chrome timeout forcibly captures the current page rather than being killed by the guest's 110-second watchdog. Keep QEMU host 135s deadline and flag remaining-resource fidelity limits.
- Strengthen bundled microVM Chromium PNG/CSS/JavaScript fixture with an incomplete first-party image response, plus a source-level assertion that the distributed capture launcher contains both fixed timeout flags. The older guestfwd helper closes idle connections in about 21s, so this test does not alone prove that the 60s Chrome fallback was exercised; actual Hostinger PNG inspection is still mandatory.
- Assert in the real PHP-to-QEMU bundled screenshot fixture that original WordPress-like HTML exceeds 300KiB, was actually served as gzip, and at least three guest serial response frames were queued and completely written. Retain the same static asset allowlist, short-lived HMAC draft authorization, no guest NIC and unchanged Chromium159 binary.
- Hostinger beta.134 verified 311,473B signed Divi draft HTML gzipped to 49,387B; relay processed 92 first-party requests and wrote all 92 frames, but Chrome still timed out rc137 without a PNG. This is a targeted capture-completion attempt, not a claim of full pixel fidelity.

## [1.4.0-beta.134] - 2026-12-13

### Fixed (published; authentic Hostinger page pixel acceptance pending)

- Compress only authorized first-party HTML/CSS/JavaScript bodies larger than 8 KiB when the bounded gzip result is substantially smaller, to reduce the virtio-serial transfer cost inside the networkless QEMU/Chromium159 microVM. Preserve original uncompressed 2 MiB per-body and 24 MiB overall limits, same-origin allowlist and private HMAC draft authorization. Emit standards-compliant gzip Content-Encoding and encoded Content-Length. Never gzip unsupported binary types or error pages.
- Extend fail-only, redacted QEMU screenshot diagnostics to `v9` with integer-only original/wire byte sizes and fixed gzip/identity encoding, without exposing drafts, URLs, credentials or native Chromium logs.
- Test exact >300 KiB HTML gzip roundtrip and original-size rejection in PHP unit tests; enforce end-to-end CSS/JS green pixel after transferring >300 KiB original HTML through the packaged QEMU/Chromium PHP relay in isolated CI. The Chromium binary, guest VM and timeout settings are unchanged.
- Hostinger beta.133 verified real private Divi draft #231 (HTTP 200, 311,473 bytes) and published Shop #211 (HTTP 200, 308,638 bytes) with both host-side serial response frames completely written, but Chromium capture still timed out rc137. This candidate targets transport size only; no live pixel success is claimed before deployment and visual inspection.

## [1.4.0-beta.133] - 2026-12-13

### Fixed (published; genuine Hostinger Divi/WooCommerce pixels still pending)

- Authenticate exact-target, short-lived HMAC screenshot draft previews at WordPress init priority 0 even when another plugin has cached an anonymous current user. Preserve editor edit_post check, target hash, signature and expiration; never publish the draft.
- Prove real disposable WordPress HTTP screenshot preview access without cookies, including token tampering rejection. All signed URLs and cookies remain confined to a private CI file, not logs.
- Distinguish Chromium timeout from PHP relay response delivery using bounded upstream HTML bytes/fetch duration and virtio-serial frames queued, sent and pending. No new guest network, Chromium binary or QEMU CPU changes.
- Hostinger beta.132 is installed, QEMU/TCG boot and synthetic Chromium159 PNG/JS already pass; real Divi draft #231 got 404 from HTTP self-fetch and published WooCommerce Shop #211 timed out rc137. These changes are not yet a real-page visual pass.

## [1.4.0-beta.132] - 2026-12-13

### Fixed (published; genuine Hostinger Divi/WooCommerce pixels still pending)

- Fail closed when QEMU/Chromium generates a syntactically valid PNG of the relay's synthetic 502 `Asset unavailable` response rather than the pinned WordPress frontend HTML. Require verified status-200 HTML root document independently of PNG dimensions/signature.
- Return only a fixed, privacy-safe root-document result enum plus numeric upstream HTTP status/limited request count; discriminate upstream HTTP failure, invalid/empty body, >2 MiB response, unsupported MIME, non-HTML document and relay budget. Never disclose page content, signed preview URLs, secret keys or raw browser logs. Preserve strict same-origin, networkless guest and authentic Chromium raster.
- Live Hostinger beta.131 proved both software-TCG 896 MiB microVM CPU variants boot Linux/init/ext4, and complete Chromium 159 PNG+JavaScript fixture passes in 59.0s exit0. Real Divi draft #231 returned a 2,549-byte PNG that visually contained only `Asset unavailable` (false positive), and WooCommerce #214 at 1280x720 timed out with capture exit137 after HTTP200 root fetch. Real-page screenshots remain **not accepted**.

## [1.4.0-beta.131] - 2026-12-13

### Fixed (published; Hostinger partial acceptance only)

- Return real validated Chromium PNG/JPEG screenshots through MCP as JSON-safe Base64 with exact byte counts, MIME and a strict non-UTF8 roundtrip test; the image pixels, WordPress permissions, and isolated QEMU rendering are unchanged.
- Use WordPress's single-plugin `Plugin_Upgrader::upgrade()` instead of `bulk_upgrade()` for this plugin's official releases, narrowing site-wide maintenance to the installation phase instead of the large ZIP download. Preserve exact-version GitHub validation, plugin activation restoration and strict success handling.
- Hostinger beta.130 upgrade attempts from beta.129 returned connector errors and transient WordPress 503 maintenance. Recovery confirmed installed beta.129; neither beta.130 active boot nor genuine site PNG has been accepted yet. This candidate does not assume PHP timeouts or successful host screenshots.

## [1.4.0-beta.130] - 2026-12-13

### Added (published; Hostinger active-boot observations pending)

- Isolate **unpaused** QEMU software-TCG Linux boot with three short, fixed, no-network experiments. Distinguish kernel entry, early initramfs, ext4 root mount and guest init from Chromium/browser or WordPress relay failures, preserving an authenticated administrator-only ability.
- Return only bounded enum/boolean observations for CPU cgroup quota, KVM presence, guest boot phases, disk/mount failures, timeout and kernel panic. Never return raw QEMU stdout/stderr, paths or website content. No Chromium recompilation and no change to the production browser transport.
- Prior Hostinger beta.129 paused microVM preflight passed all 12 stages and host syscall controls; separate 110-second Chromium fixture timed out before early init. Paused QEMU success is not proof of guest CPU execution, so genuine active-boot measurements remain required.

## [1.4.0-beta.129] - 2026-12-13

### Added (published; genuine Hostinger screenshot acceptance pending)

- Bypass QEMU SLIRP / guestfwd in real captures: run a small statically compiled guest HTTP proxy on `10.0.2.100:8080` bound to guest loopback, and transport request lines over a private QEMU virtio-serial port backed by the existing per-capture AF_UNIX listener. No host TCP sockets or unrestricted guest networking.
- A bounded, length-framed request-line-only protocol reuses WordPress PHP's pinned document and static-asset allowlist. No guest-supplied host headers, cookies, POST bodies, signed preview URLs or WordPress credentials cross the transport. Stock Chromium 159 is unchanged; the existing research guestfwd fixture remains independently testable.
- Actual Hostinger beta.128 Divi #231 and WooCommerce #214 captures failed with `qemu_host=socket_error;guest_helper_spawned=0;helper_direct=pass;accepts=0`. Thus the original QEMU host network is blocked, though the private Unix helper itself works. New `qemu_capture_diagnostic:v7` reports serial transport phases. Real screenshots are not accepted until genuine PNG output succeeds.

## [1.4.0-beta.128] - 2026-12-13

### Added (candidate; authentic Hostinger screenshot acceptance pending)

- Add a fixed private, mode-0600 helper spawn marker in the existing random mode-0700 AF_UNIX directory. The trusted static guestfwd helper creates the marker before attempting its Unix connection; the PHP relay reads only a boolean before securely cleaning up. This distinguishes **QEMU did not invoke the helper** from **helper invoked but failed to authenticate/connect** without capturing guest page content, signed URLs, raw process logs or filesystem paths in MCP responses.
- Add a bounded classification of native QEMU stderr into a small allowlist (guestfwd spawn, user-net, socket-denied/error, resource, config, other/none) in `qemu_capture_diagnostic:v6`. The untrusted original message is never returned, persisted or logged. Expand unit and packaged QEMU direct-helper acceptance for the marker.
- Official beta.127 deployed on Hostinger: both Divi #231 and WooCommerce #214 still fail real PNG capture with `capture_rc=1;reason=network;probe_failed=1;accepts=0`, but critically `helper_direct=pass` proves that the authenticated Unix helper and PHP relay function **outside QEMU**. The guest-to-QEMU guestfwd stage remains under investigation; Chromium 159 is unchanged.

## [1.4.0-beta.127] - 2026-12-13

### Fixed (candidate; authentic Hostinger PNG acceptance pending)

- Replace the host-only TCP 127.0.0.1 dependency in the QEMU guestfwd static helper with a **per-capture AF_UNIX socket** created by PHP in a random mode-0700 directory with a mode-0600 socket. Keep the existing fresh 256-bit helper authentication secret, hardcoded guest virtual destination and restricted WordPress-only asset allowlist; never export the Unix path, signed draft URL or native stderr.
- Avoid QEMU/Chromium rebuilds: preserve stock Chromium 159, bundled microVM and the guest HTTP origin. The native helper chooses Unix only when the trusted PHP renderer supplies the private socket path, retaining optional TCP for existing offline CI fixture coverage.
- Add a deterministic PHP unit test of Unix socket permissions, restricted-request authentication and cleanup; retain the full packaged QEMU-to-PNG JavaScript integration gate. On actual beta.126 Hostinger, both Divi #231 and WooCommerce #214 failed with `php_loopback=connect_failed;helper_direct=connect_refused`, proving that even same-process PHP TCP loopback is unavailable. The new Unix transport is an unverified Hostinger candidate until genuine page PNG acceptance.

## [1.4.0-beta.126] - 2026-12-13

### Added (candidate; Hostinger acceptance pending)

- Distinguish the static guestfwd helper's **documented fixed exit statuses** from a QEMU/guest network failure: 23 means a native `socket()` failure, 24 means a native `connect()` failure, 126/127 means executable launch failure; additionally distinguish fixed policy-denied, refused, unreachable and resource-exhausted errno buckets with dedicated C exit codes (28–34), never a raw errno or native log. Do not return raw stderr, errno, process paths, ports, credentials or signed content.
- Add an independent PHP-to-PHP loopback TCP bind/connect/accept control with no WordPress request or credentials. On failed real captures, report only fixed `php_loopback` and `helper_direct` identifiers in `qemu_capture_diagnostic:v4` (the guest request counters are snapshotted before these probes).
- Official beta.125 was deployed and reproduced on Hostinger: both Divi #231 and WooCommerce #214 report `capture_rc=1;reason=network;helper_direct=no_connect;accepts=0`. That establishes failure of the helper control, **not yet whether its executable cannot start or its native socket/connect is blocked**. Keep on-host visual acceptance pending.

## [1.4.0-beta.125] - 2026-12-13

### Fixed (candidate; Hostinger screenshot and guestfwd acceptance pending)

- Restore WordPress-ZIP-stripped executable permissions for the nested private QEMU ELF binary and glibc loader as well as the wrapper and static relay helper before a real screenshot. Beta.124 initially failed with QEMU exit 126 until the separate preflight repaired the package.
- Add a failure-only, host-local direct relay-helper probe using the **same authenticated PHP loopback and packaged static helper**, but requesting an intentionally forbidden `/wp-admin/` path that cannot fetch signed drafts or WordPress content. Report only fixed pass/fail classes in `qemu_capture_diagnostic:v3`.
- On beta.124 Hostinger, after permission repair both Divi #231 and WooCommerce #214 returned `capture_rc=1;reason=network;route_ready=1;probe_failed=1;accepts=0`: the independent guest BusyBox HTTP client cannot reach the relay. The new host-only helper control isolates guestfwd helper spawning from host helper or loopback failure before attempting a network redesign. Continue to require actual on-host PNG acceptance.

## [1.4.0-beta.124] - 2026-12-13

### Added (candidate; Hostinger acceptance pending)

- Diagnose on-host Chromium `capture_rc=1` before any HTTP request with bounded guest route checks, fixed-vocabulary classification of private browser diagnostics, and one failure-only first-party HTTP probe. Never return raw Chromium logs, page HTML, preview signatures, or tokens.
- Distinguish QEMU guest TCP/guestfwd failure from Chromium startup using loopback accepted/authenticated counters and sanitized `qemu_capture_diagnostic:v2` fields. The guest probe targets only the already-authorized same-origin root after a failed capture.
- Hostinger beta.123 confirmed installed. Both Divi #231 and WooCommerce #214 real viewport captures still failed with zero relay requests; isolated synthetic Chromium tests unexpectedly timed out twice even though 12/12 paused QEMU preflights pass. See issue #185. Do not mark visual QA successful until both on-host screenshot and synthetic PNG/JS gates pass.

## [1.4.0-beta.123] - 2026-12-13

### Added (candidate; safe diagnostics for on-host real-page capture failure)

- Expose strictly fixed-format browser startup, guest network, guest capture, PNG-transfer and host-loopback relay counters **only on failed real-page requests**, through the existing `warnings` field. Never return page URLs, HTML, HMAC tokens, native stderr, screenshot bytes or unbounded diagnostic strings.
- Preserve the authenticated same-origin WordPress relay and working Chromium 159 QEMU fixture. Official beta.122 was installed through `update-self` on Hostinger: the offline Chromium 159 synthetic PNG/JavaScript diagnostic still passes, but both editable draft Divi #231 and published WooCommerce #214 real-page screenshot tests returned `qemu_capture_guest_failed`. A fixed-vocabulary diagnostic is needed to isolate network/HTTP/PNG root cause rather than guessing.

## [1.4.0-beta.122] - 2026-12-13

### Added (published 2026-12-13 12:40:01 UTC; offline CI proven, real Hostinger page capture failing)

- Enable genuine on-host Chromium 159 **PNG viewport** screenshots for authorized WordPress and Divi 5 content using `ScreenshotEngineInterface`. Preserve per-page edit permission checks and a short-lived target-specific HMAC for draft previews. Explicitly refuse full-page and JPEG requests pending separate accurate implementations.
- Introduce a private PHP same-origin HTTP relay for the guest's fixed `http://10.0.2.100:8080/` URL. Allow only the signed WordPress root document and bounded first-party CSS, JavaScript, font and image assets; reject external networks, redirects, arbitrary routes, unsafe URL encoding, cookies and PHP/admin/REST targets.
- Bind the local relay to 127.0.0.1 with a **fresh 256-bit helper-only authentication secret per capture**. The secret and signed preview target never enter the guest browser or native process arguments. No native Chromium duplication or remote screenshot service is introduced.
- Add a bounded static PNG base64 encoder to the already bundled Chromium guest launcher. The stock BusyBox package lacked the base64 applet; the new transport is verified by exact byte decoding and a genuine JavaScript-modified green pixel under 2-GiB host virtual address limit.
- Establish CI acceptance of the full **WordPress-like PHP relay → QEMU guestfwd → Chromium → serial PNG → PHP screenshot engine** path with an authorized synthetic draft fixture and first-party external CSS/JS. **Published and installed** on Hostinger: the independently verified offline QEMU Chrome PNG/JavaScript probe still passes, but real draft #231 and published page #214 screenshot attempts both return `qemu_capture_guest_failed`; the new real-page path is not yet verified on Hostinger. The independent Go/PHP approximations remain unchanged.

## [1.4.0-beta.121] - 2026-12-13

### Fixed (published 2026-12-13 11:35:25 UTC; Hostinger full synthetic Chromium/JS acceptance passed)

- Bundle the missing, SHA-256-manifested QEMU `bios-microvm.bin` from the pinned Ubuntu build runner, plus a bounded allowlist of optional boot ROMs. Launch QEMU with its **private firmware search directory** (`-L`) rather than relying on system QEMU data on GitHub Actions that is absent on Hostinger.
- Verify every shipped firmware blob and its manifest in the **exact distributable**, not just the runner research bundle. QEMU TCG accelerator module remains privately loaded; native Chromium is still removed.
- Require the executable QEMU package to report firmware presence before preflight/full synthetic-guest diagnostics, and classify BIOS load failure as a fixed, privacy-safe `bios_firmware` error signature.
- Official beta.120 was installed on Hostinger but all nine microvm variants exited 1 before kernel. Beta.121 fixed missing microvm firmware and was subsequently **published and installed** through `update-self`: all 12 QEMU startup/preflight stages pass, plus two independent full on-host Chromium 159 synthetic PNG/JavaScript executions complete with QEMU exit 0 in ~53 and ~57 seconds. This established browser viability, **not** authorized real WordPress/Divi frontend screenshots (added separately in beta.122 candidate).

## [1.4.0-beta.120] - 2026-12-13

### Added (published 2026-12-13 02:53:03 UTC; Hostinger identifies machine creation failure)

- Add strictly bounded, admin-only QEMU startup A/B controls: no-machine with explicit TCG initialization, microvm with the upstream default accelerator, and microvm with default CPU model; keep the existing baseline and trace stages intact, no guest networking.
- Add a fixed-vocabulary early-exit diagnostic signature (`format`, `component`, `action`, capped error count) for each paused stage and the independent Chromium synthetic-guest probe. Parse QEMU output **only in memory** and never return original stderr, private paths, tokens, dynamically derived error messages or guest data.
- Real Hostinger beta.119: no-machine startup fixed by the bundled TCG module, but every microvm exits 1 before kernel with `qemu_other_error`. This candidate distinguishes accelerator/CPU/machine/loader and kernel-image hypotheses without guessing the cause.
- All required main CI and ephemeral WordPress/Divi/WooCommerce checks passed before official publication. Installed on Hostinger with the built-in updater: all no-machine probes including explicit TCG start; nine microvm probes return `exit_code=1`, sanitized `component=machine, action=could_not`, before Linux. No PNG or JavaScript; see beta.121 firmware packaging candidate.

## [1.4.0-beta.119] - 2026-12-13

### Fixed (published 2026-12-13 02:28:54 UTC; Hostinger early assertion resolved, microvm still blocked)

- Include the missing QEMU 6.2 modular TCG accelerator `accel-tcg-x86_64.so` in the private bundled QEMU runtime, including its independent ELF dependency closure and SHA-256 manifest. Set private `QEMU_MODULE_DIR` so Hostinger does not need system QEMU modules.
- Require an actual CPU-paused `-machine none` QEMU process to remain alive until a bounded watchdog, beyond the previously insufficient `--version` test; verify the exact module, hash, and launcher in the distributable package.
- PR #176 passed CI, dependency and exact QEMU distribution acceptance on GitHub Actions. Official beta.119 was installed via authenticated `update-self` on Hostinger; `-machine none` remains alive to the watchdog rather than SIGABRT. The seven microvm variants and independent Chromium diagnostic now exit with code 1 in ~100–335 ms, without a GLib assertion, before Linux kernel. No PNG or JavaScript; next diagnostic beta.120 isolates this new error. No native Chromium duplication, unrestricted guest networking or false real-page browser screenshot claim.

## [1.4.0-beta.118] - 2026-12-13

### Added (published 2026-12-13 02:00:36 UTC; Hostinger identified missing QEMU TCG accelerator)

- Add strictly bounded, offline native QEMU startup tracing in two independent CPU-paused stages: no-machine/no-CPU and 64-MiB microvm. Use targeted upstream QEMU 6.2 tracepoint families, return normalized ordered families, counts, last category, safe fatal markers, captured truncation and elapsed time. No raw command output, timestamps, paths, memory pointers or sensitive data are returned.
- Identify the exact public upstream QEMU `accel/` file and known assertion invariant via fixed enum allowlists; preserve `unknown` for unexpected records.
- GitHub CI showed 1,244 and 1,469 captured native trace records in the two new stages (QOM and memory initialization families) with no VM failure. These runner results do not prove Hostinger guest boot. Direct Hostinger comparison is required; beta.117 on Hostinger still SIGABRTs before Linux with `source_tree=accel` and `assertion_kind=failed_invariant`.
- Hostinger beta.118 traced the precise QEMU 6.2 invariant `accel/accel-softmmu.c:82` / `ops != NULL` to an unregistered modular TCG accelerator class. All nine paused stages and the full synthetic guest SIGABRT before Linux kernel; no on-host Chromium screenshot was produced. Fixed by candidate #176, awaiting on-host verification.
- QEMU/Chromium binaries, guest network policy, synthetic fixture, PHP and Go fallback renderers and real-page screenshot availability are unchanged.

## [1.4.0-beta.117] - 2026-12-13

### Added (published 2026-12-13 01:20:36 UTC; Hostinger executable-memory checks pass but QEMU still aborts)

- Add strictly bounded 4-KiB native executable-memory tests for anonymous RX mmap, RW-to-RX mprotect, RW-to-RWX mprotect, and private memfd RX views. Execute no injected code, expose only fixed status enums, and immediately release all mappings.
- Add an optional offline 64-MiB QEMU preflight stage with `split-wx=on`, while retaining the unchanged baseline, original Chromium 159, no guest networking and all existing Go/PHP fallback paths.
- Combine the privacy-safe fatal assertion source-tree/kind diagnostic from #172 with #171. Hostinger beta.116 still SIGABRTs before Linux boot; no real Divi browser screenshot has been proven on that hosting platform.

## [1.4.0-beta.116] - 2026-12-13

### Added (published 2026-12-13 00:47:01 UTC; Hostinger pre-kernel GLib bail out persists)

- Add allowlisted, fixed-enum GLib severity and QEMU/GLib source-component classification to the existing admin-only offline QEMU preflight and full synthetic guest diagnostic.
- Verify with unit cases that arbitrary stderr, private paths, tokens and assertion expressions cannot escape into MCP results. Do not modify the underlying Chromium or QEMU payload, network policy or real-page screenshot availability.
- Hostinger beta.115 confirmed QEMU SIGABRT before Linux kernel despite native thread/eventfd/epoll/timerfd and membarrier QUERY support; the suspected RCU/membarrier cause remains **unproven**.

## [1.4.0-beta.115] - 2026-12-13

### Added (published 2026-12-13 00:20:19 UTC; Hostinger pre-kernel SIGABRT persists)

- Add read-only host membarrier QUERY capability checks to the statically linked syscall probe; expose only allowed result enums and supported-command booleans. Never execute a global membarrier syscall on shared hosting.
- Identify safe, predefined QEMU RCU, membarrier, uninitialized mutex and pre-monitor assertion clues without exposing raw output.
- Preserve QEMU-only Chromium 159, existing Go/PHP rendering fallbacks and permission checks; screenshot capability remains disabled pending an authorized browser relay.

## [1.4.0-beta.114] - 2026-12-12

### Added (published 2026-12-12 23:47:53 UTC; Hostinger QEMU SIGABRT persists)

- Add a compact, offline static host capability helper testing one native pthread and fixed eventfd, epoll, timerfd and 16-MiB mmap calls, plus bucketed seccomp and NPROC status; never return raw stderr, paths, credentials or URLs.
- Compare QEMU startup with no machine/CPU, a 64-MiB qemu64 microvm with 16-MiB TCG cache, and the 128/896-MiB production configurations; no guest network and no page data.
- Repair executable permissions for QEMU's private ELF loader, binary, launcher and capability helper on WordPress ZIP extraction; preserve the QEMU-only Chromium distribution and independent Go/PHP fallbacks.

## [1.4.0-beta.113] - 2026-12-12

### Fixed (published 2026-12-12 23:25:22 UTC; Hostinger QEMU SIGABRT before kernel)

- Fix the bounded QEMU paused-vCPU preflight by supplying the verified kernel/initramfs and repairing executable permission stripped by WordPress ZIP extraction.
- Return only enumerated termination signals, distinguish firmware/kernel requirements, and CI-test the actual shipped PHP preflight against the QEMU microvm.
- Keep the QEMU-only Chromium backend and separate PHP/Go renderers; real Divi screenshots remain disabled pending authenticated relay.

## [1.4.0-beta.112] - 2026-12-12

### Added (published 2026-12-12 22:41:30 UTC; Hostinger confirmed failure before boot)

- Add an admin-only bounded offline QEMU host preflight with paused virtual CPU (128/896 MiB; no disk, read-only disk, snapshot disk) that classifies startup failures without exposing logs, URLs, credentials or paths.
- Include sanitized QEMU full-probe host error, exit code and guest kernel/early-init milestones; retain QEMU-only Chromium and separate PHP/Go rendering fallbacks.

## [1.4.0-beta.111] - 2026-12-12

### Changed (published 2026-12-12 21:51:11 UTC; Hostinger guest boot failed)

- Remove the direct/native Chromium headless-shell executable and its private GNU loader/library payload from the WordPress ZIP, retaining inert compatibility PHP classes required by Jetpack Autoloader; ship QEMU Chromium 159 plus Go/PHP CSS-subset fallbacks.
- Retire native Chromium from screenshot registration and route the legacy browser diagnostics Ability to the QEMU-only probe, with status clearly distinguishing offline synthetic proof from real Divi page screenshots.
- Add CI and release gates that reject native Chromium executables in the ZIP and enforce a smaller 250 MB maximum asset size.

## [1.4.0-beta.110] - 2026-12-12

### Added (published 2026-12-12 20:47:42 UTC; Hostinger acceptance not confirmed)

- Add a packaged offline QEMU Chromium 159 microvm probe runnable on the installed WordPress host, with private loader, compressed QCOW2 guest disk and included kernel/initrd; no host downloads at runtime.
- Add a permission-gated `divi-qemu-browser-diagnostics` ability reporting actual synthetic PNG/JavaScript proof without returning browser logs or page data, preserving the existing native browser and PHP/Go fallbacks.
- Require the distributed compressed guest and its private QEMU loader to successfully boot and render on GitHub Actions before any beta is published; full real Divi page rendering is not yet enabled by this diagnostic-only stage.

## [1.4.0-beta.109] - 2026-12-11

### Added (published 2026-12-11 19:07:02 UTC; Hostinger verified)

- Add a private, full-content Divi page snapshot journal with chronological keyset pagination, checksums, previous-version references and capture across regular WordPress and MCP edits. Every saved commit is a complete copy of the page, not a patch or branch.
- Add an authenticated WordPress dashboard history browser: select earlier versions, preview the stored Divi-native page, compare against current fields and explicitly confirm a draft-only restore. Restore copies the entire saved version into a new commit while keeping all prior commits.
- Expose read-only MCP history list/get/diff/preview and permission-gated restore Abilities, plus `divi-history-image-preview` delivering a real Base64 PNG generated from the selected snapshot, not the current page. Signed user-bound preview URLs are reserved for the human's session and do not masquerade as agent pixels.
- Provide two independent on-host CSS-subset historical PNG engines: PHP Dompdf/GD (default, no native child process) and opt-in SHA-256 manifest-verified Go WebEngine (`engine=go`). Require exact post identity, checked snapshot hash and WordPress permissions, and return true engine/fidelity metadata. Neither engine implements a full Chromium frontend screenshot or JavaScript.
- Test real historical-versus-live image differences, permissions, unknown/cross-post snapshot references, malformed entries, safe readback and immutable restore semantics on disposable WordPress 7.1/7.2, Divi 5 and WooCommerce; keep main release and dependency CI gates.
- Known beta limitations: WordPress post-save hooks are not a transactional guarantee after process crashes; the private snapshot deletion path is presently bounded at 10,000 commits per permanently deleted page (reliable incremental cleanup is tracked in issue #128). Full, sandboxed Chromium still fails with `SIGTRAP` on Hostinger's constrained virtual address space. Experimental Chromium A/E research binaries are **not** bundled or production-approved.
- After the official beta.109 was installed via `update-self` on Hostinger, read-only MCP introspection confirmed all six history tools. Real draft #259 created three full snapshots (`snap:260`, `snap:261`, `snap:263`), rejected a stale expected-token restore with no mutation, then restored `snap:260` as the new full copy `snap:266` with all history preserved. Authentic historical PHP/GD and Go PNGs both rendered and differed from live third-version PNGs; existing Divi draft #231 also produced both historic PNG modes. On-host Chromium diagnostics remained `local_browser_sigtrap` in the same 2–4 GiB `RLIMIT_AS` bucket.

## [1.4.0-beta.108] - 2026-12-10

### Added (published 2026-12-10 20:33:32 UTC; Hostinger verified)

- Refine the manifest-pinned on-host Chromium address-space helper to report five finite RLIMIT_AS buckets between 256 MiB and 8 GiB. This distinguishes a 2–4 GiB account limit from a 4–8 GiB limit without revealing exact values, paths, PIDs, resource dumps or WordPress content.
- Keep the PHP diagnostic parser compatible with preexisting beta107 helper output. Add a no-RAM, no-network smoke test with six fixed per-child RLIMIT_AS ceilings plus PHP parser allowlist tests.
- This is diagnostic only: official Chromium process sandbox, Go renderer and PHP fallback remain unchanged; no experimental build with the V8 heap sandbox disabled is installed or bundled.
- After installing the official beta.108 on Hostinger, read-only browser diagnostics confirmed both soft and hard `RLIMIT_AS` limits in the **2–4 GiB** bucket; local Chromium `--version` still reports `local_browser_sigtrap` before raster startup. Go WebEngine and PHP Dompdf/GD CSS-subset fallbacks independently returned PNGs on the existing Divi 5 QA draft, but neither counts as a browser screenshot. This status is a tested release result, not a proof that a future low-VA Chromium variant will work.
- Post-release research PRs investigate the pinned browser's 32-GiB PartitionAlloc reservation and the exact `INT3` instruction. Such experimental GitHub Actions source builds and their artifacts are **not included in beta.108** and are not cleared for production use.

## [1.4.0-beta.107] - 2026-12-10

### Added (published 2026-12-10 17:51:10 UTC; Hostinger tested)

- Ship a SHA-256 manifest-pinned, single-process diagnostic GNU loader --preload interposer for exported mmap and mmap64 calls in a separate fixed Chromium --version subprocess. Only allowlisted request size buckets (32 GiB, 16 GiB, 256 MiB or bounded ranges) and outcome enums (ok, enomem, denied, einval, other) are returned; no pointer addresses or raw stderr survive.
- Add an offline C interposition smoke test, CI release fingerprint/runtime checks, and safe WordPress parser tests. No preloads for real screenshots; Go/PHP fallback engines unchanged.
- Hostinger beta106 observed RLIMIT_AS in the 256 MiB–8 GiB bucket; PROT_NONE anonymous 32 GiB and 16 GiB returned ENOMEM, while 256 MiB succeeded. This proves address-space restriction in the separate diagnostic process, not Chromium's exact failing syscall. GNU loader preloading cannot capture hidden glibc calls or direct syscalls, so an empty result is inconclusive.

## [1.4.0-beta.106] - 2026-12-10

### Added (published 2026-12-10 16:56:43 UTC; Hostinger tested)

- Add a fixed-selector `address-space` test to the build-time-packaged and SHA-256-pinned diagnostic helper. Under the bundled private ELF loader, read only bucketed `RLIMIT_AS`/`RLIMIT_DATA` and attempt three `PROT_NONE`, anonymous `mmap` virtual reservations (32 GiB, 16 GiB, 256 MiB), immediately `munmap` each before the next request. No physical RAM pages are written; each result is a short status enum.
- Restrict returned diagnostics to fixed-size parser values and no path/raw rlimit exposure. Add a no-RAM, no-network smoke test and unit tests that reject malformed stdout. The test is admin-only and triggers only after the normal Chromium startup fails.
- **Hypothesis under investigation:** disassembly of the beta105 official Chromium executable shows a deliberate `INT3` just before the captured post-trap RIP. Control-flow inspection identifies callers linked to anonymous virtual-address `mmap64` reservation failures, including paths involving 32 GiB and 16 GiB requested space. A failed fixed-size reservation supports a hosting limit; success would leave other alignment/allocator causes open. This does not yet prove the failing condition in the uninstrumented process.

## [1.4.0-beta.105] - 2026-12-10

### Added (published 2026-12-10 16:31:09 UTC; Hostinger diagnostics executed)

- Fix the GNU `LD_AUDIT` blind spot in the beta104 SIGTRAP diagnostics: the primary PIE executable's `link_map::l_name` can be empty under an explicitly invoked private glibc loader. Record that specific ELF PT_LOAD image with a fixed, non-user-controlled `main-program` marker, so its program-counter range is no longer silently discarded.
- Compare the audit module's loader-observed `main-program` mapping with a second, independent, bounded Linux `/proc/self/maps` identification of the fixed `chrome-headless-shell` basename. Only agreement emits a post-trap ELF VMA and file-relative offset, labelled **runtime candidate, not cryptographic proof**. A basename match alone never exposes an instruction address.
- Maintain bounded 24-event ring, fixed subprocess, hash-pinned audit module, strict privacy and independent Go/Dompdf fallback. Add native INT3 tests of a main PIE image after preinit, and PHP unit tests of both matching and mismatched map inputs. No sandbox bypass, network, debug attach or runtime compilation.

### Hostinger results and interpretation

- Installed beta105 via official WordPress `update-self`. Instrumented GNU `LD_AUDIT` and signal-time `/proc/self/maps` now agree that the intercepted `SIGTRAP` PC falls in main `chrome-headless-shell` (ELF VMA `0x84067f6`, file offset `0x84057f6`), before `la_preinit`. This is a runtime candidate mapping, not independently signed address provenance.
- Exact CI-built beta105 Chromium disassembly identifies `INT3` immediately before that VMA at `0x84067f5`, followed by `UD2` at `0x84067f6`. The trigger is deliberate code, but which failure path reached it on Hostinger remains unknown.
- The standalone five native DSO probes all still pass; Chromium remains blocked on Hostinger. The independent Go and Dompdf/GD CSS-subset renderers have not been changed.

## [1.4.0-beta.104] - 2026-12-10

### Added (published 2026-12-10 15:52:49 UTC; Hostinger diagnostics executed)

- Introduce a fixed-size 24-event ring inside the build-time-packaged, hash-verified GNU `LD_AUDIT` diagnostic module. At `SIGTRAP`, emit only nearby callback milestones (`la_version`, `la_objopen`, `la_activity`, `la_preinit`) to private scratch stderr, not an unbounded live log.
- During the same signal, inspect a bounded 128 KiB of this diagnostic Chromium child's `/proc/self/maps` to classify the fault instruction's mapping (loader, audit helper, ordinary ELF file, anonymous/pseudomapping, or inaccessible). Return only sanitized metadata; offset and module candidates require release-manifest hash validation. Loader callbacks do not prove which constructor was running.
- Add native synthetic ELF-constructor and program-main INT3 tests of early and late signal stages, mapping classification, event limits and the absence of leaked paths; add unit tests for chronological event redaction and result gating. No ptrace, external executable or browser sandbox modification.

### Hostinger results and interpretation

- Installed beta.104 on Hostinger using the WordPress `update-self` Ability and executed `divi-browser-diagnostics`: Chromium 159 still returns `local_browser_sigtrap` before raster acceptance and `ptrace_denied` remains.
- Instrumented `LD_AUDIT` reported `signal_kind=kernel`, `registered_elves=55`, `loader_milestone=before_program_preinit`, and `fault_map_type=file` with `fault_map_status=not_verified`. The loader event ring ended after registering `libgpg-error.so.0`, `libmd.so.0`, then `activity consistent` at serial 57. Registration order is **not constructor execution order**; neither library is proven to cause the crash.
- Hash-verified isolated tests for gpg-error, gcrypt, GLib, systemd, and D-Bus all pass. Go CSS-subset PNG still works at 390×1588 / 63,162 bytes, and PHP-only Dompdf/GD at 390×800 / 20,869 bytes for native Divi post 231 (0 network requests).
- Next focused diagnostic: distinguish a bundled Chromium executable mapping from an unverified core system DSO without disclosing arbitrary host filenames or raw addresses; map-name matching is not sufficient proof of fault provenance.

## [1.4.0-beta.103] - 2026-12-10

### Added (published 2026-12-10 14:58:47 UTC; Hostinger diagnostics executed)

- Extend GNU `LD_AUDIT` diagnostics with fixed, bounded `MCPAUDIT2` marker containing a safe signal-origin category, registered ELF image count, and last registered packaged library name. This distinguishes no mapped image from a mapped but unverified image without exposing absolute registers, host paths or untrusted ELF offsets.
- Preserve the original sigtrap audit's image hash gate, sandbox restrictions, strict fixed Chromium `--version` command, and private diagnostic-only logging. Never infer that the last registered object is the faulting instruction.
- Include a native constructor INT3 test of the richer marker, and PHP unit tests that suppress unknown module/offset leaks.

### Hostinger results and interpretation

- Installed beta.103 using the official WordPress `update-self` Ability and executed the same on-host browser diagnostics. Unmodified Chromium 159 still ends with `local_browser_sigtrap` before main.
- The instrumented loader's signal handler reported `signal_kind=kernel`, `registered_elves=55`, `capture_source=no_tracked_elf_match`, and `last_registered_elf=libmd.so.0`. These values do not identify the executing instruction or prove a problem inside either libmd or the earlier libgpg-error candidate.
- Chromium is still not a working Hostinger renderer; Go and Dompdf/GD remain operational CSS-subset fallbacks. SIGTRAP origin remains unproven.

## [1.4.0-beta.102] - 2026-12-10

### Added (published 2026-12-10 14:39:25 UTC; Hostinger diagnostics executed)

- Add a second, ptrace-free Chromium SIGTRAP diagnostic: a tiny ELF `LD_AUDIT` module, SHA-256-pinned in the official distribution, registers a signal handler from GNU loader audit callbacks before shared-library constructors run. Launch only one fixed, instrumented Chromium `--version`; production screenshot and PHP environment are untouched.
- The signal handler uses async-signal-safe `write`/`_exit` and pre-recorded GNU `link_map` ELF load ranges to emit a module basename and post-trap ELF virtual address without a raw RIP or any filesystem path. Only release-manifest-verified modules and tightly parsed markers may appear in administrator diagnostics.
- New CI tests intentionally SIGTRAP in an ELF shared-library constructor and verify audited official Chromium `--version` plus hashes. **LD_AUDIT changes loader startup conditions**, so the captured instruction is evidence for an instrumented reproduction, not proof of an identical crash location without instrumentation.

### Hostinger results and interpretation

- Installed beta.102 through the internal WordPress `update-self` Ability; confirmed Chromium 159 still exits with `local_browser_sigtrap` before raster acceptance and `ptrace_denied` remains.
- The SHA-256-verified GNU `LD_AUDIT` module intercepted a signal in the instrumented Chromium startup, yielding `captured_unmapped`. **No verified ELF module or instruction offset was identified.** The original normal-loader trace still last records bundled `libgpg-error.so.0` initialization, which does not demonstrate that its code caused the crash.
- All five independent library constructor probes pass; Go 390×1588 (63,162 bytes) and Dompdf/GD 390×800 (20,869 bytes) continue to generate Divi post 231 CSS-subset PNGs successfully on Hostinger.

## [1.4.0-beta.101] - 2026-12-10

### Added (published 2026-12-10 14:18:55 UTC; Hostinger diagnostics executed)

- Package a build-time-compiled, SHA-256-pinned Linux x86_64 ptrace helper which traces **only its own fresh** Chromium `--version` subprocess, traps SIGTRAP and reports a relative ELF file offset, not a raw RIP or any filesystem paths. Enforce an internal five-second deadline, single child and automatic traced-child cleanup. No host debugger, shell, sandbox bypass, arbitrary PID or network operation.
- Add explicitly enumerable `ptrace_denied` and `captured_unmapped` outcomes when kernel policy or missing trusted mapping prevent source attribution. Never claim that ptrace instrumentation is identical to normal startup behavior.
- Probe `libsystemd.so.0` and `libdbus-1.so.3` constructors independently using the existing hash-verified packaged dlopen helper, alongside gpg-error, gcrypt and GLib. Add strict privacy and fixed INT3 offset tests in CI.
- Preserve the existing Chromium, Go and in-process Dompdf/GD renderer behavior; only administrator-initiated diagnostics launch the ptrace probe.

### Hostinger results and interpretation

- Installed beta.101 through the official WordPress `update-self` Ability; on-host private-loader diagnostics confirm `ptrace_denied` and continued Chromium `local_browser_sigtrap` before raster acceptance.
- Added libsystemd and libdbus isolated constructor probes both `passed` on Hostinger, along with libgpg-error, libgcrypt and GLib. Exact uninstrumented SIGTRAP instruction still unknown.
- The diagnostic-only ptrace helper's integrity was verified. No process policy bypass attempted and no production browser sandbox setting changed.

## [1.4.0-beta.100] - 2026-12-10

### Added (published 2026-12-10 13:31:40 UTC; Hostinger diagnostics executed)

- Add strictly bounded, administrator-only isolated `dlopen` probes for the packaged `libgpg-error.so.0`, `libgcrypt.so.20` and `libglib-2.0.so.0`, using a separately fingerprinted diagnostic executable and the existing private GNU loader/glibc, only after Chromium startup fails.
- Record the static ELF `DT_NEEDED` origin of `libgpg-error.so.0` at official build time and expose only a sanitized direct-requester list and bounded Chromium-to-library dependency chain. Static linkage is normal initialization metadata, **not** a runtime error stack or proof that this library caused SIGTRAP.
- Preserve on-host Chromium sandbox, fixed process arguments, short-lived private diagnostics, and unchanged independent Go/Dompdf renderer behavior.

### Hostinger results and interpretation

- Installed beta.100 through the plugin's `update-self` Ability; confirmed reported installed version and normal bundled executable readiness after browser diagnostics initialized on-host permissions. Chromium's `--version` and direct private-loader invocation continue to exit `local_browser_sigtrap`; no raster preflight is attempted.
- All three fingerprinted isolated constructor probes return `passed` on Hostinger. The static ELF chain is `chrome-headless-shell → libdbus-1.so.3 → libsystemd.so.0 → libgcrypt.so.20 → libgpg-error.so.0`. Thus normal startup linkage to `libgpg-error` is confirmed; the exact full-process crash instruction and cause remain unknown.
- Both browserless Divi test post 231 PNG modes still return success on Hostinger: Go 390×1588 (63,162 bytes), process-free Dompdf/GD 390×800 (20,869 bytes). They are CSS-subset projections, not full frontend screenshots.

## [1.4.0-beta.99] - 2026-12-10

### Added (published 2026-12-10 12:32:37 UTC; tested on Hostinger)

- Narrow Hostinger pre-entrypoint Chromium SIGTRAP analysis by extracting the last GNU shared-library initializer from a private 32KiB LD_DEBUG trace, allowing only manifest-listed SONAMEs in public administrator diagnostics. Independently flag whether the library came from the packaged runtime or the host and verify the included library SHA-256 against its trusted manifest.
- Mark truncated traces and the last observed loader event explicitly; **a last-initialized library is a clue, not definitive proof it caused the crash**. No raw stderr, paths, URLs, credentials or sensitive contents are exposed.
- On Hostinger, this diagnostic reports `libgpg-error.so.0` as the last bundled library initialized before SIGTRAP with SHA-256 verified against the package manifest. This is not a confirmed root cause. Chromium's sandbox and production rendering behavior are unchanged; the working Go and Dompdf/GD offline CSS subset fallback engines remain unchanged.

## [1.4.0-beta.98] - 2026-12-10

### Changed (published 2026-12-10 11:37:52 UTC; Hostinger tested)

- Trial official Chrome for Testing headless-shell **159.0.8154.59** in place of 158.0.8127.107, using a fixed SHA-256 archive pinned after successful independent 157/159 startup tests on Ubuntu 22.04 and 24.04. Existing bundled private GLIBC/ELF-loader packaging, process limits and browser sandbox are unchanged.
- Improve administrator-only browser startup diagnostics: when Chrome crashes after dependency resolution, briefly run a private GNU loader milestone trace and return only fixed enums indicating whether the executable's entrypoint was reached. Do not retain or transmit private trace data, signed draft URLs or filesystem paths.
- Preserve the independent Go and in-process PHP/GD CSS-subset renderers unmodified.

### Acceptance requirements

- GitHub CI, WordPress/Divi/WooCommerce integration and official ZIP must pass before publishing. The Hostinger `SIGTRAP` is **not considered fixed** until a real version probe and inert raster both pass after `update-self`.

## [1.4.0-beta.97] - 2026-12-10

### Fixed (published 2026-12-10 02:43:24 UTC; tested on Hostinger)

- Preserve native Divi Georgia display typography in browserless Go by using browser-recognized Georgia/Times/serif stacks rather than an unavailable DejaVu family, and use Arial/Helvetica/sans-serif for default button text.
- Avoid Dompdf GD dropping the hero headline beyond the first 800px paper page: rasterize a strictly bounded taller PHP-only canvas, crop the requested viewport using GD, retain zero subprocess/network access, and cap PNG image bytes.
- Strengthen responsive font regression tests and ephemeral native Divi GD first-fold render verification.

### Known limitation

- The CSS-subset renderers cannot replace full Divi frontend CSS/JavaScript pixels. Chromium on Hostinger still fails `local_browser_sigtrap`.

## [1.4.0-beta.96] - 2026-12-10

### Added (published 2026-12-10 02:28:00 UTC; tested on Hostinger)

- Add explicit `divi-php-css-preview` and `divi-go-css-preview` Abilities and manual Preview Studio modes, separate from the real `divi-screenshot` Chromium Ability. Each returns a bounded PNG and reports its CSS-subset fidelity without pretending to reproduce the true frontend.
- Integrate locked Dompdf 3.1.6/GD PNG rendering in the PHP process without subprocesses, using a strictly bounded offline HTML/CSS projection of safe native Divi attributes. Preserve PHP/zlib wireframes for hosting without GD or DOM.
- Build a pinned pure-Go HTML/CSS raster executable for official plugin ZIPs and verify its SHA-256 manifest at runtime. Disable external page URLs/assets, require per-post WordPress edit permission, cap process runtime and PNG dimensions.
- Add native Divi 5 regression and ephemeral WordPress integration tests, independent Go/CSS real PNG build smoke tests, restricted-process auditing and host capability disclosures. Third-party renderer images are clearly labelled CSS-subset approximations.

### Known limitations

- Full-browser Chromium on Hostinger still fails `local_browser_sigtrap` as observed on beta95; the new fallback modes are independent but are not actual computed frontend screenshots.
- Go requires executable permissions on the hosting server; Dompdf/GD requires suitable PHP extensions and lacks accurate CSS grid/flex, images and frontend JavaScript. Post-release Hostinger visual QA must precede any stable promotion.

## [1.4.0-beta.95] - 2026-12-09

### Fixed

- Fit native Divi 5 approximate-preview headlines and labels strictly inside their assigned column widths. Word-wrap into at most two lines using the fixed PHP glyph advance, truncate when necessary and set the existing `content_clipped` hint. Single-line buttons and image placeholders no longer overpaint neighboring columns or viewport edges.
- Preserve the native root-level Divi `content`/`button` paths fixed in beta94, PHP-only zlib output, permission checks, Base64 MCP transport and distinct non-browser `visual_fidelity: approximate_only` metadata.
- Add PHPUnit regression tests for the actual mobile long headline, long buttons and unbroken tokens. The bug was observed by visually examining a real Hostinger-generated beta94 PNG, so beta95 requires the same on-host image review after official installation.

### QA status

- Actual browser screenshots still fail with `local_browser_sigtrap` on Hostinger; no remote browser, sandbox bypass or false real-pixel claim.

## [1.4.0-beta.94] - 2026-12-09

### Fixed

- Make the on-host PHP `divi-layout-approximation` read genuine native Divi 5 root attribute groups: `attrs.content.innerContent`, `attrs.content.decoration.bodyFont`, `attrs.button.innerContent` and `attrs.button.decoration`. The first beta93 Hostinger PNG showed section backgrounds and column geometry but incorrect generic `TEXT MODULE` / `BUTTON MODULE` labels because content/button fields were incorrectly sought beneath `module`.
- Retain the verified `attrs.module` sections, backgrounds and row sizing, and preserve the separate structural `divi-wireframe-preview` and unchanged real `divi-screenshot`.
- Add regression tests using the actual top-level Divi data shape, including copy and responsive text-size values rather than checking only the number of rendered module boxes.

### QA status

- Beta93 still returned `local_browser_sigtrap` on Hostinger after successful ELF loader/library/glibc probes. PHP worker diagnostic hints were seccomp mode 0, no-new-privs enabled, and userns unknown. These **do not** identify why the Chromium child traps.
- Real browser screenshot acceptance remains blocked pending actual Hostinger desktop/mobile PNG proof. No remote browser, sandbox bypass or WordPress hosting changes.

## [1.4.0-beta.93] - 2026-12-09

### Added

- Introduce a separate `divi-layout-approximation` MCP read-only Ability, drawing native Divi 5 sections, responsive row/column arrangement, selected plain text, backgrounds and text colors into a PHP/zlib PNG without GD, Imagick, shell processes, CSS engine, JavaScript or network requests.
- Extend WordPress Tools → MCP Preview Studio with a distinctly labelled approximation mode. When Chromium fails, prefer that approximation without hiding the browser error; preserve the original structural wireframe as a separate user-selected mode and never return approximation bytes under `divi-screenshot`.
- Expose limited, read-only host-kernel capability observations in the admin-only Chromium failure diagnostic: current PHP worker seccomp/no-new-privs and kernel user-namespace toggle when readable. Report them only as indicators, **not** a Chromium root-cause determination.
- Add native-attribute phone/desktop layout, exact PNG/Base64 JSON, bounds, no-network and safe diagnostic parser regression tests.

### Acceptance boundary

- Hosting compatibility still varies by architecture, process restrictions, kernel and memory. No remote browser, visitor-side rendering, automatic Chromium sandbox bypass or arbitrary process invocation.
- Real Hostinger Chromium still fails `local_browser_sigtrap` before any real screenshot pixels in beta.92. PHP layout approximation is not pixel-accurate browser QA and never qualifies for stable promotion.

## [1.4.0-beta.92] - 2026-12-09

### Fixed

- Make `divi-wireframe-preview` JSON-safe under the official WordPress MCP Adapter's generic `mcp-adapter/execute-ability` tool. Base64-encode PNG bytes into `image_base64`, set `encoding: base64` and preserve MIME/size plus `visual_fidelity: schematic_only` metadata. The previous nested raw PNG could not be represented in UTF-8 JSON.
- Keep the WordPress Preview Studio AJAX response as a validated direct binary PNG for image display and download. Do not silently substitute the PHP diagram for a browser screenshot.
- Preserve full user/post permissions and use the exact same bounded renderer; no new native binaries, browser restrictions, external services or sandbox changes.

### Tests

- Add lossless PNG/Base64 round-trip and strict JSON encode/decode regression tests for the generic MCP wrapper. The real Hostinger browser still reports `local_browser_sigtrap` after the ELF loader/library/glibc probes pass.

## [1.4.0-beta.91] - 2026-12-09

### Added

- Introduce a fully on-host pure-PHP/zlib native-block-tree PNG wireframe engine, exposed by a distinct permission-gated MCP Ability `divi-wireframe-preview`. This is a clearly marked schematic overview rather than a browser screenshot: no Divi CSS, media, fonts, JavaScript or responsive style fidelity is claimed.
- Add an explicit PHP fallback to Tools → MCP Preview Studio that becomes available when Chromium cannot start. Preserve the Chromium error visibly, label fallback images and downloads separately, and never inject an approximate engine into `ScreenshotEngineInterface`.
- Expand on-host admin diagnostics with fixed private GNU loader dependency listing and matched bundled libc startup probes. No external runtime, shell parameters from callers, private logs, sandbox bypass or host package install.
- Add bounded PNG structural/CRC tests and retain automated WordPress permission/delegation protections.

### QA status

- A real on-host Chromium screenshot is **not yet verified on Hostinger**; `local_browser_sigtrap` currently blocks browser pixels. The wireframe cannot satisfy native-only Awwwards visual screenshot acceptance and does not permit stable promotion.

## [1.4.0-beta.90] - 2026-12-09

### Fixed

- Bypass GitHub's non-semantic release-list order: iterate all eligible releases and choose the highest supported semantic version using PHP `version_compare()`, instead of trusting the first beta returned by the API (which listed beta.10 below beta.2).
- Preserve the existing built-in WordPress/MCP self-updater and stable/latest channel selection. Reject draft releases, mismatched beta flags, unexpected tags, missing official ZIP assets, and cross-repository URLs; never fall back to source archives or branch zips.
- Ship this transitional numbered beta above beta.9 in the old updater's lexical release ordering, so installed beta.9 sites can upgrade without manual ZIP uploads. Includes private GNU loader diagnostics developed in beta.10; no sandbox disabling or external browser dependencies.

### Tests

- Add release-selection coverage for beta.10 after beta.9, beta.90 ahead of lower betas, stable-only channel enforcement, and rejection of forged download URLs. Hostinger real screenshot acceptance remains pending.

## [1.4.0-beta.10] - 2026-12-09

### Added

- When the installed Chromium binary fails even for `--version`, run fixed on-host private GNU loader preflight probes for loader startup, ELF `--verify`, and direct loader-to-Chromium invocation; all use the same verified bundled binaries without a runtime download, external browser or sandbox bypass.
- Return only independently classified stage statuses, a boolean for presence of private stderr, and a conservative failure-scope enum. No raw logs, signed draft URLs, local paths, command arguments, or user content are exposed; the original stable error code is preserved.

### Tests

- Add explicit unit coverage for redaction of probe stderr and skipped stages. Hostinger real image acceptance remains blocked until both the inert raster and actual Divi draft screenshots return validated pixels.

## [1.4.0-beta.9] - 2026-12-09

### Added

- Administrator-only `divi-browser-diagnostics` ability probes the installed Chromium binary with a fixed local `--version` command, then checks real 390×360 PNG rendering of an inert internal data document using the production sandbox unchanged.
- Report distinct startup and raster failure stages with safe error codes, never exposing the generated image, remote requests, user page URLs, local paths, stderr, or browser process arguments. Does not substitute an HTML renderer for real browser pixels.

### Tests

- Assert that the diagnostic entry point accepts no user-supplied arguments and never returns private browser stdout/stderr or executable paths. Live Hostinger screenshot/Awwwards acceptance remains a blocker for stable promotion.

## [1.4.0-beta.8] - 2026-12-09

### Fixed

- When the bundled on-host Chromium exits without a PNG, preserve the Linux process exit code and termination signal reported by PHP process management and classify SIGSYS/seccomp, SIGTRAP, SIGSEGV, SIGILL, SIGABRT, SIGKILL and other signals into safe stable error codes.
- Distinguish Chromium ICU initialization, sandbox restrictions, browser assertions, Linux library failures and process/thread quotas without sending page content to a remote renderer. Unknown failures disclose only a bounded exit code and whether private stderr contained text.
- Protect draft preview URLs, file paths, tokens and raw stderr: all diagnostic output to MCP is a fixed message; temporary browser stdout/stderr are securely cleaned. The plugin never disables Chromium's production sandbox to obtain a screenshot.

### Tests

- Add PHPUnit coverage for all supported POSIX termination signals, exit-code fallback, sensitive token/path redaction, blank or populated stderr and known sandbox/ICU diagnostics.
- The beta is for diagnosing the actual installed Hostinger runtime. It does not declare the real screenshot acceptance gate complete until the native-only Divi Awwwards draft #231 produces verified mobile and desktop PNG output.

## [1.4.0-beta.7] - 2026-12-09

### Added

- The on-host Chrome for Testing executable now contains a **reserved ELF PT_INTERP section** which the plugin binds to its trusted, matching Ubuntu 22.04 private GNU loader once installed. The Linux kernel runs Chromium as the actual executable, preserving ICU data, child-process spawning and `/proc/self/exe`; the PHP/WordPress process continues using its original hosting GLIBC and loader. No `patchelf` or extra hosting setup is required at runtime.
- The trusted GitHub release builder uses `patchelf` to reserve a fixed-length interpreter field and includes matched libc.so.6, libm.so.6, ld-linux-x86-64.so.2, NSS/NSPR/GLib dependencies with SHA-256 manifest and Linux distribution notices. WordPress rewrites only the reserved field for the fixed, trusted browser/crashpad ELF programs and restores their executable bits when necessary; no untrusted binary paths are accepted.
- Additional local browser diagnostics report whether the private loader and GLIBC are present and executable; no secrets, signed draft URLs, or raw Chromium stderr are returned.

### Tests

- GitHub CI binds PT_INTERP in a throwaway staging copy of the bundled browser, then verifies a real 390×720 PNG on Ubuntu 22.04 and in network-disabled Ubuntu 20.04 (system GLIBC 2.31, no host browser dependencies). The release ZIP retains the reserved interpreter field for automatic WordPress binding after installation. CI-only root execution may require --no-sandbox, which the WordPress screenshot engine NEVER uses.
- Actual Hostinger acceptance remains pending until this official beta is installed using its existing update-self Ability and returns real desktop/mobile PNGs for Divi draft 231. If the kernel forbids user namespaces/sandbox, the plugin must fail honestly without external browser fallbacks.

## [1.4.0-beta.6] - 2026-12-09

### Added

- Official GitHub release ZIP now bundles a Linux x86_64 dependency closure for the pinned local Chrome for Testing headless-shell browser, including NSS, NSPR, GLib and other detected native shared libraries; WordPress renders on its OWN hosting server without an external screenshot service or library installation by the user.
- Library packaging runs on a pinned Ubuntu 22.04 builder with GLIBC 2.35 baseline, records per-library SHA-256 checksums and available Debian/Ubuntu licensing notices, and deliberately avoids bundling glibc or the ELF loader. The WordPress plugin supplies LD_LIBRARY_PATH only to the browser child process, never globally.
- Site diagnostics report whether portable runtime libraries are bundled. On failure, return only a validated missing library SONAME (such as libnss3.so), not private filesystem paths, raw stderr, signed draft URLs, or user content.

### Tests

- GitHub CI verifies bundled NSS/GLib dependencies, SHA-256 manifest, no copied glibc, launches Chromium with the isolated runtime, and checks real PNG pixels. PHPUnit covers safe missing-SONAME extraction and private URL redaction.
- After self-updating the connected Hostinger QA site through update-self, separately test real screenshots desktop/mobile for the native-only Awwwards draft. If the kernel prohibits Chromium sandbox/user namespaces or the host GLIBC remains incompatible, explicitly report the restriction; never add --no-sandbox to WordPress runtime.

## [1.4.0-beta.5] - 2026-12-09

### Fixed

- When the bundled on-host Chromium process exits without a PNG, inspect at most 8 KiB of its *private temporary* stderr, classify known startup errors and return a precise machine-readable diagnostic for sandbox/user-namespace restrictions, missing Linux shared libraries, incompatible GLIBC, binary format/permissions, crash-handler failures or process/thread limits.
- Do not leak signed WordPress draft preview URLs, private filesystem paths, error logs, credentials or raw Chromium stderr in any MCP result. Browser operation remains local to WordPress, sandbox enabled, and no external rendering services or end-user browser capture may be used.

### Tests

- Add positive and negative PHPUnit examples for all classifier categories, unknown exit statuses, and sensitive preview-path redaction; keep the disposable WordPress/Divi/WooCommerce and GitHub release gates.
- Hostinger QA remains pending until this official beta is installed using the existing plugin self-updater and successfully produces real desktop and mobile PNG screenshots.

## [1.4.0-beta.4] - 2026-12-09

### Fixed

- Automatically restore trusted bundled Chromium executable permissions when MCP requests a screenshot, not only after an administrator opens WordPress Settings. Prevent first-request `render_engine_unavailable` after WordPress strips executable bits during a normal plugin update.
- Reject symlink substitutions for the bundled screenshot executable. Preserve the on-host-only renderer and keep the browser process sandbox enabled.

### Added

- The read-only `get-status` MCP Ability now returns local browser diagnostics: platform, architecture, process-execution availability, binary present/executable, and a concise failure reason, without filesystem paths or secrets.
- Hostinger QA can distinguish missing binaries, executable-permission problems, and PHP process restrictions without requiring SSH or an external rendering service.

### Tests

- Added local-engine diagnostics regression coverage and checked that a missing bundle is reported without falsely claiming screenshot support.

## [1.4.0-beta.3] - 2026-12-09

### Added

- A real headless Chromium rendering engine runs on the SAME WordPress hosting server through PHP process control. Official GitHub release ZIPs bundle Chrome for Testing headless-shell; no screenshot SaaS, external browser accounts, API tokens, SSH or manual browser installation.
- Tools > MCP Preview Studio displays editable draft previews with desktop/tablet/mobile viewports and an automatic on-host PNG Capture screenshot button; native browser screen sharing was deliberately removed.
- Settings > MCP Bridge shows local browser binary, architecture, process-execution and permission diagnostics, including safe executable-bit repair following WordPress plugin updates.
- Every Divi 5 page-creation release test randomly selects a verified Awwwards winner and attempts an accurate visual reproduction using ONLY real native Divi 5 modules/design controls, with no Code, custom HTML/CSS/JS or shortcode layouts.
- Exact-version changelog validation and Hostinger draft Divi, draft WooCommerce product/cart/checkout, visual preview screenshot acceptance for beta/stable releases.

### Changed

- Removed the earlier Cloudflare Browser Rendering integration and every credential/account setting for external screenshot services.
- Official beta installation uses ONLY the plugin's existing GitHub update-self Ability. Hostinger real-world QA is required AFTER beta installation and BEFORE stable promotion; stable release gates remain strict.
- On-host Chromium currently provides viewport PNGs; JPEG and automatic full-page screenshots explicitly report unsupported. If the host forbids process execution, local sandboxing or required libraries, screenshots fail honestly rather than faking rendered pixels.

### Tests

- Added local-engine URL, process availability, mode restrictions and privacy regression tests.
- CI builds a distribution embedding an official version-pinned Chromium headless shell and checks its executable.
- Hostinger QA is not marked complete until an installed beta actually returns valid desktop/mobile PNG screenshots from the native Divi 5 Awwwards draft.

## [1.4.0-beta.2] - 2026-12-09

### Added

- Weekly heartbeat delivery acknowledgment and bounded retries, plus pseudonymous lifecycle/version-change and aggregated MCP outcome events.
- Admin telemetry diagnostics showing confirmed deliveries, pending events and opt-out queue purging.
- Companion Cloudflare D1 collector support for development events.

## [1.4.0-beta.1] - 2026-12-09

### Added

- WordPress dashboard shows the actual installed beta or stable build independently of the selected update channel.
- Tools > MCP permissions lets each WordPress user inherit their native permissions or restrict MCP delegation to an explicit subset, never exceeding live WordPress privileges.
- Live delegated WordPress user permissions are enforced on MCP Abilities and direct callbacks.

### Tests

- Extended role/delegation and per-user permission policy regression tests.

## [1.3.0] - 2026-12-08

### Added

- Stable-only or latest-including-beta GitHub release channels for WordPress updates and the MCP self-updater; exact expected-version checks.
- Connected site identity and MCP OAuth endpoint in the `get-status` Ability.
- Read-only WooCommerce product list/get Abilities gated by `manage_woocommerce`.
- Ephemeral WordPress/Divi 5/WooCommerce integration checks with SHA256-verified Divi fixtures and WordPress upgrade coverage.

### Fixed

- Discovered native Divi core modules on runtimes that do not register them through PHP.

## [1.2.0] - 2026-08-31

### Added

- Read-only real-pixel `divi-screenshot` Ability with a hosting-supplied `ScreenshotEngineInterface`, signed short-lived draft preview URLs and same-site target validation.
- Strict output image format, dimensions, timeout and byte-limit checks; explicit `render_engine_unavailable` when no browser engine is registered.
- Deterministic production builds through committed `composer.lock`, lock-derived OAuth dependency provenance, dependency auditing and GitHub Dependency Review.

## [1.1.1] - 2026-08-31

### Fixed

- Store generic module-wrapper Divi Custom Attributes in `module.decoration.attributes.<breakpoint>.value.attributes` as native `{name,value,targetElement}` records instead of writing scalar values beneath the non-rendering `module.advanced.attributes` path.
- Merge and remove generic Custom Attribute records by the native `(name,targetElement)` identity while preserving unrelated records.
- Require responsive writes to use an exact runtime-discovered `native_value_paths` entry for the requested breakpoint instead of constructing a persisted path from semantic/runtime hints.
- Require state writes to have an explicit runtime-proven native state path; hover/sticky feature metadata alone no longer authorizes a synthesized write location.

### Security

- Keep class/id on Divi's verified Advanced HTML Attributes adapter, keep event-handler attributes rejected, and fail closed when responsive/state storage is not proven by runtime metadata.

### Changed

- Bumped plugin and WordPress stable release metadata to `1.1.1`.

### Tests

- Added regression coverage for generic Custom Attribute insert, update, targeted unset, preservation of unrelated records, exact responsive mapping requirements, and rejection of feature-only state mappings.

## [1.1.0] - 2026-08-31

### Added

- Generic Divi runtime registry discovery for modules, providers, field components, option groups, breakpoints, states, dynamic-content capability, attribute roots, and layout engines, with schema/feature fingerprints and explicit unknown states.
- Runtime-proven native document validation and mutation abilities for safe native set/unset operations, responsive/state values, semantic module-wrapper Custom Attributes, and module preset assignment when runtime evidence proves the mapping.
- Server-side Divi rendering and lightweight selector inspection with generated classes, IDs, inline CSS, markup warnings, and explicit reporting that browser computed styles remain unavailable.

### Security

- Native writes require editable draft/pending content and a fresh document snapshot token; stale tokens are rejected.
- Arbitrary nested native paths are rejected unless runtime metadata or an explicit Divi adapter contract proves them.
- Event-handler Custom Attributes such as `onclick` are rejected, and complete native mutation batches are validated before persistence.
- Unknown registries, state mappings, preset IDs, and other runtime systems remain unknown instead of being synthesized or hard-coded.

### Changed

- Negotiated runtime descriptor API is now `1.1.0-alpha.1` and reports registry discovery, raw-native writing, state editing, preset application, rendering, and partial inspection capabilities conservatively from the active Divi runtime.
- Bumped plugin, package, and WordPress stable release metadata to `1.1.0`.

### Tests

- Added regression coverage for semantic Custom Attribute class mapping, safe generic HTML attributes, event-handler rejection, runtime-proven responsive breakpoints including non-hardcoded names, hover state mapping, preset assignment, stale/unproven native paths, and render inspection.

## [1.0.0] - 2026-08-30

### Added

- Clean-break Divi runtime/document API with `divi-runtime-describe`, `divi-module-describe`, `divi-document-get`, `divi-document-validate`, and `divi-document-mutate`.
- Normalized Divi document AST with deterministic snapshot-scoped handles, numeric paths retained only as locators, and SHA-256 document tokens for optimistic concurrency.
- Runtime-driven discovery of core and compatible third-party Divi modules without static vendor catalogs.
- Full module parameter introspection plus a narrower mutation-facing parameter set generated only from runtime-proven persisted value mappings.
- Normalization of Divi `desktop`/`tablet`/`phone` value envelopes and runtime capability reporting with explicit `supported`, `unknown`, and `unavailable` states.
- Atomic semantic mutation planning for insert, set, delete, move, duplicate, and runtime-proven responsive operations.
- Machine-readable validation errors identifying the operation, node, property, offending value, and expected contract.

### Security

- Semantic/UI paths remain distinct from persisted native paths; native storage paths are never synthesized mechanically from group lineage and `subName`.
- A parameter is exposed for mutation only when both its persisted path and a validator-compatible value contract are demonstrated by runtime evidence.
- Unknown or opaque value contracts remain introspection-only even when a possible persisted path is observable.
- Mutation rejects stale document tokens, validates the complete batch before persistence, and performs one post-content write only after all operations pass.
- Normal writes remain restricted to editable `draft`, `pending`, and `auto-draft` posts; publishing remains a separate capability.
- Raw-native mutation, unproven state/preset writes, render, and DOM/computed-style inspection remain unavailable rather than falling back to guessed behavior.

### Changed

- Bumped the plugin version from `0.4.0` to `1.0.0` for the clean-break next-major architecture milestone.
- Retained the v0.4.0 Divi abilities as compatibility shims while making the runtime/document model the primary API direction.
- Updated document authoring metadata and public documentation to reflect implemented validate/mutate support without overclaiming unfinished render/inspect/state/preset capabilities.

### Tests

- Added regression coverage for runtime module discovery, third-party namespace handling, snapshot handle stability, normalized document properties, atomic batch semantics, responsive writes, unsupported state/preset mappings, and clean-break ability registration.
- Added live-schema-derived regression fixtures for Text, Button, Section, Column, and Image, including the `forceFullwidth` case where the UI/group path and persisted storage path differ.
- Added a value-contract gate regression proving that a runtime-proven path with an opaque vendor type remains non-authorable.

## [0.4.0] - 2026-08-30

### Added

- Low-level `divi-insert-native-module` MCP authoring for any native `divi/*` module registered by the active Divi 5 runtime.
- Recursive native module trees for verified relationships such as Accordion/Accordion Item, Tabs/Tab, Slider/Slide, Contact Form/Contact Field, Pricing Tables/Pricing Table, and other relationships exposed by the installed runtime.
- Exact runtime-native attribute preservation so module-specific design, responsive, preset, variable, and advanced settings can be authored from live schemas without hard-coded semantic translation.

### Security

- Native module insertion remains restricted to editable draft, pending, or auto-draft content and requires both `edit_post` and `unfiltered_html`.
- Every inserted node must be a registered semantic `divi/*` block, unknown node properties are rejected, and every parent/child relationship is validated before serialization or persistence.

### Changed

- Bumped the plugin version to `0.4.0`.
- Kept the existing constrained `divi-insert-module` ability unchanged for backward-compatible semantic authoring.

### Tests

- Added regression coverage for recursive native module serialization, invalid nested relationships, non-Divi block rejection, unknown node property rejection, and MCP ability registration metadata.

## [0.3.2] - 2026-08-30

### Fixed

- Register the Divi module catalog without an input schema so the WordPress Abilities API treats it as a native parameterless ability.
- Use zero-argument execution and permission callbacks, matching the plugin's established status ability contract.

### Changed

- Bumped the plugin version to `0.3.2`.

### Tests

- Assert that the catalog registration omits `input_schema` and executes without arguments.

## [0.3.1] - 2026-08-30

### Fixed

- Accept the WordPress Abilities API's native `null` input for the parameterless Divi module catalog permission and execution callbacks.

### Changed

- Bumped the plugin version to `0.3.1`.

### Tests

- Added regression coverage that executes the module catalog callback with a null ability input.

## [0.3.0] - 2026-08-30

### Added

- Runtime discovery of registered native Divi modules and detailed per-module schemas, supports, defaults, and nesting constraints.
- Native structural abilities to insert constrained semantic modules and delete, move, reorder, or deep-duplicate inspected modules.
- A block-tree editor that preserves WordPress child serialization slots while rejecting invalid paths, indexes, self-descendant moves, and unsupported parent/child relationships.

### Security

- Structural writes remain restricted to editable draft, pending, or auto-draft content and never accept arbitrary block names.
- Cross-container edits are validated against core Section/Row/Column rules, registered block constraints, and verified Divi nested-module relationships.

### Changed

- Bumped the plugin version to `0.3.0`.

### Tests

- Added regression coverage for structural tree mutations, hierarchy gates, single-node native serialization, ability schemas, and MCP exposure.

## [0.2.2] - 2026-08-30

### Fixed

- Preserve the plugin's original site or multisite network activation state across MCP self-update attempts.
- Use WordPress's bulk update path so a non-browser request does not deliberately leave the plugin inactive.
- Treat an unverified activation restoration as an update failure instead of returning a false success.

### Changed

- Bumped the plugin version to `0.2.2`.

### Tests

- Added regression coverage for site activation, network activation, inactive plugins, activation errors, and false-success prevention.

## [0.2.1] - 2026-08-30

### Fixed

- Reject fallback conversion of Divi content to legacy shortcodes where native Divi 5 authoring is required.
- Release [v0.2.1](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.2.1) was published at 15:02:11 UTC.

## [0.2.0] - 2026-08-30

### Added

- First native Divi 5 layout authoring over MCP, with constrained module-based writes instead of shortcode conversion.
- Release [v0.2.0](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.2.0) was published at 13:57:50 UTC.

## [0.1.9] - 2026-08-30

### Fixed

- Correct RFC 9728 live status and OAuth discovery metadata caching so MCP clients receive consistent protected-resource information.
- Release [v0.1.9](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v0.1.9) was published at 12:25:17 UTC.

## [0.1.8] - 2026-08-30

### Fixed

- Restored ChatGPT's token-exchange path to the upstream OAuth server's native public-client flow by advertising only `token_endpoint_auth_methods_supported: ["none"]`; ChatGPT supports this method through the intersection of its CIMD metadata with the authorization-server metadata.
- Removed the custom `private_key_jwt` verifier from the active OAuth request path so a JWKS fetch or client-assertion validation cannot block an otherwise valid Authorization Code + PKCE exchange.
- Added exact MCP `resource` validation on both `/oauth/authorize` and `/oauth/token`, matching the protected-resource metadata URL that the upstream token issuer already places in the access-token `aud` claim.
- Added regression coverage for public-client metadata and exact protected-resource matching.

### Security

- PKCE S256, exact redirect-URI validation, CIMD self-binding, issuer identification, refresh-token rotation, revocation, WordPress-user binding, and bearer-token audience validation remain in place.
- Resource indicators are now rejected when missing or different from the canonical `/wp-json/mcp/mcp-oauth-server` protected resource.
- The dormant `private_key_jwt` implementation remains in the codebase for review/reference but is neither advertised nor registered in the runtime request path.

### Changed

- Bumped the plugin version to `0.1.8`.

## [0.1.7] - 2026-08-30

### Fixed

- Restored MCP `tools/list` discovery on WordPress 6.9 when the pinned `wordpress/mcp-adapter` 0.6.1 adds its default shared-ability hooks after the one-shot Abilities API registration window has already fired.
- Added an idempotent compatibility layer that ensures `mcp-adapter/discover-abilities`, `mcp-adapter/get-ability-info`, and `mcp-adapter/execute-ability` are registered during `wp_abilities_api_init` before either MCP server is created.
- Preserved existing upstream registrations when present so the compatibility layer can coexist safely with a future upstream timing fix.
- Added regression coverage for the exact shared-tool contract consumed by the OAuth MCP server.

### Changed

- Bumped the plugin version to `0.1.7`.

## [0.1.6] - 2026-08-30

### Added

- Standards-compliant ChatGPT `private_key_jwt` client authentication for `/oauth/token` while retaining public-client authentication with `none`.
- RS256 client-assertion verification against the fixed official ChatGPT JWKS endpoint, with exact `iss`/`sub` client binding, exact token-endpoint audience validation, bounded assertion lifetime, and clock-skew checks.
- RFC 9728 path-inserted protected-resource metadata for the path-based `/wp-json/mcp/mcp-oauth-server` resource.
- Authorization-server metadata advertising `private_key_jwt`, RS256 token-auth signing, and the exact protected MCP resource.
- Cryptographic regression tests using generated 2048-bit RSA fixtures and discovery tests covering path insertion and resource binding.

### Security

- Signed client assertions are verified before the pinned upstream token endpoint can consume a one-time authorization code or rotating refresh token.
- Unverified assertion claims are used only to constrain the request to HTTPS ChatGPT CIMD URLs and select the fixed ChatGPT JWKS; trust is established only after RS256 signature and claim validation.
- JWKS fetching uses WordPress safe HTTP requests, zero redirects, a short timeout, exact-key-id matching, and a one-hour cache with refresh on key rotation.
- RSA signing keys must be at least 2048 bits; algorithms other than RS256 are rejected.
- Public clients without a client assertion continue through the existing `none` flow without weakening PKCE, exact redirect URI validation, token rotation, revocation, or JWT audience/issuer checks.

### Changed

- Bumped the plugin version to `0.1.6`.

## [0.1.5] - 2026-08-30

### Fixed

- ChatGPT OAuth authorization no longer fails with `Unknown OAuth client.` when ChatGPT's Client ID Metadata Document prefers `private_key_jwt` but also advertises the server-supported public-client method `none`.
- Added narrowly scoped ChatGPT CIMD normalization that selects `none` only when the fetched metadata is served from an HTTPS `chatgpt.com` CIMD path, is exactly self-bound to the requested `client_id`, and explicitly includes `none` in `token_endpoint_auth_methods_supported`.
- Added the stable `https://chatgpt.com/oauth/client.json` identifier to the upstream trusted-publisher filter while leaving callback-specific ChatGPT identifiers on the existing validated unverified-client consent path.
- Added regression coverage for stable and callback-specific ChatGPT CIMD URLs, auth-method intersection, self-binding, host/path scoping, and negative cases.

### Security

- The 0.1.5 compatibility layer did not add `private_key_jwt` server support or bypass CIMD validation; the authorization server continued to advertise and accept only public-client token authentication (`none`).
- Existing upstream SSRF/DNS-rebinding protection, exact redirect-URI validation, PKCE S256, client-ID self-binding, token rotation, revocation, and WordPress-user binding remained unchanged.

### Changed

- Bumped the plugin version to `0.1.5`.

## [0.1.4] - 2026-08-30

### Added

- OAuth 2.1 authorization-code support for MCP clients through an additional `/wp-json/mcp/mcp-oauth-server` endpoint.
- PKCE S256, Client ID Metadata Document discovery, bearer access tokens, refresh-token rotation, revocation, and WordPress-user binding through the MCP OAuth layer.
- ChatGPT-oriented authorization-server discovery that advertises `offline_access` while preserving the `mcp` scope.
- CI validation that the tested `wp-media/mcp-oauth` develop dependency resolves to the reviewed revision `d6b1aa1a3b09212719b2a2e3e0979ec5e7010b93`.
- Unit coverage for HTTPS enforcement and OAuth discovery metadata.

### Security

- OAuth endpoints are disabled unless the canonical WordPress Site Address uses HTTPS.
- WordPress Application Password material remains internal to the OAuth session implementation and is never placed in MCP URLs or exposed to clients.
- The existing WordPress-authenticated MCP server remains available; OAuth is additive and does not introduce an unauthenticated MCP transport.
- Authorization-server discovery requires PKCE S256 and public-client token authentication (`none`) and exposes refresh/revocation metadata without client secrets.

### Changed

- Bumped the plugin version to `0.1.4`.
- Kept the official `wordpress/mcp-adapter` runtime at 0.6.1 while explicitly validating source compatibility with the OAuth transport integration.

## [0.1.3] - 2026-08-29

### Added

- Read-only `divi5-woocommerce-mcp/get-update-status` Ability that forces a fresh stable GitHub release check for this plugin.
- Permission-gated `divi5-woocommerce-mcp/update-self` Ability for updating only this plugin.
- Structured update results with current, available, target, installed, success, and sanitized error fields.
- Audit events for update checks and self-update outcomes.
- Unit coverage for expected-version compare-and-swap, prerelease/downgrade rejection, plugin target isolation, and exact release asset enforcement.

### Security

- Self-update accepts no plugin path, package URL, source repository, or arbitrary installer input from MCP clients.
- Installation requires the WordPress `update_plugins` capability and an `expected_version` that exactly matches the freshly detected release.
- Candidate validation rejects prerelease versions, downgrades, other plugin basenames, and packages whose filename is not exactly `mcp-bridge-for-divi-woocommerce.zip`.

### Changed

- Bumped the plugin version to `0.1.3`.

## [0.1.2] — development milestone (included in v0.1.3; not separately published)

### Added

- Separate Settings > MCP Bridge controls for usage telemetry and automatic error reporting.
- Random local installation identifier used only for telemetry pseudonymization.
- Delayed first heartbeat and approximately weekly one-shot heartbeat scheduling with bounded jitter.
- Non-blocking telemetry HTTP client with short timeout, zero redirects, and strict per-endpoint payload allowlists.
- Client-side redaction for URLs, email addresses, absolute paths, query fragments, and common secret/token patterns.
- Automatic fatal-error reporting restricted to errors originating inside this plugin, with plugin-relative stack information only.
- WordPress privacy-policy helper disclosure for the current telemetry behavior.
- Unit coverage for opt-out behavior, payload minimization, installation identity generation, sanitization, plugin-file ownership, and scheduling bounds.

### Changed

- Bumped the plugin version to `0.1.2`.
- For the temporary pre-WordPress.org GitHub distribution, usage telemetry and automatic error reporting are enabled by default with independent administrator opt-out controls.
- Documented the mandatory migration of both telemetry controls to disabled-by-default explicit opt-in before WordPress.org submission.

## [0.1.1] — development milestone (included in v0.1.3; not separately published)

### Added

- Temporary GitHub Releases update channel for pre-WordPress.org distribution.
- Administrator setting under Settings > MCP Bridge to disable GitHub update checks.
- `Update URI` plugin header for the external distribution channel.
- Unit coverage for update-setting normalization.

### Changed

- Updated `wordpress/mcp-adapter` dependency from `^0.5.0` to `^0.6.1`.
- Added `yahnis-elsts/plugin-update-checker:^5.7`.
- Restricted update discovery to stable GitHub Releases only, with no tag or branch fallback.
- Required the exact production asset `mcp-bridge-for-divi-woocommerce.zip`; source-archive fallback is disabled.
- GitHub update checks are enabled by default; GitHub prereleases are not offered as updates.
- Plugin Check continues to run repository/general/security checks while temporarily excluding only the external updater check.
- WordPress.org deployment now hard-fails until the GitHub updater, external Update URI, and updater dependency have been removed.

## [0.1.0] — development milestone (included in v0.1.3; not separately published)

### Added

- Initial WordPress plugin bootstrap.
- WordPress 6.9+ Abilities API integration.
- Official WordPress MCP Adapter Composer dependency.
- Jetpack Autoloader dependency.
- Runtime Divi and WooCommerce detection.
- Read-only integration status Ability.
- SemVer consistency check.
- CI, Plugin Check, distributable ZIP build, and guarded WordPress.org deployment workflow.
- GPL-2.0-or-later licensing and project governance documentation.
