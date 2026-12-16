=== MCP Bridge for Divi 5 and WooCommerce ===
Contributors: TODO-wordpress-org-username
Tags: mcp, divi, woocommerce, ai, automation
Requires at least: 6.9
Tested up to: 7.2
Stable tag: 1.4.0-beta.164
Requires PHP: 7.4
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Secure MCP access for WordPress with runtime-driven Divi 5 authoring, OAuth, reproducible dependencies, server-side render inspection, and optional real-pixel screenshots.

== Description ==

MCP Bridge for Divi 5 and WooCommerce is a WordPress plugin that exposes carefully permission-gated WordPress, Divi 5 and WooCommerce capabilities to authorized MCP clients. It uses the WordPress Abilities API and official WordPress MCP Adapter.

* Divi 5: discover modules and registries from the active runtime, read normalized document snapshots, validate complete change batches, modify native layouts and inspect server-rendered HTML. Normal content writes are restricted to draft, pending and auto-draft posts.
* WooCommerce: read-only list/get product catalog Abilities, available to users with the required WooCommerce capability. Orders, customer records and WooCommerce write actions are not currently exposed.
* WordPress access: OAuth authorization binds actions to the authenticated WordPress user. Live WordPress capabilities are rechecked on every call; Tools > MCP permissions lets each user inherit or further restrict those capabilities. There is no separate per-client OAuth permission profile or additional approval gate per action.
* Updates: Settings > MCP Bridge selects stable-only or latest-including-beta GitHub Releases. The built-in updater and permission-gated update-self Ability accept only this plugin's official versioned ZIP and require the exact expected version. Since 1.4.0-beta.90, candidate selection uses semantic version comparison rather than alphabetic GitHub release ordering.
* Telemetry: optional, pseudonymous weekly heartbeat and bounded lifecycle/diagnostic events, with acknowledgment, retry limits, settings and opt-out. The event collector is separate from the local browser; it is not a screenshot or rendering service.

The direct/native Chromium executable remains retired after reproducible SIGTRAP on Hostinger. Chromium 159 runs inside the local QEMU microvm. Beta.122 introduced a permission-checked WordPress same-origin relay for real PNG viewport screenshots (`full_page=false`, `format=png`). CI proved full PHP-to-QEMU-to-PNG pixels; the actual beta.122 Hostinger tests on one Divi draft and one published WooCommerce page both returned `qemu_capture_guest_failed`, while the fixed offline QEMU Chromium/PNG/JavaScript probe still passed. Beta.123 was installed on Hostinger: both real page captures still fail with zero relay requests, and two repeated synthetic probes timed out. The beta.124 candidate adds private browser error classification, guest route validation, and an isolated failure-only HTTP connectivity probe, without relaxing the relay network boundary. External domains and JPEG capture remain unsupported. Beta.142 adds bounded full-page PNG via the real Chromium/QEMU CDP engine. Beta.143 separates that verified QEMU/Chromium runtime from the WordPress ZIP, uses a digest-pinned 175 MB GitHub release module installed automatically in private storage, and reserves ordinary code-only updates for packages below 30 MB. Hostinger beta.143 completed the private module installation and passed the offline Chromium/JavaScript proof; actual live-page CDP captures still time out. Beta.144 adds private asynchronous PNG jobs with bounded result retrieval, installer improvements and scoped Divi validation. Beta.144 was installed and tested on Hostinger: the persistent runtime and asynchronous jobs passed, but three real-page captures still failed at CDP capture ACK and both current-token dry-runs still failed. Beta.145 adds a verified small guest capture overlay with a 45-second capture ACK experiment and speed-oriented PNG encoding. Beta.145 installed on Hostinger with the verified overlay, but the live capture stalled and its lock remained busy. Beta.146 adds signed worker checkpoints and an independent parent-bound QEMU watchdog; actual live acceptance remains mandatory. Go/PHP previews remain independently labelled approximations.

Screenshots are derived only from a WordPress post_id. The plugin checks same-site targets, uses time-limited HMAC authorization for non-published previews and validates image bytes and dimensions whenever a compatible real screenshot backend is installed. MCP callers cannot provide arbitrary page URLs.

The OAuth MCP endpoint is /wp-json/mcp/mcp-oauth-server on an HTTPS-configured WordPress site. Authorization Code with PKCE S256, user-bound tokens, refresh rotation, revocation and protected-resource discovery are supported. Never place passwords, bearer tokens or authorization codes in the endpoint URL.

Requires WordPress 6.9+ and PHP 7.4+. Divi 5 and WooCommerce are detected at runtime and are not bundled. Arbitrary SQL/PHP execution, unrestricted filesystem writes and publishing are not exposed.

Published plugin history is listed below, newest first by actual publication time. The complete dated inventory of all 103 GitHub plugin releases and full change details are available at https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/blob/main/docs/release-history.md and in CHANGELOG.md. The Divi CI fixture release is not a version of this plugin.

== MCP Abilities ==

The plugin exposes bridge abilities through the WordPress MCP Adapter gateway, including:

* `divi5-woocommerce-mcp/get-status` - connected site URL/host and MCP endpoint, plugin version, Divi, native authoring, and WooCommerce status.
* `divi5-woocommerce-mcp/get-access-profile` - read-only inventory of the currently authorized WordPress user's actual capabilities, refreshed on each call.
* `divi5-woocommerce-mcp/woocommerce-list-products` - bounded, read-only WooCommerce product catalog query (requires `manage_woocommerce`).
* `divi5-woocommerce-mcp/woocommerce-get-product` - read one WooCommerce product's SKU, price, currency and inventory by ID (requires `manage_woocommerce`).
* `divi5-woocommerce-mcp/get-update-status` - fresh GitHub release check using selected stable or latest-including-beta channel.
* `divi5-woocommerce-mcp/update-self` - permission-gated update of only this plugin to an exact discovered version allowed by the selected channel.
* `divi5-woocommerce-mcp/divi-runtime-describe` - describe the clean-break API, active runtime, providers, fingerprints, and capability states.
* `divi5-woocommerce-mcp/divi-runtime-list-registries` - list runtime-derived registries and support/unknown evidence.
* `divi5-woocommerce-mcp/divi-runtime-describe-registry` - inspect one discovered runtime registry.
* `divi5-woocommerce-mcp/divi-module-describe` - inspect one runtime-discovered module and its normalized parameter graph.
* `divi5-woocommerce-mcp/divi-document-get` - read a normalized Divi document snapshot and exact SHA-256 `document_token`.
* `divi5-woocommerce-mcp/divi-document-validate` - dry-run an atomic semantic mutation batch.
* `divi5-woocommerce-mcp/divi-document-mutate` - persist a validated semantic batch to editable draft/pending content.
* `divi5-woocommerce-mcp/divi-document-native-validate` - dry-run runtime-proven native set/unset, responsive/state, preset, and Custom Attribute operations.
* `divi5-woocommerce-mcp/divi-document-native-mutate` - persist the same native operations after complete validation.
* `divi5-woocommerce-mcp/divi-render` - server-side render and inspect HTML metadata, classes, IDs, inline CSS, warnings, and basic selectors.
* `divi5-woocommerce-mcp/divi-screenshot` - genuine Chromium PNG viewport screenshots through an authenticated same-origin on-host QEMU relay (`full_page=false`, `format=png`) when the packaged backend is available; real Divi acceptance on Hostinger is still pending.
* `divi5-woocommerce-mcp/divi-wireframe-preview` - return a JSON-safe Base64 PNG diagram of native block hierarchy with explicit structural-only metadata using PHP/zlib; NOT a real CSS/JS frontend screenshot.
* `divi5-woocommerce-mcp/divi-layout-approximation` - return a separately labelled Base64 PNG approximate arrangement of native Divi sections, rows, columns, selected text and colors; never claim CSS/JS or real browser screenshot fidelity.
* `divi5-woocommerce-mcp/divi-go-css-preview` - optional bundled Go CSS-subset PNG on this WordPress host, not a browser screenshot.
* `divi5-woocommerce-mcp/divi-php-css-preview` - Dompdf/GD CSS-subset PNG using only PHP, not a browser screenshot.

The older v0.4 layout/module abilities remain available as compatibility shims. New integrations should prefer the clean-break runtime/document API.

== Installation ==

1. Install a production ZIP built from a tagged GitHub release.
2. Activate the plugin.
3. Confirm WordPress 6.9 or newer is running.
4. Confirm the WordPress Site Address uses HTTPS before configuring OAuth MCP clients.
5. Install and activate Divi 5 to use Divi runtime/authoring abilities.
6. WooCommerce is optional.
7. Connect the MCP client to `/wp-json/mcp/mcp-oauth-server` and use OAuth authentication.

The GitHub source checkout requires Composer and is not itself the production package.

== Frequently Asked Questions ==

= What is the primary Divi authoring API? =

Use the clean-break runtime/document abilities plus the generic runtime bridge: runtime/registry discovery, module describe, document get, semantic/native validate and mutate, and `divi-render`. `divi-runtime-describe` negotiates capability status from the active runtime. The older path-oriented abilities remain compatibility shims.

= What happens if the bundled on-host Chromium cannot start? =

Use the separately labelled CSS-subset renderers: `divi-go-css-preview` (bundled on-host Go executable when the host permits local processes), or `divi-php-css-preview` (Dompdf/GD with PHP DOM/GD, without spawning a child process). Both return PNGs derived from native Divi attributes, not real frontend CSS/JavaScript pixels. For a structural-only mode without GD or a browser, `divi-wireframe-preview` and `divi-layout-approximation` use PHP/zlib. The Preview Studio offers these options independently; `divi-screenshot` NEVER silently substitutes an approximation. Real Hostinger beta.109 tests generated Go 390x1588 and PHP/GD 390x800 PNGs on an editable Divi QA draft. A true browser screenshot has not yet passed on Hostinger.

= Does divi-screenshot always work? =

Only when the bundled on-host Chromium QEMU backend starts and the requested page belongs to the authenticated WordPress site. Since beta.122 the backend accepts real PNG **viewport** screenshots only (`full_page=false`), not full-page/JPEG or external sites. The trusted PHP relay fetches only the authorized frontend document and allowlisted first-party CSS, JS, images and fonts; an ephemeral helper secret protects the local connection. CI proves real JS pixel output, but actual Divi/Hostinger page validation remains pending. CSS-subset fallbacks remain separate.

