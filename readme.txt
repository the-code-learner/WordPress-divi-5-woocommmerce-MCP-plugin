=== MCP Bridge for Divi 5 and WooCommerce ===
Contributors: TODO-wordpress-org-username
Tags: mcp, divi, woocommerce, ai, automation
Requires at least: 6.9
Tested up to: 7.2
Stable tag: 1.4.0-beta.90
Requires PHP: 7.4
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Secure MCP access for WordPress with runtime-driven Divi 5 authoring, OAuth, reproducible dependencies, server-side render inspection, and optional real-pixel screenshots.

== Description ==

MCP Bridge for Divi 5 and WooCommerce builds on the WordPress Abilities API and the official WordPress MCP Adapter.

On the development branch after v1.3.0, delegated access permissions are re-evaluated for the authenticated WordPress user on each MCP Ability call and on direct callbacks. The read-only `get-access-profile` Ability reports that current user's WordPress capabilities without granting privileges. Permissions follow the authorized WordPress user and any optional restrictions they choose under Tools > MCP permissions; no separate per-OAuth-client permission profiles or extra approval gate on each action is required.

Version 1.4.0-beta.2 adds bounded, pseudonymous telemetry events for plugin, WordPress, Divi and WooCommerce version changes, plugin lifecycle/crashes and coarse grouped MCP successes/failures. The existing weekly heartbeat now tracks HTTP acknowledgment and bounded retries. Settings > MCP Bridge shows last confirmed heartbeat, pending events, delivery status and an admin-only test. Usage telemetry opt-out purges queued usage events. No customer/user/site content or credentials are intentionally sent by the new event path. Requires a separate Cloudflare Worker before releasing the beta; see docs/telemetry-events-beta.md.

Version 1.4.0-beta.90 fixes the GitHub updater's lexical beta ordering by selecting the highest validated semantic release. It is the self-update-compatible bridge above beta.9 and includes beta.10's private loader probes. Version 1.4.0-beta.10 introduces extra private ELF loader-stage diagnostics for crashes occurring before Chromium can report its version; the results are privacy-safe and remain entirely on the hosting server. Hostinger visual QA is still required. Version 1.4.0-beta.9 adds an explicit administrator-only local Chromium diagnostic Ability that tests the actual installed binary's --version startup and a fixed inert PNG screenshot on the WordPress host. It differentiates loader/launch failures from sandbox/raster failures without exposing signed preview URLs, temporary files, or Chromium logs and does not disable sandbox. The existing GitHub updater remains unchanged. This beta is unverified until real Hostinger draft screenshots pass.

Version 1.4.0-beta.4 automatically restores the local Chromium executable bit during the first MCP screenshot request after WordPress updates and adds explicit local-browser diagnostics to get-status, without exposing file paths or leaving the WordPress server. This is a corrective beta following a render_engine_unavailable result on Hostinger after beta.3 installation via update-self. The browser remains entirely on-host; if PHP disables local process creation the plugin cannot bypass that restriction.

Version 1.4.0-beta.3 bundles a real local Chromium headless shell inside the official WordPress plugin release ZIP and uses PHP to render screenshots on the SAME hosting server. There are no external browser services, credentials or user-screen-capture fallbacks. If the hosting account forbids process execution or the browser sandbox, capture remains honestly unavailable. Current local implementation supports fixed viewport PNG. Release QA randomly recreates Awwwards designs using only native Divi 5 modules. See docs/local-browser-and-release-qa.md.

Version 1.4.0-beta.1 adds WordPress dashboard installed build identification, including the exact beta number and independent selected update channel, plus Tools > MCP permissions for each WordPress user. Users may inherit all native WordPress rights or restrict MCP Bridge to a selectable subset; current WordPress permissions remain an absolute upper bound and user roles are unchanged. The MCP get-status Ability exposes installed_release_type, installed_beta_number and selected_update_channel. This build is a prerelease, NOT a stable. See docs/beta-dashboard-and-permission-ceiling.md.

Version 1.3.0 introduces admin-selectable GitHub release channels: stable-only (default) or latest release including beta builds. Both the WordPress updater and MCP update Abilities honor the selected channel, reject unrelated release assets, and require an exact expected version for upgrades. The get-status MCP Ability now reports the connected WordPress site URL, hostname, WordPress installation URL and MCP OAuth endpoint. WooCommerce product catalog read Abilities (list/get) are permission-gated with manage_woocommerce; real Divi 5 and WooCommerce CI runs verify native layouts and product reads before and after the disposable WordPress 7.2 upgrade.

