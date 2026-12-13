# Guest-local CDP screenshot experiment

**Status (14 December 2026):** experimental branch. Do not equate synthetic CI output with actual Hostinger page acceptance.

The existing Chrome Headless Shell `--screenshot` capture waits on a page's loading / virtual-time budget. Hostinger real Divi draft #231 and WooCommerce Shop #211 received real authorized page HTML/CSS/JS through the private virtio-serial relay but Chromium hit its guest watchdog (`rc137`) with no PNG.

This experiment adds a small statically linked C client inside the **same isolated microVM guest**, speaking Chrome DevTools Protocol over **guest loopback 127.0.0.1:9222 only**. Chromium is started as the existing unprivileged user; it opens `about:blank`, and the CDP client explicitly invokes `Emulation.setDeviceMetricsOverride`, `Page.navigate` to the **fixed guest-local URL** `http://10.0.2.100:8080/`, then `Page.captureScreenshot` after a bounded render interval, without waiting for load events. The guest NIC remains absent. All actual page requests still pass through the exact existing PHP origin allowlist, short-lived signed draft token, request/byte budget, and private virtio-serial protocol. No host CDP port, remote browser, cookies or arbitrary navigation inputs are added.

When the trusted kernel command line includes `mcp_cdp=1`, the guest uses this bounded client to write a private PNG, validated by signature, IHDR dimensions and 25MiB cap before transmitting the same signed PNG result as before. Without the flag, the old Chromium screenshot path remains unchanged. Browser subprocess and client have a hard 105-second guest timeout; QEMU keeps its 135-second host cap.

CI must compile the client with `-static -Wall -Wextra -Werror`, boot stock Chromium159 inside QEMU, serve a >300KiB WordPress-like page with external CSS and JavaScript via the existing PHP guest-serial relay, and assert **actual green pixels** in the generated PNG using a standard-library PNG decoder. Do not publish or install a candidate until all checks pass. After that, test authentic 390×360 Divi draft #231 and Shop #211 on Hostinger. A green synthetic fixture is necessary but not sufficient for real-page visual fidelity.

This is *not* an asynchronous PHP job implementation. The independent detached process probe passed on Hostinger beta.136; a full PHP CLI bootstrap and owner-bound screenshot job start/status/result path remain outstanding.