= Does the plugin bundle a browser or send pages to a screenshot SaaS? =

QEMU-only packages contain verified Chromium 159 inside a local virtual machine, with a bundled QEMU executable and guest disk. The browser does not run natively on the WordPress host. Since beta.122 its real-page renderer uses a local, nonce-authenticated PHP relay for same-origin static resources only; no external screenshot service or visitor's browser is required. The separate administrator-only offline fixture probe remains available.

= Can divi-screenshot capture draft/private content? =

For non-published content the plugin creates the normal WordPress preview target plus short-lived HMAC authorization tied to the exact post, current MCP user, target, and expiry. The user must still have `edit_post` permission. The temporary authorization target is not returned as the public `page_url` result.

= Does divi-render provide browser computed styles? =

No. `divi-render` is server-side WordPress/Divi rendering. Browser layout, computed CSS cascades, dimensions, and interactive state execution require a real visual renderer or other browser-capable integration.

= Does raw-native write mean arbitrary Divi JSON can be written? =

No. Top-level attributes must exist in the registered WordPress block schema. Nested locations must be proven by runtime metadata or a narrowly defined Divi adapter contract. Writes require a current document token and editable draft/pending content.

= How are Composer dependencies protected from silent changes? =

`composer.lock` is committed and authoritative. CI and releases use `composer install`. The Dependency Integrity job validates the lock, installs it, verifies OAuth provenance/reference, runs `composer audit --locked`, and confirms installation did not modify the lock. Pull requests also run GitHub Dependency Review for high-severity dependency changes.

= Which MCP endpoint should OAuth clients use? =

Use `/wp-json/mcp/mcp-oauth-server` on the HTTPS WordPress site. Do not place WordPress usernames, Application Passwords, bearer tokens, refresh tokens, or authorization codes into the MCP server URL.

= Can these abilities overwrite a published page directly? =

No. Divi editing is restricted to draft, pending, or auto-draft content. Publishing remains a separate controlled action.

= Is this a complete Visual Builder replacement? =

No. Current beta versions retain conservative draft-first runtime authoring and optional visual verification, but complete Design Variables/relative-color CRUD, authoritative global state/preset/provider registries, Theme Builder/global systems, publishing workflows, and browser computed-style inspection remain future or runtime-dependent work.

== Screenshots ==

Since beta.122, `divi-screenshot` can request a genuine Chromium PNG of one 240–4096-pixel-wide WordPress/Divi viewport when the on-host QEMU package and authenticated relay are operational. Use `full_page=true` with `format=png` to request a bounded full-document Chromium PNG at the original width starting in beta.142; JPEG and unlimited-height output remain unavailable. The exact PHP relay-to-Chromium-to-PNG path passed synthetic CI with external first-party CSS and JavaScript, including pixel verification. Real Hostinger draft-page acceptance has not passed in beta.122; the next candidate adds only privacy-safe diagnostics to isolate the failed host capture stage. Go/PHP previews remain separately labelled approximations.

== Changelog ==

= 1.4.0-beta.164 =
* Allow public cross-origin CDN styles, scripts and dynamic GET resources for external screenshots through guest-only CDP interception and the DNS-pinned HTTPS relay. Remove external resource extension, query and MIME allowlists while retaining internal WordPress restrictions.
* Preserve isolated guest networking, public IP/TLS verification, bounded transfers, no cookies or forwarded authentication, and actual document readiness/PNG acceptance. Exercise CDN stylesheet, extensionless script and dynamic JSON GET in the real Chromium pixel fixture.
* Recover missing telemetry delivery schedules from persisted queues without bypassing retry deadlines and preserve successful heartbeat acknowledgements until usage telemetry is disabled. Mandatory live Hostinger CDN screenshot QA pending.

= 1.4.0-beta.163 =
* Published: 2026-12-16 12:33:57 UTC. Official 23,172,611-byte ZIP installed on Hostinger; internal PNG and external Monument failure both recorded in Cloudflare D1.
* Observe external CDP network events using bounded counters for cross-origin requests, HTTP failures and failed resource categories; keep the existing isolated network and screenshot readiness policy.
* Queue privacy-filtered terminal capture diagnostics and runtime installation phase/error transitions using acknowledged telemetry delivery, including abandoned screenshot workers at cleanup or replacement.
* Extend the Cloudflare event collector with an additive diagnostic JSON field, strict schema validation and preserved legacy event compatibility; verify consent, queue delivery and redaction. Live success and failure diagnostic delivery verified in Cloudflare D1.

= 1.4.0-beta.162 =
* Published: 2026-12-16 11:29:38 UTC. Official 23,160,548-byte ZIP installed on Hostinger; Example.com PNG and readiness passed, Monument blank frame rejected; runtime and screenshot history retained.
* Wait up to 48 seconds for external document readiness after the initial navigation drain; require main-document load and contentful paint before accepting external PNGs.
* Expose bounded relay counters while retaining existing host watchdog and DNS/TLS/SSRF isolation.
* Add real Chromium slow-resource pixel and empty-frame rejection fixtures; live Monument capture remains unresolved.

= 1.4.0-beta.161 =
* Published: 2026-12-16 02:33:31 UTC. Official 23,160,131-byte ZIP installed on Hostinger; workflow guide, simple external viewport and internal mobile full-page verified. Monument external screenshot fidelity not accepted.
* Retain the latest ten private PNG results with shared screenshot history, and require bounded full-page readiness.
* Add advisory workflow guidance for native authoring, validation, visual QA and version restoration.
* Add administrator-only public HTTPS homepage screenshot ability without manual domain authorization, with public IPv4 DNS pinning, no redirects or cookies, and named bounded PNG presets. External results share local screenshot history.

= 1.4.0-beta.160 =
* Published: 2026-12-16 00:30:14 UTC. Official 23,149,573-byte ZIP installed on Hostinger; both named screen presets succeeded, incomplete mobile full-page not accepted.
* Add mobile_screen (390x844), laptop_screen (1366x768), mobile_full_page and laptop_full_page with matching widths and a 6000px capture cap; custom keeps existing engine safety limits.
* Optional anchor accepts a local HTML ID, positions the element and fails explicitly when missing. Anchored full-page capture starts from its scrolled viewport. Return anchor_applied and full_page_truncated.

= 1.4.0-beta.159 =
* Published: 2026-12-15 22:50:06 UTC. Official 23,144,374-byte ZIP installed on Hostinger; actual 390x360 PNGs verified with JavaScript enabled and disabled.
* Correct guest HTTP proxy header draining and require exact responses and graceful TCP closure; reject oversized or incomplete headers.
* Install the verified replacement only through the ephemeral v8 overlay, retaining the persistent Chromium archive and capture safety gates.

= 1.4.0-beta.158 =
* Published: 2026-12-15 22:07:01 UTC. Official 22,774,258-byte ZIP installed on Hostinger; first live CSS-only boot succeeded, but PNG absent. Compact validation verified on a native Divi draft.
* Use QEMU instruction-counted virtual time under host CPU contention; retain watchdog, deadline and unchanged Chromium runtime.
* Require real CSS-only, JavaScript and full-page PNG verification under contention.
* Add optional include_blocks=false to native and semantic read-only validation; default response and planner unchanged.

= 1.4.0-beta.157 =
* Published: 2026-12-15 20:45:19 UTC. Official 22,773,289-byte ZIP installed on Hostinger; three live captures lacked observed paint and PNG.
* Explicit BeginFrame temporarily changes viewport height by one pixel and restores requested dimensions before capture; resize events may occur.
* Report bounded document commit, load and main-frame paint evidence without private URLs or event bodies; retain existing PNG gates and immutable runtime.

= 1.4.0-beta.156 =
* Published: 2026-12-15 20:00:32 UTC. Official 22,771,397-byte ZIP installed on Hostinger; CSS-only and JavaScript BeginFrame returned six responses without screenshot data.
* Request PNG readback on the first BeginFrame, retain a prior valid frame only when no newer damage is reported, and clean up on failure.
* Keep the same bounded six requests, existing PNG and document gates, and unchanged persistent Chromium runtime. Live compositor issue remains unresolved.

= 1.4.0-beta.155 =
* Published: 2026-12-15 18:00:39 UTC. Official 22,771,281-byte ZIP installed on Hostinger; deferred preview authorization verified beyond 60s, compositor still failed on draft and published pages.
* Add earlier kernel checkpoints and preserve root-document diagnostics; test two isolated compositor command variants.
* Sign private preview URLs only when the relay requests the document; keep the original 60-second lifetime, target and permission checks.
* Keep existing runtime, security boundaries and PNG acceptance; live authorization succeeded, graphic capture remains unresolved.

= 1.4.0-beta.154 =
* Published: 2026-12-15 16:57:33 UTC. Official 22,769,389-byte ZIP installed on Hostinger; CLI admission and boot recovery verified, screenshot fidelity remains blocked.
* Recover a stalled early QEMU boot once, after verified child reap, within the shared capture deadline.
* Retain initramfs mount checkpoints and authenticate local WordPress context independently of web/CLI URL differences.
* Six negative admission tests and real-pixel recovery research passed; live acceptance pending.

= 1.4.0-beta.153 =
* Published: 2026-12-15 15:55:18 UTC. Official 22,766,583-byte ZIP installed on Hostinger; web-site identity mismatch and early boot stall observed.
* Bound explicit frame readback retries; distinguish absent and invalid PNG data; retain boot checkpoints.
* Reconstruct validated home hostname and port in local CLI; report site mismatch while preserving HMAC and authorization.
* Real-pixel and disposable WordPress tests passed; live acceptance pending.

= 1.4.0-beta.152 =
* Published: 2026-12-15 15:01:19 UTC. Official 22,764,862-byte ZIP installed on Hostinger; local worker still rejected at directory admission.
* Preserve server-derived HTTPS context in detached PHP worker bootstrap and classify early admission failures without exposing sensitive data.
* Keep all signed state and authorization checks. Actual WordPress HTTPS/CLI mismatch and correction verified; live acceptance pending.