Version 1.2.0 adds a read-only `divi-screenshot` ability for real frontend pixels at arbitrary viewport widths. The plugin does not reconstruct screenshots from server-side HTML, DOM parsing, GD, Imagick, or PDF layout. Version 1.2.0 originally required a host-provided renderer; from beta.3, the official release ZIP bundles an actual Chromium headless-shell running ON the WordPress server without a screenshot SaaS. A successful capture requires a compatible backend renderer implementing `ScreenshotEngineInterface`; otherwise the ability returns `render_engine_unavailable`. Starting with 1.4.0-beta.3, the official GitHub release ZIP includes a Chromium headless-shell binary executed on the SAME WordPress server without contacting third-party screenshot services. Local process execution and browser sandbox support are still hosting-dependent.

Screenshot targets are generated from a WordPress `post_id`; callers cannot supply arbitrary URLs. Targets must remain on the current site's host/port. Non-published previews use short-lived HMAC authorization bound to the post, user, exact target, and expiry. Returned PNG/JPEG bytes, dimensions, format, width, total pixels, byte size, and renderer limits are validated before MCP transport.

Version 1.2.0 also makes Composer installation reproducible. `composer.lock` is the authoritative dependency graph used by CI and release builds. The OAuth integrity check derives the installed `wp-media/mcp-oauth` revision from the lock, validates trusted upstream provenance, and rejects an installed revision that differs from the lock. CI additionally runs `composer audit --locked` and GitHub Dependency Review.

Version 1.1.1 corrected the generic Divi Custom Attribute writer. Wrapper class/id remain in Divi's Advanced HTML Attributes structure, while other safe module-wrapper attributes are stored as native `{name,value,targetElement}` records under `module.decoration.attributes.<breakpoint>.value.attributes`. Responsive writes require exact runtime-discovered persisted paths and state writes fail closed unless the runtime exposes an explicit native state path.

Version 1.1.0 extended the clean-break runtime/document foundation with generic runtime registry discovery, snapshot-bound native validation/mutation, module presets when runtime evidence proves the mapping, semantic Divi Custom Attributes, and server-side render inspection.

Version 1.0.0 introduced the clean-break runtime/document foundation as the primary Divi API: runtime discovery, module introspection, normalized document snapshots, dry-run validation, atomic mutation, and optimistic concurrency through `document_token`.

Normal Divi write abilities remain restricted to draft, pending, or auto-draft content. Complete mutation batches are validated before persistence. Arbitrary nested native paths, guessed responsive/state mappings, unsafe event-handler attributes, generic filesystem writes, arbitrary SQL/PHP execution, and unrestricted publishing are not exposed.

The OAuth MCP endpoint is `/wp-json/mcp/mcp-oauth-server`. It uses Authorization Code with PKCE S256, bearer access tokens, rotating refresh tokens, revocation, issuer/resource binding, and protected-resource discovery. OAuth is enabled only when the canonical WordPress Site Address uses HTTPS.

Divi 5 and WooCommerce remain separate products and are detected at runtime; they are not bundled. WooCommerce product inspection is available as two permission-gated, read-only Abilities. Neither Ability exposes orders, customer records or WooCommerce write actions.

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
* `divi5-woocommerce-mcp/divi-screenshot` - obtain real PNG frontend pixels from the bundled on-host Chromium engine (fixed viewport, no external browser).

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

= What is the primary Divi API in version 1.2.0? =

Use the clean-break runtime/document abilities plus the generic runtime bridge: runtime/registry discovery, module describe, document get, semantic/native validate and mutate, and `divi-render`. `divi-runtime-describe` negotiates capability status from the active runtime. The older path-oriented abilities remain compatibility shims.

= Does divi-screenshot always work? =

No. The official GitHub beta.3 package bundles a local Chromium browser and attempts to execute it on the WordPress hosting server. Fixed-viewport PNG renders only if PHP can launch a compatible sandboxed process and dependencies are present. JPEG and automatic full-page capture are currently explicitly unsupported. Other modes never fabricate image pixels.

= Does the plugin bundle a browser or send pages to a screenshot SaaS? =

The official beta.3 release ZIP bundles Google Chrome for Testing headless-shell. PHP launches it on the SAME WordPress host. It does not send preview pages to any external browser or screenshot SaaS, need API credentials, or request screen-sharing from the site visitor. If hosting disallows local executable processes, a WordPress plugin cannot override that restriction.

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

No. Version 1.2.0 materially expands conservative draft-first runtime authoring and optional visual verification, but complete Design Variables/relative-color CRUD, authoritative global state/preset/provider registries, Theme Builder/global systems, publishing workflows, and browser computed-style inspection remain future or runtime-dependent work.

