# Asynchronous QEMU/Chromium screenshots relative to MCP

**Status (14 December 2026):** Hostinger beta.136 independently proved a detached three-second worker survives its initiating MCP request (start returned in 2,277 ms; second MCP request returned completed; one-shot cleanup verified). **This does not prove a detached PHP CLI/WordPress worker or a screenshot job.** Guest-only CDP capture is separately under CI experimentation.

## Why QEMU alone cannot simply be detached

The current synchronous divi-screenshot invokes ScreenshotRenderer::render() and QemuScreenshotEngine::render_with_relay(). The same WordPress PHP process owns both QEMU and QemuSameOriginRelay::poll_serial(), which must remain alive to serve the guest HTML/CSS/JS over private virtio-serial. Detaching QEMU without its PHP relay would starve Chromium. The Hostinger beta.135 genuine page captures still hit guest Chrome watchdog rc137 without a PNG, independently of any MCP client timeout.

## Phase 0 — prove detached process survival after the MCP response

The separate admin-only Ability pair in this branch provides:

- divi-qemu-async-preflight-start: returns a fresh unpredictable 128-bit ID after launching a fixed three-second inert sleep child. It never uses page data, a user-supplied command, QEMU, WordPress HTML or the network.
- divi-qemu-async-preflight-status: checks only this ID and current administrator rights, returning pending, completed or a fixed failure. A private mode-0700 directory contains only an inert marker; no paths, process IDs, secrets, URLs or raw output are returned.
- A two-process PHP test verifies that the launching PHP process exits before the child finishes. The same test passed on actual Hostinger beta.136 with separate authenticated MCP calls; it still does not prove PHP CLI or QEMU worker persistence.
- The Hostinger beta.136 `start → status` succeeded with an independent response, establishing that its supervisor permits the fixed inert detached child. Longer-lived PHP CLI and WordPress bootstrapping remain unproven.

This preflight does not prove PHP CLI availability, long-lived WordPress bootstrapping, QEMU viability or release acceptance. Those must be verified separately before actual async screenshots. WP-Cron is NOT a dependable sole executor on shared hosting, particularly when loopback calls fail.

## Phase 1 — actual screenshot-job API (not implemented by this preflight)

1. **Start** — divi-screenshot-start(post_id,width,height,full_page=false,format=png) checks delegated edit_post permission and current viewport limits, records an opaque ID plus owner/post ID/revision/viewport metadata in local private storage. Return quickly. Never persist signed preview URLs or cookies.
2. **Worker** — a verified detached bounded PHP CLI process bootstraps the same WordPress install, restores the initiating user only after verifying the stored job, rechecks permissions, and executes the current ScreenshotRenderer::render *inside the worker*. PHP must keep polling the private QEMU serial relay. Create the draft preview HMAC just-in-time on the worker, not when queued.
3. **Status** — divi-screenshot-status(job_id) returns queued, running, completed, failed or expired, with only bounded sanitized diagnostics. Never return HTML, page URLs, local paths, stderr, headers or secrets.
4. **Result** — divi-screenshot-result(job_id) rechecks current user and edit_post rights and document revision, then returns already-validated PNG bytes in JSON-safe Base64. Do not silently give pixels for a modified document. No public image URL or WordPress Media attachment.
5. **Cleanup** — per-job private non-web directory (0700/0600), atomic writes, strict PNG size cap, 10–15 minute TTL, one active browser job per user/site, global capacity limit, bounded lock expiry and status-triggered cleanup independent of WP-Cron.

## Required gates

- CI: separate-process lifecycle proof, owner isolation, capability revocation, expired/aborted jobs, document hash changes, corrupted output, race-free lock acquisition, size limits and zero HTML/URLs in telemetry.
- Hostinger: preflight start/status across separate MCP calls; then independent PHP CLI worker bootstrap proof; then synthetic async QEMU CSS/JS pixel PNG; then actual private Divi draft #231 and WooCommerce Shop #211 390x360 screenshots inspected pixel by pixel.
- Async MCP addresses the transport deadline, **not** guest Chromium rc137. Continue the bounded request timing diagnosis from PR #208 and retain guest 110s and host 135s deadlines until supported by measurements. Candidate CDP path issues a guest-local `Page.captureScreenshot` without relying on Chromium's `--screenshot` page-load/virtual-time completion. The default CLI path stays available when kernel `mcp_cdp=1` is absent, and no guest-to-host network access is added.
- Do not silently replace the existing divi-screenshot ability, change sandbox/network, publish drafts or use a remote browser.