= 1.4.0-beta.151 =
* Published: 2026-12-15 14:10:53 UTC. Official 22,764,358-byte ZIP installed on Hostinger; BeginFrame live capture pending.
* Add optional explicit BeginFrame viewport capture with real frame ACK and PNG evidence.
* Keep ordinary launcher flags, full-page Surface, and immutable Chromium runtime unchanged. Mandatory live acceptance pending.

= 1.4.0-beta.150 =
* Published: 2026-12-15 13:34:22 UTC. Official 22,393,087-byte ZIP; live acceptance pending.
* Add fixed, bounded guest memory and browser health evidence plus private shell/PHP/WordPress/worker bootstrap milestones.
* Keep all capture methods and immutable Chromium runtime unchanged; mandatory live acceptance pending.

= 1.4.0-beta.149 =
* Published: 2026-12-15 11:50:15 UTC. 22,353,343-byte ZIP installed on Hostinger. Real View capture timed out; local-only worker never entered. Disposable real Divi HTTP pixel tests passed.
* Select auto, surface, view or screencast per viewport request with verified actual path. Full page remains surface.
* Separate screencast ACK, frame and valid PNG diagnostics. Permit local-only asynchronous dispatch; preserve fixed WordPress DB environment keys. Live acceptance pending.

= 1.4.0-beta.148 =
* Published: 2026-12-15 11:06:50 UTC. 22,351,019 bytes. Installed on Hostinger after retry; two real viewport screencasts timed out with complete resource relay and released locks.
* Use actual Chromium screencast PNG frames for viewport captures and retain the existing full-page surface capture path. Verify the selected guest capture path and shared-memory mount.
* Add explicit owner-authorized recovery of a missing cron event and one bounded local PHP CLI dispatch of the same signed job, retaining permissions and duplicate-render protection. Hostinger acceptance pending.

= 1.4.0-beta.147 =
* Published: 2026-12-15 10:10:38 UTC. Official 22,347,959-byte ZIP installed via MCP first try. Correct guest shared memory verified during real capture; CDP ACK timeout persisted. Two async jobs stalled before worker entry.
* Recreate and mount guest shared memory after the devtmpfs pivot, verify 64MiB actual capacity and reject unverified persistent captures without replacing Chromium.
* Add a 92-request compositor pixel regression alongside the existing capture modes, and report bounded WP-Cron dispatch, scheduled-event and lock evidence for authorized pending jobs. Hostinger QA pending.

= 1.4.0-beta.146 =
* Published: 2026-12-15 01:33:49 UTC. Official 22,346,019-byte ZIP installed via MCP; persistent runtime retained, watchdog and worker lock release verified. Two CDP capture timeouts and one pending job stalled; no live PNG.
* Add private HMAC-protected worker heartbeat, fixed execution/cleanup checkpoints, bounded counters and read-only lock status. Record a fixed fatal marker when PHP shutdown runs.
* Ship a small SHA-verified native capture watchdog: Linux parent-death binding, fixed 145-second deadline and only its own QEMU child. Preserve the existing lock, never force-unlock or kill unrelated processes. Test watchdog expiry and inherited-lock release after parent exit.
* Hostinger QA: the old unsupervised lock cleared without forced unlock. Worker containment passed; actual real-page PNG remains unavailable.

= 1.4.0-beta.145 =
* Published: 2026-12-15 00:13:25 UTC. Official 21,971,717-byte ZIP installed via MCP first try; 61 runtime members retained and overlay verified. Actual job on draft #259 stalled; subsequent job rejected as busy. No PNG.
* Package a small release-owned capture initramfs overlay bound to the exact persistent Chromium159 runtime and verified before execution. Require the guest application marker; never silently fall back to the old helper.
* Test strict top-level CDP reply IDs, optimize PNG encoding for speed and extend the bounded capture ACK from 24 to 45 seconds. Verify all five real Chromium fixture modes on the installed pinned runtime, not a newly rebuilt guest.
* Hostinger QA: verified overlay profile, real capture stalled, lock remained busy. Actual guest application and dry-run acceptance are not established.

= 1.4.0-beta.144 =
* Published: 2026-12-14 23:40:56 UTC. Official 20,426,961-byte ZIP installed via MCP at first attempt on Hostinger; all 61 existing runtime files retained and verified. Async lifecycle works, but three real-page captures still failed at CDP ACK and both current-token dry-runs failed.
* Queue real Chromium PNG screenshots with divi-screenshot-start, divi-screenshot-status and divi-screenshot-result; initial admin-only private single-job scope, 15-minute expiry, rechecked owner/post permissions, HMAC state and SHA-256 verified result retrieval, optionally in bounded Base64 chunks.
* Bound runtime extraction batches, report authenticated file count and progress, and retain code-only releases below 30 MB. Scope Divi mutation validation to document/inserted module schemas rather than all runtime modules.
* Hostinger acceptance: async start/status/result and concurrency checks passed; no actual site PNG and current-token dry-run validation still failed. No new runtime or ABI required.

= 1.4.0-beta.143 =
* Published: 2026-12-14 19:06:45 UTC. Official 20,419,380-byte slim plugin deployed on Hostinger; all 61 private runtime files verified and offline Chromium/JS proof passed. Actual real WordPress screenshots still failed at CDP capture or MCP timeout.
* Lightweight WordPress plugin candidate (target under 30 MB) with the Go fallback retained; Chromium 159 and QEMU are no longer duplicated inside every new plugin update.
* Download the separate pinned 175,172,105-byte Chromium/QEMU sidecar automatically from the official GitHub beta.142 release only when the verified private runtime is absent or outdated; reject wrong SHA-256, ABI, symlinks, and corrupted member CRC.
* Transfer 4 MiB HTTPS 206 chunks and extract 16 MiB resumable chunks; HMAC-authenticate the persistent private runtime and report sanitized installation progress through get-status.runtime_module.
* Release gating requires the exact published sidecar SHA-256 and a code-only ZIP under 30 MB. Initial download and installation succeeded on Hostinger, although extraction was slow; real-page screenshot acceptance remains pending.

= 1.4.0-beta.142 =
* Published: 2026-12-14 16:23:00 UTC. Official full-page Chromium159 QEMU CDP beta.142 with bounded real PNG capture; Hostinger remains beta.140 and page fidelity is unverified.
* Supports full_page=true PNG at existing viewport widths with genuine stock Chromium159/QEMU using CDP layout measurements and captureBeyondViewport, retaining isolated guest and HMAC-protected PHP relay.
* Enforces 30,000px height, 100 million pixels and 25MiB image limits. Chromium CI tested real 390x1835 PNGs both with JavaScript and CSS-only.
* Authenticated Hostinger full-page QA still pending. A beta.140 390x360 site capture returned an all-white PNG; valid image bytes alone are not pixel fidelity proof.

= 1.4.0-beta.141 =
* Published: 2026-12-14 14:46:55 UTC. Official Chromium compositor wake experiment. Hostinger was still on beta.140 at last check; heavy-page acceptance remains pending.
* After genuine WordPress layout has responded, wake the owned Chrome DevTools page with acknowledged Page.bringToFront, drain one bounded second and capture a real Chromium PNG from its compositor surface. Keep existing unmodified Chromium 159, network-isolated QEMU guest and private HMAC-authorized same-origin PHP relay.
* Add a fixed privacy-safe activate failure stage without raw CDP frames, HTML, signed draft URLs, tokens or local paths. Preserve existing per-post WordPress permissions, PNG dimension and size checks, 105s guest and 135s host limits.
* In verified Hostinger beta.140, heavy Shop #211 and draft #231 still stalled at screenshot capture but existing QA draft #259 returned actual 390x360 site PNGs in both full-JavaScript and opt-in CSS-only mode. Beta.141 is a targeted compositor experiment; heavy-page acceptance remains pending.

= 1.4.0-beta.140 =
* Published: 2026-12-14 14:04:17 UTC. Installed and confirmed on Hostinger; Shop #211 and draft #231 still timed out at capture, but QA draft #259 returned real WordPress Chromium PNGs with and without JavaScript.
* Make guest-local Chrome DevTools Protocol navigation and screenshot commands acknowledgment-driven; wait for exact viewport, navigate, stopLoading and Page.getLayoutMetrics responses, and drain private page events continuously before screenshot. The guest browser origin and real WordPress HTTP proxy remain fixed and isolated.
* Try Chromium real view capture (fromSurface=false) rather than the previous stalled compositor surface path. Failure metadata exposes only safe stage/error enums, never WordPress content, CDP frames, signed draft URLs or browser logs.
* Require CI with three genuine QEMU/Chromium159 390x360 PNG pixel proofs through the signed PHP serial relay: default JS-green, explicit no-JS CSS-red, and 30 first-party resources with 3,000 actual DOM elements producing JS-green. Actual Hostinger page capture remains unproven.

= 1.4.0-beta.139 =
* Published: 2026-12-14 12:55:45 UTC. Installed and confirmed on Hostinger; CSS-only Shop #211 still returned CDP rc92/read_timeout despite 30 fully relayed authorized first-party resources and HTTP200 root, no PNG.
* Add opt-in javascript=false to the existing permission-gated divi-screenshot Ability. It still uses genuine local QEMU/Chromium159, the same authorized WordPress HTML/CSS and first-party assets, but requests Emulation.setScriptExecutionDisabled before page navigation. Default javascript=true and prior full fidelity behavior are unchanged.
* Explicitly label the reduced-fidelity browser result with javascript_enabled=false, a css-only render method, and a warning that dynamic frontend behavior may be absent. No server-side surrogate image, remote browser, external CDP port, sandbox relaxation, or extra network access is introduced.
* Require two independent real Chromium PNG pixel regressions in CI: the normal mode must execute external JavaScript and produce green; the CSS-only mode must keep the red stylesheet pixels and verify PNG dimensions. Real Hostinger capture acceptance is not yet demonstrated.