== Screenshots ==

The MCP `divi-screenshot` ability returns real viewport PNG image content using the on-host Chromium binary bundled with beta.3, provided the hosting server permits its execution. This section is not a WordPress.org marketing screenshot gallery.

== Changelog ==

= 1.4.0-beta.90 =
* Fix the built-in updater choosing the first eligible GitHub release by choosing the highest validated semantic version instead. This handles beta.10 after beta.9 and future beta numbers above 99.
* Keep exact official GitHub asset URL verification, stable/latest release channels, WordPress permissions, and the original self-update mechanism without custom ZIP uploads or branch/archive fallbacks.
* Include on-host ELF loader startup and verification diagnostics from beta.10; require actual Hostinger desktop/mobile PNG acceptance before calling browser previews operational.

= 1.4.0-beta.10 =
* Probe the private GNU loader executable, ELF verification and direct-loader startup of the bundled Chromium when a plain --version command fails; these probes remain completely inside the WordPress plugin.
* Return only safe stage statuses, failure-scope classifications and private stderr presence flags; never disclose signed preview URLs, raw logs, paths or executable arguments, and do not disable Chromium's sandbox.
* Retain native WordPress self-updates and require independently validated real mobile and desktop PNG output on Hostinger before confirming screenshot support.

= 1.4.0-beta.9 =
* Add administrator-only on-host Chromium preflight: first verify the bundled executable with --version, then render a real 390x360 PNG from an inert fixed document using the production sandbox unchanged.
* Return distinct safe startup/raster result codes without exposing WordPress page URLs, command-line arguments, browser logs, private installation paths, or any captured test pixels; require manage_options and the user's MCP permission ceiling.
* Preserve the plugin's existing GitHub release updater and treat real Hostinger draft page screenshots as unverified until separately validated on the installed beta.

= 1.4.0-beta.8 =
* Report precise privacy-safe local Chromium process termination signals (including SIGTRAP, SIGSYS, SIGILL, SIGSEGV, SIGKILL), with no raw logs, preview URLs, credentials or filesystem paths exposed to MCP clients.
* Recognize specific on-host ICU data, Linux seccomp, namespace sandbox, thread quotas and browser assertion failures; unknown exits indicate only the bounded status number and whether private stderr was present.
* Keep all browser rendering on the installed WordPress server without Cloudflare Browser Rendering, external screenshot SaaS, visitor screen sharing or unsafe production sandbox bypass.
* After installing beta8 only with update-self, re-test actual mobile/desktop PNG rendering of the native-only Divi draft 231 on Hostinger; do not mark screenshot QA passed unless valid PNG pixels are returned.

= 1.4.0-beta.7 =
* Bundle a genuine local Chromium headless shell, matched Ubuntu 22.04 private GNU ELF loader, GLIBC, NSS and GLib files inside the normal WordPress ZIP. No external browser, screen sharing, hosting configuration or screenshot SaaS is involved.
* Reserve Chromium's executable interpreter during the trusted GitHub build, then bind ONLY that fixed interpreter section to the installed plugin's private loader. This preserves Chromium /proc/self/exe, ICU data and subprocess launches unlike directly invoking ld-linux.
* Safely bind the bundled crash handler if present, with strict ELF64/x86-64 checks and no arbitrary executable paths. Existing WordPress PHP continues running under the host's unchanged libraries.
* Require real mobile/desktop PNG screenshots from the native Divi 5 Awwwards draft on Hostinger after installing the official beta with update-self. No beta or stable success claims without real rendered pixels; never disable Chromium sandbox on WordPress.

= 1.4.0-beta.6 =
* Bundle Chrome for Testing headless-shell with its Linux NSS, GLib, NSPR and other non-glibc dependencies directly inside the verified official GitHub plugin ZIP; these run ON the WordPress server without Cloudflare Browser Rendering or another screenshot service.
* Build against Ubuntu 22.04 for a conservative GLIBC compatibility baseline, include SHA-256 library manifest and license notices, and set LD_LIBRARY_PATH only on the short-lived local Chromium child process.
* Return only sanitized missing library SONAME diagnostics without disclosing signed preview URLs or private host paths. Do not bypass the Chromium sandbox; verify real native Divi 5 PNG screenshots on Hostinger after installation using the built-in self-updater.

= 1.4.0-beta.5 =
* Classify on-host Chromium failures by sandbox restriction, missing shared library, incompatible GLIBC, binary format, execution denial, crash handler or process limits; return bounded machine-readable errors for Hostinger diagnosis.
* Never reveal browser stderr, signed draft preview URLs or private host paths to MCP clients. Do not disable Chromium sandbox or use any external screenshot provider.
* Re-run desktop/mobile real PNG tests on a native-only Awwwards draft after installing the official beta through the plugin's own GitHub updater.

