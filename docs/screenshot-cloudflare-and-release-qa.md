# Real preview screenshots and release acceptance (Divi 5 / WooCommerce)

## Easiest setup: remote browser included in the WordPress plugin

Install/upgrade **MCP Bridge for Divi 5 and WooCommerce** through its own built-in GitHub release updater (stable/latest beta), just like normal WordPress updates. **Do not upload a development ZIP manually for the Hostinger acceptance site.**

The remote browser client is built into the plugin. Chromium itself runs on Cloudflare, not on PHP shared hosting. No local browser installation is attempted and the WordPress host needs no SSH, Node.js, Playwright, Docker or Chromium binaries.

1. Open **WordPress Dashboard → Settings → MCP Bridge → Remote browser — guided connection**.
2. In your own Cloudflare account, create an API token limited to **Browser Rendering: Edit** for the selected account. Paste the account's 32-character ID and token into the WordPress form. The plugin never shows the token after submission.
3. Click **Connect remote browser**. Credentials are encrypted with AES-256-GCM using keys derived from your WordPress site salts, stored in a non-autoloaded WordPress option and are not sent to MCP, telemetry, browser JavaScript or public page content.
4. Click **Test connection and PNG**. The plugin tests its *public homepage*, not a private draft, and only reports success if the provider returns real 390×320 PNG bytes. If Cloudflare returns 429 or 401/403, WordPress displays a specific diagnostic, not false success.
5. Open **Tools → MCP Preview Studio**, select an editable draft and click **Capture screenshot**. Desktop/tablet/mobile captures are delivered directly to the logged-in user as PNG, not uploaded publicly. The same browser engine is available to the MCP \`divi-screenshot\` Ability, including short-lived authorized draft previews.
6. **Disconnect browser** from the same settings screen to delete the encrypted credential. For advanced administrators, existing \`wp-config.php\` constants still work and take precedence over dashboard settings.

The browser service is an optional paid/limited third-party Cloudflare capability. The plugin does **not** create a Cloudflare account or silently expose a shared developer token; each WordPress administrator connects their own account and explicitly authorizes external draft processing. The fallback in-page preview and user-approved local tab capture remain usable even when the remote service is unconfigured or over quota.

## Live browser preview in WordPress (works even without Cloudflare)

In the WordPress dashboard, navigate to **Tools > MCP Preview Studio**, or follow the "Open browser preview studio" link under **Settings > MCP Bridge**.

1. Select the editable draft. The preview loads through WordPress's own authenticated \`get_preview_post_link()\` URL in a same-origin iframe. Only posts you may edit are selectable; the endpoint does not publish posts, bypass a login or expose a signed server-side URL.
2. Switch between **Desktop 1440px**, **Tablet 768px**, and **Mobile 390px**, or open the same authenticated preview in a normal browser tab. The iframe is actual browser rendering (real CSS and Divi frontend), not reconstructed HTML.
3. Refresh the iframe after editing the native Divi modules. The iframe must display the latest **saved** draft; it does not show unsaved edits inside the Divi Visual Builder.
4. Without a configured backend, press **Capture selected browser tab to PNG** to activate your browser's explicit screen/window/tab chooser. Open the full frontend preview first and select **that tab**; the resulting PNG can be downloaded locally without a server upload. This is a **manual capture**, not a substitute for unattended MCP pixel verification.
5. If the optional screenshot engine is configured, press **Capture screenshot**. This sends a same-origin, nonce-checked authenticated POST to WordPress admin-ajax and returns only real verified PNG bytes. The browser displays the result without sending it to the WordPress media library or storing private drafts publicly.
6. Without a configured backend, the preview viewer is still fully usable; screenshot generation is accurately labeled unavailable. This interactive viewer is not sufficient for autonomous AI visual-diff verification: unattended MCP needs the separate pixel renderer.

**Security:** A local user must have \`read\` and \`edit_post\` permissions. The iframe is restricted to the same scheme, host and port; direct URL access is protected by WordPress login, not by an external screenshot service. A screenshot requires the same permissions plus a WordPress AJAX nonce. Never place preview screenshots into public \`wp-content/uploads\` without independent explicit authorization.

## Screenshot backend

The \`divi-screenshot\` MCP Ability does **not** make a fake raster image from HTML. It needs real browser pixels. Host integrations can inject a \`ScreenshotEngineInterface\` through the \`divi5_woocommerce_mcp_screenshot_engine\` filter. From version 1.4.0-beta.3 there is also an opt-in Cloudflare Browser Rendering integration.

The site administrator must add the following **server-side constants** to \`wp-config.php\` (above WordPress bootstrapping); do **not** put values in Git, an MCP request, a page, a theme or a chat log:

\`\`\`php
define( 'DIVI5_WC_MCP_CF_ACCOUNT_ID', getenv( 'DIVI_MCP_CF_ACCOUNT_ID' ) );
define( 'DIVI5_WC_MCP_CF_API_TOKEN', getenv( 'DIVI_MCP_CF_API_TOKEN' ) );
\`\`\`

The example assumes environment variables have already been configured securely by the host. A Cloudflare API token must have the minimum Browser Rendering permission needed for screenshots on the selected account. Without these values, the plugin truthfully returns \`render_engine_unavailable\`; \`divi-render\` still supports HTML inspection.

When this backend is enabled, Cloudflare processes WordPress-generated same-site preview URLs, including private draft markup and assets. This is **external data processing** of previews; enable it only when the site's content and privacy policy permit such processing. The plugin never includes tokens in MCP output or telemetry.

The implementation requests Cloudflare's documented \`POST /accounts/{account_id}/browser-rendering/screenshot\` API with a fixed HTTPS endpoint, zero cache TTL, a bounded viewport, a 30-second timeout, PNG or JPEG output and the existing renderer's 25 MiB/image-dimension checks. It does not expose an arbitrary URL or website crawler to MCP callers. Errors such as \`render_provider_unauthorized\` and \`render_provider_rate_limited\` are returned without leaking provider response bodies.

## Mandatory randomized Awwwards visual challenge — every page-creation test

**The Divi page test is NOT a generic landing-page smoke.** For every beta and stable candidate (and every disposable WordPress integration run), the agent must randomly choose a real Awwwards entry, inspect its design, and **attempt to recreate it as closely as possible using only registered native Divi 5 Visual Builder modules and their built-in controls**.

1. Run \`php scripts/select-awwwards-reference.php\` immediately before building the test page. This securely chooses one of the source-verified Awwwards entries in \`docs/awwwards-qa-reference-pool.json\`. Record the entire random selection object (nonce, index, URL, source name, pool version). Do not cherry-pick or reroll a challenging selection.
2. Open that **specific** Awwwards entry, its screenshot and, when possible, the original live site. Inspect at least its hero, navigation, typography, palette, main sections, imagery, responsive behavior and interactions. If the selected source is inaccessible, document why and stop or make an explicit failed test report; never silently replace it with a convenient generic theme.
3. Create a uniquely named WordPress page with \`post_status=draft\`. Discover the actual registered Divi 5 module catalog and supported design controls via MCP; build the design with native Section, Row, Column, Heading, Text, Image, Button, Gallery and other **genuine** Divi modules. Use Divi responsive settings and native design attributes; each visual part should map to a real module.
4. **Strictly forbidden:** Divi Code / Fullwidth Code modules; WordPress Custom HTML, HTML blocks, custom CSS, CSS classes containing handcrafted layout CSS, inline \`style\`, JavaScript, scripts/iframes, embedded SVG/XML, custom shortcodes that construct the page, manually authored HTML layout in Text modules, external widgets, and another page builder. Even a small fragment of handcrafted HTML/CSS/JS used to make the page look correct invalidates this test. Standard text formatting generated by the Divi native editor is acceptable, but no raw inserted markup.
5. Read the resulting **real** Gutenberg/Divi block tree from WordPress or \`divi-get-layout\`; audit every native block name and Text module contents. The report lists each used \`divi/*\` module, validates draft status, and explicitly records six false flags: \`code_module_used\`, \`custom_html_used\`, \`custom_css_used\`, \`custom_js_used\`, \`layout_shortcodes_used\`, and \`text_module_markup_used\`.
6. Compare **reference versus own draft preview** at desktop and mobile widths using actual browser screenshots, not just \`divi-render\` HTML. Review placement, crop, spacing, font scale, colors, hierarchy, responsiveness and missing elements. Document what was replicated and what is impossible with available Divi-native controls. Genuine GSAP/WebGL, complex infinite menus and custom gesture effects cannot be called replicated when no equivalent built-in Divi module exists.
7. Save a version-bound QA report under \`docs/release-acceptance/<version>.json\` with \`awwwards_native_recreation\`: the selector's \`selection_method\`, \`selection_nonce\`, \`selection_index\`, \`pool_version\`, \`awwwards_url\`, \`reference_name\`; \`native_modules\` inventory; \`draft_status_verified\`, \`reference_visual_inspected\`, \`desktop_visual_compared\`, \`mobile_visual_compared\` all true; \`design_comparison_notes\` (50+ characters), \`unreplicated_features\` array, plus the six explicit false flags above. The release acceptance checker recomputes the random choice from the public nonce and rejects missing or forbidden evidence.

The random reference pool is a rotating list of verified Awwwards winners, **not** a library of arbitrary inspirations. No proprietary Awwwards screenshots, commercial logos, or copyrighted site assets should be repackaged into the plugin or published as new assets without rights clearance. The test stays a private WordPress draft. An authentic attempt with documented limitations is better than declaring pixel-perfect imitation without evidence.

### First real Hostinger attempt — 2026-12-09

Randomly selected from six current Awwwards references: [Kiss Branding](https://www.awwwards.com/sites/kiss-branding), SOTD Dec 3, 2026. Awwwards records the red \`#D30000\` and black \`#000000\` palette and an experimental menu; its entry and a live-site look were inspected.

- Created draft WordPress page **231**, titled "MCP QA · Awwwards Random 2026-12-09 · Kiss Branding · Divi 5 ONLY".
- Built 30 native Divi 5 blocks in four sections, with red/black section backgrounds, native typography and responsive layout values; no Code/Fullwidth Code blocks or raw Text markup.
- Read the exact block tree and confirmed only \`divi/placeholder\`, \`divi/section\`, \`divi/row\`, \`divi/column\`, \`divi/text\` and \`divi/button\`; zero forbidden nodes or raw HTML content; draft persistence and server-side rendering succeeded without warnings.
- Real draft screenshot returned \`render_engine_unavailable\`; **visual fidelity remains unverified, so the complete Awwwards screenshot acceptance has not passed**.
- This pre-protocol manual random selection is historical evidence only. Future releases must use and record the cryptographic selector nonce.

### Quick preview test

1. Create a test WordPress page as **draft**, never publish it; write a native Divi 5 Section > Row > Column > Text block tree.
2. Call \`divi-get-layout\` and assert native blocks and draft status.
3. Call \`divi-render\` and verify successful HTML render with no warnings.
4. Call \`divi-screenshot\` with \`{"post_id": 221, "width": 1280, "height": 720, "full_page": false, "format": "png"}\` (replace 221 with the current fixture ID).
5. Pass only if the reply contains \`success=true\`, \`mimeType=image/png\`, \`image_width=1280\`, \`image_height=720\` and real image bytes that can be decoded as PNG. Repeat at 390 px and with \`full_page=true\`. Inspect mobile/desktop screenshots for layout overflow and missing assets.
6. If the result is \`render_engine_unavailable\`, \`render_provider_rate_limited\`, an invalid image, an unauthorized response or any other error, mark **screenshot acceptance failed**. Do not silently substitute \`divi-render\`.

The signed preview URL is generated privately by the plugin and has a short expiry; do not log it or copy it to a ticket or public release note.

## Hostinger smoke checks for **every** beta and stable candidate

A GitHub Actions ephemeral WordPress integration run is necessary but **not** equivalent to Hostinger live acceptance. Test the exact ZIP/commit on the connected Hostinger environment before publishing each GitHub Release. Retest after installing the published release. Keep all fixtures in **draft** or **pending** and do not touch live checkout settings or customer data.

| Check | Required acceptance evidence |
| --- | --- |
| Installation/upgrade | Installed plugin version equals the candidate, correct beta/stable identity, plugin active and MCP OAuth endpoint reachable; previous release upgrades without deactivation. |
| Divi 5 page — Awwwards challenge | Randomly select and study an actual Awwwards winner using the recorded selector; recreate its distinctive design in a dated draft using **only native Divi 5 modules/design controls**, audit the exact module tree to reject Code/HTML/CSS/JS/shortcodes, and compare reference vs desktop/mobile renders. A generic Section/Row/Text demo is insufficient. |
| Theme Builder | Validate only if an actual Theme Builder API is available. If absent, record **not supported / not tested**, never claim success. Do not modify the active global template as a substitute. |
| WooCommerce product | Create a unique SKU simple product with \`status=draft\`, read through WooCommerce and the MCP product Abilities; never publish or generate real orders. |
| WooCommerce cart and checkout | Create **separate draft** cart/checkout pages with the real WooCommerce shortcodes/blocks; read them back and verify draft status, without replacing the live WooCommerce page assignments. |
| Screenshot | Run real browser screenshot on the new Divi draft at desktop and mobile widths; validate image bytes, dimensions and preview contents. A renderer-unavailable result is a **fail** for a release that promises screenshots. |
| Regression | Check WordPress, Divi 5 and WooCommerce versions, permissions, errors, MCP capabilities, update checks and whether private fixtures remained unpublished. |
| Changelog | Exact release version has at least two substantive change bullets in BOTH \`CHANGELOG.md\` and \`readme.txt\`. Run \`composer run validate-version\`. |

For each candidate, store a dated QA report identifying: version, Git commit SHA/ZIP hash, site (hostname only), plugin/Divi/WooCommerce versions, test IDs, result per check, screenshot pixel dimensions and any blocking errors. No secrets, signed preview URLs, customer data or access tokens should appear in the report.

**Two-phase publication rule:** Beta packages are published only after CI and independent ephemeral Divi/WooCommerce checks, with explicit **Hostinger QA pending** release notes. The connected Hostinger QA installation must then update that exact beta **using only its built-in MCP `update-self(expected_version)` ability**, not a manually uploaded ZIP. Run all live draft, screenshot, Theme Builder availability, WooCommerce and Awwwards checks immediately after installing; a missing/failed image keeps the beta **unverified**, prohibits stable promotion, and must be reported. Stable production releases continue to require full version-matched Hostinger acceptance before publishing. It is not acceptable to label a server-side \`divi-render\` response as a screenshot or a normal draft page as a verified Theme Builder template.

## Hostinger acceptance on 2026-12-09

MCP authenticated against \`mediumturquoise-starling-563163.hostingersite.com\`. Initial live tests ran on installed v1.3.0; the site was then successfully upgraded through the plugin's \`update-self\` Ability to **v1.4.0-beta.1**, and \`get-status\` confirmed \`installed_release_type=beta\`, \`installed_beta_number=1\`, \`selected_update_channel=latest\`.

- Draft Divi page ID **221**: native Section/Row/Column/Text/Button (five blocks) saved, read back and rendered with no warnings.
- Draft WooCommerce product ID **222**: SKU \`MCP-QA-20261209\`, read successfully through the plugin's product Ability.
- WooCommerce cart and checkout draft pages **223** and **224**: created, without changing production page assignments.
- Screenshot on draft ID 221: returned **\`render_engine_unavailable\`**, both before and after the beta. This is a genuine failed pixel-capture acceptance check, not a pass.
- No Theme Builder API was exposed by the connected plugin/Hostinger custom post types. Theme Builder write acceptance remains untested.

The above checks **do not** approve beta.3 for release, and should not be copied as passing evidence for a later version.