= 1.4.0-beta.138 =
* Published: 2026-12-14 12:21:49 UTC. Hostinger installed and verified beta.138. Genuine Shop #211 still timed out in CDP capture rc92 with read_timeout after 30 authorized resource responses; no PNG.
* Stop Chromium DevTools page navigation after 14s of bounded rendering and capture the current viewport after two additional seconds; unlike the previous 25s wait, this attempts to avoid blocking on persistent Divi/WooCommerce page loading. Keep JavaScript enabled, CSS and first-party assets restricted to the same signed local PHP serial relay.
* Bound a stalled CDP WebSocket read to 24 seconds rather than 50 seconds, and distinguish fixed read_timeout, peer_closed and protocol failure categories without exposing URLs, browser frames, page content or native logs. Keep 105s guest and 135s host limits.
* Official Hostinger beta.137 actually served 30 Shop and 92 Divi draft first-party requests and HTTP 200 on both roots, but captureScreenshot did not return before CDP failure rc92. This beta is a targeted unproven follow-up: **real Hostinger PNG pixels must still be verified**.

= 1.4.0-beta.137 =
* Published: 2026-12-14 11:49:26 UTC. CDP screenshot generated valid 390x360 green JavaScript pixels in CI, but live Hostinger Shop #211 and Divi draft #231 both failed rc92 with no PNG.
* Replace the QEMU screenshot guest's page-load-dependent path with an explicitly requested Chrome DevTools Protocol PNG capture on guest-only 127.0.0.1:9222 after a fixed bounded rendering interval. The official Chromium159 binary is unchanged and the remote debugging port is never exposed to the host or internet.
* Preserve the 10.0.2.100 guest HTTP proxy, private virtio-serial PHP same-origin relay, signed preview authorization, strict resource budgets, PNG dimensions, 25 MiB image limit, and 105s guest / 135s host execution watchdogs. No third-party browser, extra network interface or WordPress content mutation.
* Require an actual QEMU Chromium screenshot test via the exact PHP serial relay: 390x360 PNG from 300KiB-class WordPress-like HTML with separate CSS and JS, verified to have center RGB (0,160,80). Both primary CI runs passed this test; genuine Hostinger Divi draft #231 and WooCommerce Shop #211 screenshot acceptance remains pending.

= 1.4.0-beta.136 =
* Published: 2026-12-13 23:35:26 UTC. Official detached-worker preflight installed on Hostinger; separate MCP calls verified child persistence and one-shot status cleanup. No page screenshot was created.
* Add two strictly administrator-gated MCP probes to test whether a detached local worker survives the end of the calling PHP/MCP request on Hostinger; no page content, QEMU or Chromium is used in this harmless three-second test.
* Add independent PHP-process lifecycle verification in CI and explicit execution-security checks, retaining the existing browser sandbox, signed draft preview permissions, relay networking and synchronous screenshot behavior unchanged.
* Plan durable start/status/result screenshot jobs only after detached PHP worker viability is proven on the actual host; beta.135 genuine Divi draft and Shop captures still exit guest Chromium watchdog rc137 without PNG.

= 1.4.0-beta.135 =
* Published: 2026-12-13 22:27:14 UTC. Official bounded Chromium screenshot timeout; both real Divi draft #231 and WooCommerce Shop #211 on Hostinger still ended rc137 without a PNG.
* Force bounded Chromium screenshot capture after up to 60s of real waiting, even if first-party assets remain in flight and the 5s virtual-time budget is paused. Preserve 110s guest/135s host watchdogs, same-origin HMAC security and offline guest.
* Enhance QEMU screenshot acceptance with a slow first-party resource and exact fixed launcher-flag assertion; check >300 KiB original WordPress-like HTML is compressed into gzip and transmitted completely over guest serial to produce real JS/CSS green pixels.
* Hostinger beta.134 verified 92 first-party HTTP frames and compressed Divi draft HTML, but Chromium returned timeout137 and no PNG. Beta.135 Hostinger QA confirmed no real PNG: both draft and Shop Chromium screenshot captures hit the guest watchdog rc137.

= 1.4.0-beta.134 =
* Published: 2026-12-13 21:43:55 UTC. Compress allowed WordPress HTML/CSS/JS when smaller; carry 311KB Divi HTML as 49KB gzip. Hostinger installed and verified beta.134, fetched 92 first-party resources, but no real PNG: guest browser still timed out rc137.
* Compress 300 KiB-class authorized Divi/WooCommerce HTML and first-party CSS/JavaScript through the isolated Chromium virtio-serial relay using standard gzip when useful; keep original uncompressed bounds and exact-site permissions.
* Add v9 privacy-bounded root response wire-byte and fixed compression-state counters to failed captures, never raw page content or a signed URL.
* Enforce a >300 KiB real QEMU/Chromium CSS/JavaScript PNG pixel regression plus gzip roundtrip and oversized-response rejection. Production visual success is pending Hostinger acceptance.

= 1.4.0-beta.133 =
* Published: 2026-12-13 21:07:50 UTC. Official beta with early signed-draft HTTP authentication and bounded serial queue/delivery counters, installed on Hostinger. Draft Divi #231 and published Shop #211 both returned upstream 200 and 300KiB-class HTML with complete PHP socket frame writes, but browser capture timed out rc137 before producing PNG.
* Authenticate exact-target HMAC private draft screenshots before WordPress frontend routing even when an early plugin has cached an anonymous user; preserve short-lived tokens and edit_post checks.
* Prove signed draft authorization via actual HTTP in WordPress/Divi CI, including tampered-token rejection, without logging any signed URL or cookie.
* Expose bounded, privacy-safe virtio-serial request/response frame delivery counts and root HTML fetch size/time when Chromium times out; no Chromium/QEMU binary changes.
* Actual Hostinger Divi draft and WooCommerce PNG acceptance remains pending.

= 1.4.0-beta.132 =
* Published: 2026-12-13 20:26:52 UTC. Official beta rejecting synthetic 502 PNG false positives, exposing safe root document failure enums. Installed on Hostinger; Divi draft #231 returned upstream HTTP 404 and WooCommerce Shop #211 timed out rc137 despite upstream 200, pending exact diagnostics.
* Reject genuine Chromium PNG captures of failed WordPress root HTTP documents, preventing synthetic 502 "Asset unavailable" pages from masquerading as screenshots.
* Return only fixed redacted document/HTTP failure classes to isolate the on-host self-fetch problem without leaking signed draft previews, URLs, HTML or browser logs.
* Keep QEMU/Chromium unchanged and require both packaged JavaScript pixel acceptance and genuine Hostinger Divi/WooCommerce visual QA; the latter remains pending.

= 1.4.0-beta.131 =
* Published: 2026-12-13 18:25:59 UTC. Official binary-safe screenshot transport and narrower WordPress updater maintenance; installed on Hostinger, microVM boot and synthetic Chromium159 PNG/JS passed, but the live Divi page PNG depicted only the relay "Asset unavailable" error and WooCommerce capture timed out.
* Return exact Chromium screenshots through MCP as Base64, including image MIME, size and strict binary-safe JSON regression tests; preserve browser fidelity and authentication.
* Use WordPress's single-plugin upgrader to shorten site-wide maintenance on large verified GitHub ZIP upgrades, preserving version guards, activation recovery and strict success checks.
* Hostinger recovered to beta.129 after two interrupted beta.130 attempts; active microVM boot and genuine page PNG acceptance remain unverified.

= 1.4.0-beta.130 =
* Published: 2026-12-13 17:37:22 UTC. Official beta with active QEMU microVM boot isolation; the Hostinger self-update returned a connector error and the site later recovered on beta.129.
* Add a new admin-only active QEMU microVM boot isolation test: three short software-TCG Linux boots compare 64 MiB with no disk, 896 MiB with production CPU and disk, and 896 MiB with qemu64 plus disk.
* Report only fixed boot phases (kernel console, early init, root mounted, guest init), selected kernel/disk failures and cgroup CPU quota / KVM availability. This isolates possible Hostinger CPU throttling, restricted virtualization and guest startup independently from Chromium, networking and RPC timeout.

= 1.4.0-beta.129 =
* Published: 2026-12-13 16:47:54 UTC. Official beta installed on Hostinger; full real Divi and WooCommerce PNG screenshot acceptance remains unverified. Separate offline synthetic QEMU Chromium test timed out before early guest init.
* Replace QEMU SLIRP guestfwd in real WordPress screenshots with an isolated guest-local HTTP listener and a private virtio-serial channel to the same pinned WordPress PHP asset relay; no host TCP socket, no unrestricted networking and no additional Chromium binary.
* Add static guest serial proxy and PHP framed-request tests. Beta.128 on Hostinger proved QEMU socket errors prevent guestfwd spawning even while the direct Unix helper works. Genuine beta.129 screenshot acceptance is pending.

= 1.4.0-beta.128 =
* Published: 2026-12-13 15:58:49 UTC. Official beta installed on Hostinger; QEMU host socket errors prevent guestfwd spawning, although the native helper can communicate with PHP via private Unix.
* Add a private per-capture native guestfwd spawn marker and report only its boolean status; the helper marker is owned by the authenticated AF_UNIX relay directory and deleted with the socket, never exposed with site URLs, paths, or credentials.
* Add fixed-class native QEMU/SLIRP stderr diagnostics to isolate guest forwarding failures. Beta.127 proved the helper and Unix transport work on Hostinger, but real screenshots still fail before the relay receives any guest request; visual QA remains pending.

= 1.4.0-beta.127 =
* Published: 2026-12-13 15:33:46 UTC. Official beta installed on Hostinger; direct authenticated Unix helper returned pass on both real-page failures, while the QEMU guest did not reach the relay.
* Replace the unavailable Hostinger localhost TCP transport with an authenticated, per-capture AF_UNIX PHP relay whose random private directory and socket have restrictive filesystem permissions; preserve the exact restricted QEMU guest destination and signed preview protections.
* Keep the stock Chromium 159 and existing QEMU PNG/JavaScript fixture. Add a Unix transport and cleanup unit test and full PHP/QEMU end-to-end gate; beta.126 installed on Hostinger shows both native and PHP-only TCP loopback failed, while Unix mode awaits real-page PNG acceptance.

= 1.4.0-beta.126 =
* Published: 2026-12-13 15:03:49 UTC. Official beta installed and tested on Hostinger; both real Divi and WooCommerce screenshots fail, with local PHP TCP loopback connect failure and native helper TCP connection refusal.
* Classify native guestfwd helper exit statuses with a fixed privacy-safe vocabulary: execution, socket creation, TCP refusal, permission denial, unreachable network, resource exhaustion or authentication failures. A tiny native code path maps errno to dedicated bounded exit codes, never raw native output or signed URLs.
* Run a separate local PHP-to-PHP TCP connectivity control when real Chromium capture fails, then report both results as bounded `qemu_capture_diagnostic:v4` fields. On Hostinger beta.125, both real Divi and WooCommerce screenshots still fail with no helper connection; visual acceptance remains pending.