= 1.4.0-beta.4 =
* Automatically repair Chromium executable permissions when an MCP screenshot is requested; no manual WordPress Settings visit or shell access is needed.
* Add local_browser diagnostics to get-status showing OS architecture, PHP process availability, binary presence/executability and a concise reason code, without leaking any internal paths or credentials.
* Reject symlink executables and keep the browser strictly inside the plugin installation on the WordPress server. Never fall back to external browser services or end-user browser screenshots.

= 1.4.0-beta.3 =
* Bundle real Chromium headless-shell inside the official GitHub plugin release ZIP and capture viewport PNG on the SAME WordPress server, not from an external service or the end user's browser.
* Add Tools > MCP Preview Studio for desktop/tablet/mobile draft PNG captures rendered by the local WordPress-server Chromium, not in an iframe or the visitor's browser. Show on-host binary/process permissions in Settings > MCP Bridge.
* Remove external browser/Cloudflare Rendering token setup and native user screen-sharing screenshot fallback completely.
* Choose a verified Awwwards winner randomly for every Divi page-creation QA and replicate it using ONLY native Divi 5 modules/design controls: no Code module, custom HTML/CSS/JS or layout shortcodes.
* Require matching, substantive entries in readme.txt and CHANGELOG.md before each beta or stable release and require Hostinger draft Divi/WooCommerce verification.
* Publish the verified beta for installation via the plugin's existing GitHub update-self channel, then perform real Hostinger QA before calling beta validated or promoting stable.
* Report an explicit unavailable/unsupported result when hosting blocks the local Chromium process, or when JPEG/full-page capture is requested; never simulate browser pixels.

= 1.4.0-beta.2 =
* Add acknowledged weekly heartbeat with bounded retries, safe lifecycle/version-change telemetry and coarse MCP outcome counters.
* Add diagnostic delivery status and manual test in Settings > MCP Bridge, opt-out queue purge and Cloudflare D1 collector support.

= 1.4.0-beta.1 =
* Identify the actual installed beta number or stable version in the WordPress dashboard, independently of the selected update channel.
* Let each WordPress user inherit or restrict personal MCP delegation from Tools > MCP permissions without granting extra WordPress permissions.
* Recheck live delegated user permission limits on each MCP Ability call.

= 1.3.0 =
* Support stable-only and beta-inclusive GitHub release channels for WordPress and MCP self-updates.
* Report connected WordPress site URL, host and MCP OAuth endpoint through get-status.
* Add permission-gated, read-only WooCommerce product list/get Abilities.
* Add real Divi 5 and WooCommerce CI smoke tests with WordPress version upgrade coverage and runtime module discovery fixes.

= 1.2.0 =
* Add the read-only `divi-screenshot` MCP ability and hosting-supplied `ScreenshotEngineInterface` for real frontend pixel rendering.
* Keep server-side `divi-render` separate from real raster capture and fail explicitly with `render_engine_unavailable` when no compatible engine exists.
* Restrict screenshot targets to WordPress-generated same-site URLs, add short-lived signed preview authorization, and validate returned image bytes/dimensions/limits.
* Add `capabilities.screenshot` and bump the negotiated clean-break descriptor API to `1.2.0-alpha.1`.
* Commit `composer.lock` as the authoritative dependency graph and make normal CI/release installation deterministic.
* Replace the disconnected OAuth hardcoded SHA check with lock-derived trusted-repository/reference verification.
* Add `Dependency Integrity`, `composer audit --locked`, lock immutability verification, and GitHub Dependency Review.

= 1.1.1 =
* Fix generic Divi Custom Attributes to use native `module.decoration.attributes.<breakpoint>.value.attributes` record lists.
* Preserve unrelated records while merging/updating/removing by `(name,targetElement)`.
* Require exact runtime-discovered responsive paths and explicit runtime-proven state paths.

= 1.1.0 =
* Add generic runtime registry discovery and capability fingerprints.
* Add snapshot-bound generic native validation/mutation for runtime-proven paths, responsive/state values, presets, and semantic Custom Attributes.
* Add server-side Divi render and basic markup inspection.

= 1.0.0 =
* Add the clean-break runtime/document API with runtime/module describe, document get, validate, and mutate abilities.
* Add normalized snapshot handles and stale-token rejection for atomic mutation batches.
* Discover compatible Divi modules from the active runtime without a static vendor catalog.

For older release history see `CHANGELOG.md` in the GitHub repository.