= 1.4.0-beta.125 =
* Published: 2026-12-13 14:42:01 UTC. Installed on Hostinger through authenticated self-update, with both page captures failing and direct static-helper diagnostics reporting no TCP accept.
* Repair executable bits of the nested private QEMU binary and glibc loader as well as its launcher and relay helper after WordPress ZIP extraction, preventing the exit 126 observed with beta.124 before running host preflight.
* On real screenshot failure only, test the packaged static loopback helper independently of the QEMU guest using an authenticated, intentionally forbidden HTTP route. Report only fixed-class outcomes; never transmit a signed page URL, HMAC token, stderr or private HTML.

= 1.4.0-beta.124 =
* Published: 2026-12-13 14:16:53 UTC. Official beta installed on Hostinger; network connectivity between guest and PHP relay still fails despite configured guest NIC/route. Initial exit 126 corrected by running the existing QEMU host preflight.
* Add bounded QEMU guest route and Chromium error-class markers plus a failure-only guestfwd HTTP probe to distinguish guest networking from Chromium startup; no original logs, page URLs, signed previews or credentials cross the diagnostics boundary.
* Add separate loopback accepted and helper-authenticated counters and fixed-version diagnostic fields. Beta.124 was installed on Hostinger: both real page screenshots still fail before guestfwd relay traffic, despite an independent guest HTTP probe; beta.125 adds bounded direct-helper diagnostic.

= 1.4.0-beta.123 =
* Published: 2026-12-13 13:29:03 UTC. Official beta release installed on Hostinger; real Divi and WooCommerce captures returned `qemu_capture_guest_failed` before any HTTP relay request, while two later serial fixture probes timed out.
* Candidate 2026-12-13: Add fixed-format, bounded diagnostic warnings when on-host QEMU real-page capture fails, reporting QEMU exit, guest network/capture/PNG phase markers, safe relay request counts and integer-only upstream response status. No page HTML, signed draft URL, credentials, native stderr, path or PNG bytes in diagnostics.
* Preserve working offline Chromium fixture and beta.122 real PHP-to-Chromium screenshot implementation. On Hostinger, beta.122 offline fixture still passes, but both a real Divi draft and a published WooCommerce page returned `qemu_capture_guest_failed`; use the sanitized status to identify whether the guest network, internal HTTP relay or PNG phase is responsible before changing the browser.

= 1.4.0-beta.122 =
* Published: 2026-12-13 12:40:01 UTC. On-host QEMU/Chromium 159 now captures genuine PNG viewport pixels for authorized WordPress/Divi pages through `ScreenshotEngineInterface`, including signed draft previews, bounded HTML/CSS/JavaScript/image/font retrieval, and no external browser service. Real Hostinger Divi page acceptance follows official installation; never claim it before testing.
* Restrict virtual-machine egress to a fixed guestfwd bridge, authenticate each private localhost relay request with a fresh 256-bit host-helper secret, enforce same-origin/static-only paths, reject multi-encoded traversal, redirects, cookies and arbitrary admin/REST/PHP URLs.
* The exact packaged microVM passed GitHub CI with green JavaScript pixels, PNG bytes returned over serial, and a PHP screenshot end-to-end regression under a 2-GiB host address-space ceiling. Preserve the existing Go/PHP CSS-subset fallbacks; full-page and JPEG are explicitly unsupported.

= 1.4.0-beta.121 =
* Published: 2026-12-13 11:35:25 UTC. Installed on Hostinger through the authenticated in-plugin updater; private SHA-256-verified QEMU microvm BIOS/ROM firmware fixes the earlier pre-kernel machine startup failure, and all 12 paused CPU-start preflight stages pass.
* Genuine Chromium 159 boot, PNG and JavaScript tests passed twice on Hostinger with clean QEMU exit (~53 and ~57 seconds). These were fixed synthetic offline fixtures, not a real WordPress/Divi page screenshot; the real-page relay is introduced separately by candidate beta.122.

= 1.4.0-beta.120 =
* Published: 2026-12-13 02:53:03 UTC. Installed on Hostinger; all no-machine cases start but every microvm reports machine/could_not exit 1. Classify pre-kernel microvm exit 1 with redacted fixed-vocabulary error signatures and three offline CPU-paused TCG, accelerator and CPU-model A/B controls; never return stderr or host paths.
* beta.119 fixed the earlier Hostinger missing TCG accelerator assertion, but actual Linux/Chromium boot remains unverified. No guest networking or real-page screenshot claims.

= 1.4.0-beta.119 =
* Published: 2026-12-13 02:28:54 UTC. Installed on Hostinger. QEMU no-machine now starts, but all seven microvms exit 1 before guest kernel; no screenshot. Bundle QEMU's modular TCG accelerator and its ELF dependencies, verify module SHA-256 and private QEMU_MODULE_DIR, and test actual paused QEMU startup in packaging.
* This fixes the isolated pre-kernel missing accelerator class on Hostinger beta.118; direct on-host Linux kernel / Chromium 159 PNG+JS acceptance is still required. No extra native Chromium or external browser service.

= 1.4.0-beta.118 =
* Published: 2026-12-13 02:00:36 UTC. Installed on Hostinger; all nine stages and full guest SIGABRT on missing modular QEMU TCG class before Linux kernel. Trace isolated native QEMU CPU-paused startup with selected built-in QEMU event families, ordered privacy-safe logs and fixed upstream accel assertion identity to identify Hostinger pre-kernel SIGABRT.
* Keep QEMU/Chromium package, no guest networking, no real-page browser screenshot claim; Go and PHP CSS-subset fallbacks remain unchanged.

= 1.4.0-beta.117 =
* Published: 2026-12-13 01:20:36 UTC. Installed via MCP update-self on Hostinger. Four native executable-memory tests passed; all seven paused variants and full Chromium guest SIGABRT before kernel, `source_tree=accel`, `assertion_kind=failed_invariant`.;
* Candidate: 2026-12-13. Add four fixed-result 4-KiB executable-memory probes and one optional QEMU split-W^X 64-MiB no-disk preflight to distinguish host restrictions from early QEMU assertions.
* Keep original Chromium 159 and QEMU guest binaries, no guest networking, no real-page browser screenshot claim; native Go and PHP CSS-subset fallback labels remain independent.

= 1.4.0-beta.116 =
* Published: 2026-12-13 00:47:01 UTC. Installed via MCP update-self on Hostinger; all six QEMU startup configurations still SIGABRT before guest kernel with GLib Bail out and no recognized source component.
* Candidate: 2026-12-13. Classify the on-host pre-kernel GLib/QEMU SIGABRT by fixed, allowlisted assertion domain/source-component enums; no raw stderr or private host paths/tokens are emitted.
* No change to QEMU or Chromium executables, guest networking, sandbox settings, or real-page screenshot support.

= 1.4.0-beta.115 =
* Published: 2026-12-13 00:20:19 UTC. Installed via MCP update-self on Hostinger. Native syscall probes pass, membarrier QUERY is supported including global/private flags, but all QEMU startup configurations and the full synthetic guest still SIGABRT before Linux kernel. RCU/membarrier error attribution was not established.
* Candidate: 2026-12-13. Investigate host QEMU pre-machine SIGABRT/GLib assertion by querying membarrier capabilities with a tiny fixed syscall-only helper; no host-wide barrier is executed.
* Add non-identifying RCU, membarrier, uninitialized mutex and monitor-init diagnostic indicators to QEMU startup tests. No raw stderr or host data is returned; real Divi browser screenshots are not enabled.

= 1.4.0-beta.114 =
* Published: 2026-12-12 23:47:53 UTC. Installed on Hostinger after a transient update-self connection error. All native pthread, eventfd, epoll, timerfd and 16-MiB mmap probes passed, seccomp disabled; QEMU SIGABRT with GLib/QEMU assertion even for -machine none.
* Candidate: 2026-12-13. Diagnostic-only: install a compact static host capability probe that tests a single native pthread, eventfd, epoll, timerfd, small anonymous mmap and bucketed process limits/seccomp mode without transmitting raw logs or user content.
* Distinguish QEMU startup with no machine/CPU from a 64-MiB microvm with tiny TCG cache and the proven 128/896-MiB stages; repair QEMU private loader and binary executable permissions immediately after ZIP extraction.
* The bundled browser remains Chromium 159 inside QEMU only. No real Divi page browser screenshots or external network access are enabled.

= 1.4.0-beta.113 =
* Published: 2026-12-12 23:25:22 UTC. Installed on Hostinger; QEMU --version passes but the smallest paused 128-MiB microvm aborts with SIGABRT before kernel boot, also on a repeated test.
* Capture fixed host QEMU signal enums (SIGSYS/SIGABRT/SIGTRAP etc.) without exposing raw logs or paths. Add GitHub CI smoke running the exact shipped PHP preflight against the packaged QEMU runtime.

= 1.4.0-beta.112 =
* Published: 2026-12-12 22:41:30 UTC. Installed and tested on Hostinger. QEMU --version passes; full guest still fails before kernel boot; 128-MiB no-disk preflight was invalid without an explicit microvm kernel.
* The existing QEMU Chromium test also returns redacted startup/error classes and kernel/early-init milestones; real Divi screenshots are not yet enabled.

= 1.4.0-beta.111 =
* Published: 2026-12-12 21:51:11 UTC. Installed on Hostinger; QEMU version passes, but the guest fixture fails before guest boot. Native Chromium removed; release ZIP 193844860 bytes.
* Remove the redundant native Chromium executable and GNU loader/library bundle from the WordPress ZIP. Historical PHP classes remain for autoloader compatibility but are not registered or executed; retain QEMU Chromium 159 plus PHP/Go rendering fallbacks.
* Disable native browser startup, preserve the legacy diagnostics Ability as a QEMU alias, and add strict release ZIP checks forbidding the old native executable.

= 1.4.0-beta.110 =
* Published: 2026-12-12 20:47:42 UTC. Hostinger `update-self` did not complete successfully; QEMU on-host acceptance was not confirmed. GitHub CI fixture tests passed.
* Bundle preverified official Chromium 159 inside an offline QEMU microvm using a private loader, compressed QCOW2 root disk and included Linux kernel/initrd, avoiding a direct Chromium launch on the shared host.
* Add admin-only divi-qemu-browser-diagnostics for an inert synthetic PNG and JavaScript acceptance test. Real Divi page screenshots remain disabled in the QEMU backend until a separately permission-gated same-origin relay is implemented.

= 1.4.0-beta.109 =
* Published: 2026-12-11 19:07:02 UTC. Official prerelease installed through WordPress update-self on Hostinger; full Divi page journal, conflict-safe copy-commit restore and both historic CSS-subset PNG renderers passed real draft QA, while Chromium SIGTRAP remains.
* Add complete immutable Divi page snapshots on every captured editor/MCP save with a linear, paginated history, checksummed readback and WordPress revision compatibility. Restoring a saved draft requires current content hashes and creates a new full-copy commit, retaining all prior versions.
* Add authenticated historical page previews for human editors, plus a separate MCP Ability for agent-visible PNGs of selected historical native Divi content via the in-process PHP/GD CSS-subset renderer. These are not Chromium or visitor-browser screenshots.
* Let authorized agents choose the optional SHA-256 verified bundled Go CSS-subset renderer with engine=go; preserve engine=php as the backward-compatible default. Both modes are on the WordPress host, bound to the exact post and saved snapshot, and never write the current page.
* Preserve fail-closed readback of corrupted snapshot writes and test historical image isolation, unsupported renderer selection, user permissions, size/viewport limits and no unintended page modifications on disposable WordPress/Divi/WooCommerce.
* This beta is for Hostinger QA, not stable promotion: sandboxed Chromium still SIGTRAPs before startup on the verified 2-4 GiB virtual-address-limited host. Both local fallback images explicitly report CSS-subset fidelity. Complete snapshot capture is best-effort across abnormal saves; deletion cleanup above 10,000 saved entries remains tracked in issue #128.

= 1.4.0-beta.108 =
* Published: 2026-12-10 20:33:32 UTC. Hostinger verification confirmed the 2–4 GiB RLIMIT_AS bucket; Chromium still SIGTRAPs before startup, while Go and PHP/GD CSS-subset PNGs work.

* Improve the bounded, privacy-safe Chromium diagnostic for restricted hosting. Report RLIMIT_AS in 256–512 MiB, 512 MiB–1 GiB, 1–2 GiB, 2–4 GiB, or 4–8 GiB categories instead of the previous broad 256 MiB–8 GiB category.
* Preserve backwards-compatible parsing of older probe output and add CI tests of six fixed virtual-address limit boundaries. The diagnostic remains local to WordPress, maps no physical memory, and never changes the Chromium sandbox or the Go/PHP fallback renderers.
* This release provides more precise evidence for Chromium startup limitations; it does not yet resolve Chromium's SIGTRAP on restricted hosting.

= 1.4.0-beta.107 =
* Published: 2026-12-10 17:51:10 UTC. Hostinger test confirms two intercepted 32 GiB mmap64 reservations returning ENOMEM and Chromium SIGTRAP before constructor completion. This is diagnostic evidence, not proof of the exact call site.
* Add verified, single-process diagnostic GNU loader --preload instrumentation for exported mmap/mmap64 requests in a separate bundled Chromium --version subprocess, after regular startup fails.
* Show only privacy-safe size/outcome enums and explicit instrumented-process status; never collect pointers, private paths, raw logs or user page data, and never preload a real screenshot.
* CI now compiles and validates the sealed diagnostic module and checks redacted probe output; retain independent Go/PHP fallback renderers.


The current version is listed first; previously published plugin releases follow newest first by verified GitHub publication timestamps (UTC). Candidate versions are labelled pending until publication.

= 1.4.0-beta.106 =
* Published: 2026-12-10 16:56:43 UTC. Hostinger test confirmed restricted virtual address space: fixed 32 GiB/16 GiB anonymous PROT_NONE requests return ENOMEM while 256 MiB succeeds. This identifies a real hosting limit but not Chromium's specific failed mmap. Previously candidate: add a fixed, hash-pinned on-host virtual address-space test to the official Chromium library diagnostic helper. Report only bucketed RLIMIT_AS/RLIMIT_DATA and outcomes of three anonymous PROT_NONE mmap reservations of 32 GiB, 16 GiB and 256 MiB, each immediately unmapped; no physical pages accessed.
* Compare Hostinger's limits with the exact Chromium beta105 disassembly, where deliberate INT3 (offset 0x84057f5) follows a fatal allocation path that includes large address-space mmap reservations. A denied test supports an address-space restriction, but a successful test does not rule out alignment or later resource failures.
* Preserve sandbox, production Chromium raster behavior, separate Go and pure-PHP rendering, and diagnostic-only, allowlisted responses. No arbitrary sizes, processes, URLs or downloads.

= 1.4.0-beta.105 =
* Published: 2026-12-10 16:31:09 UTC. Installed and tested on Hostinger; instrumented SIGTRAP PC belongs to Chromium main PIE at ELF 0x84067f6/file 0x84057f6. Disassembly finds an intentional INT3 at ELF 0x84067f5, one byte before the recorded PC; actual failing condition not yet proven. Previously candidate: fix a GNU LD_AUDIT main-executable blind spot: the fixed bundled Chromium PIE can appear with an empty link_map name when invoked through its private loader, so register its PT_LOAD mappings under the non-user-supplied main-program role instead of dropping them.
* Correlate that loader-observed main-program role with the exact chrome-headless-shell basename found in the process's own /proc/self/maps before reporting an ELF virtual address or file offset. Neither individual signal alone is enough.
* New explicit before-main and after-main synthetic SIGTRAP smoke tests, privacy-gated PHP unit tests; do not change production screenshot launch, kernel restrictions, browser sandbox or independent Go/PHP renderers.

= 1.4.0-beta.104 =
* Published: 2026-12-10 15:52:49 UTC. Installed and tested on Hostinger; Chromium still SIGTRAP, but the bounded loader chronology shows libmd.so.0 registration and activity consistent before SIGTRAP, without reaching program preinit. Signal-time maps identify a file mapping whose module is not yet verified. Neither libmd nor libgpg-error is proven responsible. Previously candidate: capture an ordered, strictly bounded last-24-event ring of GNU loader audit callback milestones (object opens, loader add/consistent, preinit) immediately before Chromium SIGTRAP, without storing persistent raw logs or running a debugger.
* At signal time, inspect only /proc/self/maps of that same fixed diagnostic subprocess to classify whether RIP belongs to the private loader, a verified bundled ELF candidate, an anonymous executable region or another mapping. Never expose raw RIP, host paths or unverified file offsets.
* Keep all probes administrator-only and bounded, with no arbitrary PID, URL, network, sandbox bypass or changes to browser screenshot launch. Go and Dompdf/GD alternatives remain unchanged.

= 1.4.0-beta.103 =
* Published: 2026-12-10 14:58:47 UTC. Installed and tested on Hostinger: 55 ELF images registered, SIGTRAP reported as kernel, no tracked ELF address match, last registered libmd.so.0 (not proven faulty). Previously candidate: extend the bounded on-host GNU LD_AUDIT SIGTRAP marker with number of ELF images registered, last registered manifest-listed image and sanitized signal origin; never release an unverified module address.
* Classify whether the observed signal was outside tracked ELF ranges or within an unverified mapping, without assuming the last loaded library caused the crash. Preserve ptrace-denied diagnosis and all three existing renderers.
* Verify versioned diagnostic markers and privacy in unit tests and synthetic native constructor traps; no unbounded logging or external debug service.

= 1.4.0-beta.102 =
* Published: 2026-12-10 14:39:25 UTC. Installed on Hostinger via WordPress update-self: loader audit intercepts SIGTRAP but returns captured_unmapped. Previously candidate: add a fixed, hash-pinned GNU loader audit module that intercepts SIGTRAP during an explicitly instrumented Chromium --version startup without ptrace, reporting only verified bundled ELF object and post-trap virtual offset.
* Offline INT3-in-library-constructor test proves early loader signal interception; release CI checks the official Chromium binary remains functional with audit enabled. No audit module on normal screenshots, no flags disabling sandbox.
* Maintain Hostinger ptrace-denied evidence and working independent Go and Dompdf/GD rendering. Audited startup is not guaranteed equivalent to unmodified Chromium startup.

= 1.4.0-beta.101 =
* Published: 2026-12-10 14:18:55 UTC. Installed on Hostinger via the internal updater; SIGTRAP persists with ptrace denied, but all five isolated library constructor tests pass. Previously experimental: trace a fresh, fixed Chromium --version subprocess with its own Linux x86_64 ptrace helper to classify SIGTRAP by verified bundled ELF object and file-relative instruction offset, without exposing absolute registers, host paths or modifying sandbox flags.
* Extend pinned isolated dlopen tests to libsystemd and libdbus, preserving the previous libgpg-error, libgcrypt, GLib checks and all independent Go/Dompdf PNG rendering.
* Handle hosting ptrace denials and restricted /proc mappings as explicit diagnostics. No arbitrary PIDs, network requests, URLs, external browser or executable downloads.

= 1.4.0-beta.100 =
* Published: 2026-12-10 13:31:40 UTC. Installed and diagnosed on Hostinger via WordPress update-self. Experimental beta: isolate libgpg-error, libgcrypt and GLib constructors with a hash-verified on-host local helper, without changing Chromium's sandbox or sending pages off-server.
* Record the normal ELF DT_NEEDED startup dependency chain showing which bundled library explicitly requires libgpg-error; these are static declarations, not evidence that an error was raised.
* Return only sanitized diagnostics and fixed statuses; Go CSS and Dompdf/GD PHP renderers remain separately usable and never impersonate a browser screenshot.

* Hostinger isolated libgpg-error, libgcrypt and GLib constructors all pass, but Chromium `--version` still reports SIGTRAP. Static link chain is Chromium -> libdbus -> libsystemd -> libgcrypt -> libgpg-error; not an error callback. Go and Dompdf/GD native Divi PNG previews remain functional.

= 1.4.0-beta.99 =
* Published: 2026-12-10 12:32:37 UTC. Installed on Hostinger via update-self. Last Chromium startup event: bundled `libgpg-error.so.0` init with verified hash, then SIGTRAP; root cause remains unproven. Go and Dompdf/GD PNG previews remain functional.
* Administrator-only Chromium SIGTRAP diagnostic now identifies the last trusted library-initialization marker from a bounded GNU LD_DEBUG trace and verifies the relevant bundled library's SHA-256 against its release manifest. A constructor marker is not proof of the crash cause.
* Return only allowlisted library basenames and fixed status enums (bundled or external, hash verified or mismatch, trace truncation). No original paths, logs, signed preview URLs, browser arguments or external services.
* Keep Chromium's normal sandbox and on-host execution. Go and Dompdf/GD renderers remain unchanged.

= 1.4.0-beta.98 =
* Published: 2026-12-10 11:37:52 UTC. Installed on Hostinger using the built-in update-self Ability. Chromium 159 still SIGTRAPs before raster; the new redacted loader probe reaches shared-library initialization. Go and Dompdf/GD PNG previews remain available.
* Update embedded Chromium headless-shell from 158.0.8127.107 to official stable 159.0.8154.59, with ZIP SHA-256 verified independently in clean GitHub CI. No native browser download occurs from WordPress.
* Add private, administrator-only GNU ld.so startup-trace classification after SIGTRAP, reporting only whether library initialization or browser entrypoint was reached. Raw stderr, URLs, paths and tokens never leave the temporary probe.
* Keep Chromium's sandbox enabled. Do not modify the working Go CSS renderer or Dompdf/GD no-child-process fallback; no silent substitution of browser screenshots.

= 1.4.0-beta.97 =
* Published: 2026-12-10 02:43:24 UTC. Installed on Hostinger using the official in-plugin update-self Ability. Real native Divi page 231 Go/PHP PNG QA at 390/1144 px passed; Chromium still SIGTRAP.
* Preserve native Divi Georgia headings in go-webengine by emitting a browser-compatible Georgia/Times/serif font stack; keep Arial/Helvetica/sans-serif for UI text and default buttons.
* Work around Dompdf GD paginating long hero blocks off-screen by rasterizing a bounded taller first canvas and cropping the requested viewport entirely in PHP/GD. No browser process, external services or raw user URLs.
* Continue to label Go/Dompdf modes as CSS subset images, not full frontend screenshots. Chromium SIGTRAP on Hostinger remains unresolved.

= 1.4.0-beta.96 =
* Published: 2026-12-10 02:28:00 UTC. Hostinger updated with built-in update-self; independent Go and Dompdf/GD native Divi PNG QA passed. Chromium startup still SIGTRAP.
* Add separately selectable Chromium browser screenshots, Go CSS-subset previews and Dompdf/GD PHP CSS-subset previews in Tools > MCP Preview Studio, with correct response labels and Base64 PNG data through distinct read-only MCP Abilities.
* Compile and package a commit-pinned, SHA-256 verified independent Go renderer inside the official WordPress ZIP, with a bounded 15-second on-host process; no arbitrary user-supplied executable paths or external screenshot services.
* Add a PHP-only Dompdf/GD PNG backend using a dependency lock, offline native Divi attribute projection, no child processes, disabled remote resources/PHP/JavaScript and strict image bounds. Preserve the zlib schematic when GD is unavailable.
* Preserve Chromium as the only full-browser screenshot contract. Hostinger SIGTRAP remains a known limitation; Go/PHP previews do not provide full theme CSS, assets, JS or computed pixels and must never be silently reported as real screenshots.
* Add native Divi 5 integration PNG tests, post-authorization and HTML isolation regressions, WordPress Plugin Check, pinned Go actual-PNG smoke tests, dependency audits and a three-engine architecture document.

= 1.4.0-beta.95 =
* Published: 2026-12-09 23:34:17 UTC.
* Fit native Divi headlines and module text inside each bounded approximate layout column, wrapping up to two word-bounded lines and truncating longer labels with an explicit clipped-content flag. Avoid text bleeding across adjacent desktop columns or outside a narrow mobile viewport.
* Retain correct root-level Divi content/button attributes introduced in beta94, separately labelled PHP structural/approximate modes, and the unchanged real Chromium screenshot API and sandbox.
* Add regression tests for the actual long Hostinger mobile headline, overlong button text and unbroken tokens. Verify actual PNG at mobile/desktop widths after installing via the plugin's built-in updater.
* Published: 2026-12-09 23:34:17 UTC. Hostinger beta95 upgrade via update-self succeeded; the actual on-host 390/768/1440 PHP PNGs were reviewed, with Chromium SIGTRAP still blocking browser screenshots.

= 1.4.0-beta.94 =
* Published: 2026-12-09 23:20:18 UTC.
* Correct the PHP native-layout approximation to read text, button labels and font colors/sizes from actual root-level Divi 5 attributes (`content`, `button`) rather than incorrectly nesting them under `module`. This was detected by inspecting a genuine PNG produced on Hostinger after beta93 installed.
* Add real-shape regression tests for the actual native Divi 5 data model, including headline text, button text and responsive font values. Existing on-host Chromium screenshot and sandbox remain unchanged.
* The approximation remains an honestly labelled PHP/zlib rendering without browser CSS, images, JavaScript, or external services. Stable release awaits real Chromium pixels on Hostinger.
= 1.4.0-beta.93 =
* Published: 2026-12-09 23:08:04 UTC.
* Introduce a separate `divi-layout-approximation` MCP Ability: server-side PHP/zlib PNG approximating native Divi 5 sections, responsive row/column arrangement, selected plain text, backgrounds and text colors. Does not execute a CSS/JS layout engine, fetch images, or count as a real screenshot.
* Extend Tools > MCP Preview Studio with a separate native-layout approximation mode and a clearly labelled automatic fallback on Chromium failure, while retaining the original structural wireframe option and the untouched real `divi-screenshot` contract.
* Add privacy-safe, read-only host-capability hints to Chromium diagnostics (the current PHP worker's seccomp/no-new-privs and kernel user-namespace toggle when readable); these are observations, NOT proof of what caused Chromium's SIGTRAP.
* Keep all processing inside the same WordPress installation. Preserve per-post WordPress permissions, 1 MiB source content bound, PNG pixel size limits, encoded MCP JSON transport and no external renderer.
* Publication pending for this release candidate; real Chromium mobile and desktop screenshot acceptance remains blocked on Hostinger.

= 1.4.0-beta.92 =
* Published: 2026-12-09 22:20:25 UTC.
* Correct the separate PHP structural preview Ability to return Base64-encoded PNG data and explicit encoding/byte-size metadata through the official MCP adapter's JSON-wrapped execute-ability transport; raw binary PNG is not JSON-safe.
* Preserve direct raw PNG delivery through the authenticated WordPress Preview Studio. No remote browser, no image approximation substituted for the real divi-screenshot Ability and no Chromium sandbox bypass.
* Add binary-to-Base64 round-trip, JSON serialization and failure-preservation regression tests, then verify the installed beta with the built-in WordPress/MCP updater on Hostinger.
* Release candidate: official publication and its UTC timestamp are pending; real Hostinger Chromium screenshots remain blocked by SIGTRAP.

= 1.4.0-beta.91 =
* Published: 2026-12-09 22:03:14 UTC.
* Add a separate, permission-gated divi-wireframe-preview MCP Ability that draws a deliberately schematic native block-tree PNG using pure PHP and zlib, with no external browser, subprocess, GD, Imagick or PDF dependency.
* Add explicit PHP diagram fallback to Tools > MCP Preview Studio when the real on-host Chromium screenshot fails; label the output as structural-only, never an actual CSS/JS screenshot or an acceptable substitute for visual QA.
* Extend administrator-only bundled Chromium diagnostics with fixed on-host ELF shared-library dependency listing and matched private-glibc self-test probes to narrow the remaining SIGTRAP startup failure without raw logs, sensitive URLs or sandbox bypass.
* Do not claim Hostinger screenshot support or promote to stable until real desktop and mobile pixels pass. Existing backend screenshot contract and built-in GitHub self-updater are unchanged.
* Publication: release candidate; the verified UTC publication timestamp will be recorded in docs/release-history.md after GitHub publishes the signed-tagged ZIP.

= 1.4.0-beta.90 =
* Published: 2026-12-09 21:08:55 UTC.
* Fix the built-in updater choosing the first eligible GitHub release by choosing the highest validated semantic version instead. This handles beta.10 after beta.9 and future beta numbers above 99.
* Keep exact official GitHub asset URL verification, stable/latest release channels, WordPress permissions, and the original self-update mechanism without custom ZIP uploads or branch/archive fallbacks.
* Include on-host ELF loader startup and verification diagnostics from beta.10; require actual Hostinger desktop/mobile PNG acceptance before calling browser previews operational.

= 1.4.0-beta.10 =
* Published: 2026-12-09 20:55:04 UTC.
* Probe the private GNU loader executable, ELF verification and direct-loader startup of the bundled Chromium when a plain --version command fails; these probes remain completely inside the WordPress plugin.
* Return only safe stage statuses, failure-scope classifications and private stderr presence flags; never disclose signed preview URLs, raw logs, paths or executable arguments, and do not disable Chromium's sandbox.
* Retain native WordPress self-updates and require independently validated real mobile and desktop PNG output on Hostinger before confirming screenshot support.

= 1.4.0-beta.9 =
* Published: 2026-12-09 20:41:47 UTC.
* Add administrator-only on-host Chromium preflight: first verify the bundled executable with --version, then render a real 390x360 PNG from an inert fixed document using the production sandbox unchanged.
* Return distinct safe startup/raster result codes without exposing WordPress page URLs, command-line arguments, browser logs, private installation paths, or any captured test pixels; require manage_options and the user's MCP permission ceiling.
* Preserve the plugin's existing GitHub release updater and treat real Hostinger draft page screenshots as unverified until separately validated on the installed beta.

= 1.4.0-beta.8 =
* Published: 2026-12-09 18:44:58 UTC.
* Report precise privacy-safe local Chromium process termination signals (including SIGTRAP, SIGSYS, SIGILL, SIGSEGV, SIGKILL), with no raw logs, preview URLs, credentials or filesystem paths exposed to MCP clients.
* Recognize specific on-host ICU data, Linux seccomp, namespace sandbox, thread quotas and browser assertion failures; unknown exits indicate only the bounded status number and whether private stderr was present.
* Keep all browser rendering on the installed WordPress server without Cloudflare Browser Rendering, external screenshot SaaS, visitor screen sharing or unsafe production sandbox bypass.
* After installing beta8 only with update-self, re-test actual mobile/desktop PNG rendering of the native-only Divi draft 231 on Hostinger; do not mark screenshot QA passed unless valid PNG pixels are returned.

= 1.4.0-beta.7 =
* Published: 2026-12-09 18:26:06 UTC.
* Bundle a genuine local Chromium headless shell, matched Ubuntu 22.04 private GNU ELF loader, GLIBC, NSS and GLib files inside the normal WordPress ZIP. No external browser, screen sharing, hosting configuration or screenshot SaaS is involved.
* Reserve Chromium's executable interpreter during the trusted GitHub build, then bind ONLY that fixed interpreter section to the installed plugin's private loader. This preserves Chromium /proc/self/exe, ICU data and subprocess launches unlike directly invoking ld-linux.
* Safely bind the bundled crash handler if present, with strict ELF64/x86-64 checks and no arbitrary executable paths. Existing WordPress PHP continues running under the host's unchanged libraries.
* Require real mobile/desktop PNG screenshots from the native Divi 5 Awwwards draft on Hostinger after installing the official beta with update-self. No beta or stable success claims without real rendered pixels; never disable Chromium sandbox on WordPress.

= 1.4.0-beta.6 =
* Published: 2026-12-09 16:35:35 UTC.
* Bundle Chrome for Testing headless-shell with its Linux NSS, GLib, NSPR and other non-glibc dependencies directly inside the verified official GitHub plugin ZIP; these run ON the WordPress server without Cloudflare Browser Rendering or another screenshot service.
* Build against Ubuntu 22.04 for a conservative GLIBC compatibility baseline, include SHA-256 library manifest and license notices, and set LD_LIBRARY_PATH only on the short-lived local Chromium child process.
* Return only sanitized missing library SONAME diagnostics without disclosing signed preview URLs or private host paths. Do not bypass the Chromium sandbox; verify real native Divi 5 PNG screenshots on Hostinger after installation using the built-in self-updater.

= 1.4.0-beta.5 =
* Published: 2026-12-09 16:18:30 UTC.
* Classify on-host Chromium failures by sandbox restriction, missing shared library, incompatible GLIBC, binary format, execution denial, crash handler or process limits; return bounded machine-readable errors for Hostinger diagnosis.
* Never reveal browser stderr, signed draft preview URLs or private host paths to MCP clients. Do not disable Chromium sandbox or use any external screenshot provider.
* Re-run desktop/mobile real PNG tests on a native-only Awwwards draft after installing the official beta through the plugin's own GitHub updater.

= 1.4.0-beta.4 =
* Published: 2026-12-09 14:37:21 UTC.
* Automatically repair Chromium executable permissions when an MCP screenshot is requested; no manual WordPress Settings visit or shell access is needed.
* Add local_browser diagnostics to get-status showing OS architecture, PHP process availability, binary presence/executability and a concise reason code, without leaking any internal paths or credentials.
* Reject symlink executables and keep the browser strictly inside the plugin installation on the WordPress server. Never fall back to external browser services or end-user browser screenshots.

= 1.4.0-beta.3 =
* Published: 2026-12-09 14:22:58 UTC.
* Bundle real Chromium headless-shell inside the official GitHub plugin release ZIP and capture viewport PNG on the SAME WordPress server, not from an external service or the end user's browser.
* Add Tools > MCP Preview Studio for desktop/tablet/mobile draft PNG captures rendered by the local WordPress-server Chromium, not in an iframe or the visitor's browser. Show on-host binary/process permissions in Settings > MCP Bridge.
* Remove external browser/Cloudflare Rendering token setup and native user screen-sharing screenshot fallback completely.
* Choose a verified Awwwards winner randomly for every Divi page-creation QA and replicate it using ONLY native Divi 5 modules/design controls: no Code module, custom HTML/CSS/JS or layout shortcodes.
* Require matching, substantive entries in readme.txt and CHANGELOG.md before each beta or stable release and require Hostinger draft Divi/WooCommerce verification.
* Publish the verified beta for installation via the plugin's existing GitHub update-self channel, then perform real Hostinger QA before calling beta validated or promoting stable.
* Report an explicit unavailable/unsupported result when hosting blocks the local Chromium process, or when JPEG/full-page capture is requested; never simulate browser pixels.

= 1.4.0-beta.2 =
* Published: 2026-12-09 13:06:25 UTC.
* Add acknowledged weekly heartbeat with bounded retries, safe lifecycle/version-change telemetry and coarse MCP outcome counters.
* Add diagnostic delivery status and manual test in Settings > MCP Bridge, opt-out queue purge and Cloudflare D1 collector support.

= 1.4.0-beta.1 =
* Published: 2026-12-09 11:16:34 UTC.
* Identify the actual installed beta number or stable version in the WordPress dashboard, independently of the selected update channel.
* Let each WordPress user inherit or restrict personal MCP delegation from Tools > MCP permissions without granting extra WordPress permissions.
* Recheck live delegated user permission limits on each MCP Ability call.

= 1.3.0 =
* Published: 2026-12-08 20:40:01 UTC.
* Support stable-only and beta-inclusive GitHub release channels for WordPress and MCP self-updates.
* Report connected WordPress site URL, host and MCP OAuth endpoint through get-status.
* Add permission-gated, read-only WooCommerce product list/get Abilities.
* Add real Divi 5 and WooCommerce CI smoke tests with WordPress version upgrade coverage and runtime module discovery fixes.

= 1.2.0 =
* Published: 2026-08-31 23:07:56 UTC.
* Add the read-only `divi-screenshot` MCP ability and hosting-supplied `ScreenshotEngineInterface` for real frontend pixel rendering.
* Keep server-side `divi-render` separate from real raster capture and fail explicitly with `render_engine_unavailable` when no compatible engine exists.
* Restrict screenshot targets to WordPress-generated same-site URLs, add short-lived signed preview authorization, and validate returned image bytes/dimensions/limits.
* Add `capabilities.screenshot` and bump the negotiated clean-break descriptor API to `1.2.0-alpha.1`.
* Commit `composer.lock` as the authoritative dependency graph and make normal CI/release installation deterministic.
* Replace the disconnected OAuth hardcoded SHA check with lock-derived trusted-repository/reference verification.
* Add `Dependency Integrity`, `composer audit --locked`, lock immutability verification, and GitHub Dependency Review.

= 1.1.1 =
* Published: 2026-08-31 18:24:44 UTC.
* Fix generic Divi Custom Attributes to use native `module.decoration.attributes.<breakpoint>.value.attributes` record lists.
* Preserve unrelated records while merging/updating/removing by `(name,targetElement)`.
* Require exact runtime-discovered responsive paths and explicit runtime-proven state paths.

= 1.1.0 =
* Published: 2026-08-31 02:16:50 UTC.
* Add generic runtime registry discovery and capability fingerprints.
* Add snapshot-bound generic native validation/mutation for runtime-proven paths, responsive/state values, presets, and semantic Custom Attributes.
* Add server-side Divi render and basic markup inspection.

= 1.0.0 =
* Published: 2026-08-30 23:52:42 UTC.
* Add the clean-break runtime/document API with runtime/module describe, document get, validate, and mutate abilities.
* Add normalized snapshot handles and stale-token rejection for atomic mutation batches.
* Discover compatible Divi modules from the active runtime without a static vendor catalog.

= 0.4.0 =
* Published: 2026-08-30 21:33:57 UTC.
* Add recursive native Divi 5 module insertion with runtime-validated parent/child relationships.

= 0.3.2 =
* Published: 2026-08-30 21:00:30 UTC.
* Correct parameterless Divi module catalog Ability registration.

= 0.3.1 =
* Published: 2026-08-30 20:48:47 UTC.
* Accept null input for parameterless Divi module catalog callbacks.

= 0.3.0 =
* Published: 2026-08-30 20:38:04 UTC.
* Add native Divi module discovery, insert/delete/move/duplicate and guarded block-tree editing.

= 0.2.2 =
* Published: 2026-08-30 15:39:31 UTC.
* Preserve site or multisite plugin activation state during MCP self-updates.

= 0.2.1 =
* Published: 2026-08-30 15:02:11 UTC.
* Reject unsupported Divi shortcode conversion fallback when authoring native layouts.

= 0.2.0 =
* Published: 2026-08-30 13:57:50 UTC.
* Introduce native Divi 5 authoring over MCP.

= 0.1.9 =
* Published: 2026-08-30 12:25:17 UTC.
* Fix RFC 9728 live-status discovery and OAuth metadata caching.

= 0.1.8 =
* Published: 2026-08-30 11:00:27 UTC.
* Correct ChatGPT OAuth token exchange and exact protected-resource validation.

= 0.1.7 =
* Published: 2026-08-30 10:41:33 UTC.
* Repair WordPress MCP tools/list discovery registration timing.

= 0.1.6 =
* Published: 2026-08-30 10:12:53 UTC.
* Add OAuth private_key_jwt support and discovery metadata (later revised).

= 0.1.5 =
* Published: 2026-08-30 02:20:14 UTC.
* Fix ChatGPT Client ID Metadata Document authentication compatibility.

= 0.1.4 =
* Published: 2026-08-30 01:40:27 UTC.
* Introduce OAuth MCP endpoint, PKCE S256, refresh-token rotation and revocation.

= 0.1.3 =
* Published: 2026-08-29 23:40:46 UTC.
* First separately published GitHub plugin release: WordPress Abilities/MCP bootstrap, GitHub updater, telemetry controls and MCP self-update.

Versions 0.1.0, 0.1.1 and 0.1.2 were development milestones included in 0.1.3, not separate published GitHub plugin releases. See CHANGELOG.md for their implementation notes and docs/release-history.md for the complete timestamped GitHub release inventory.
