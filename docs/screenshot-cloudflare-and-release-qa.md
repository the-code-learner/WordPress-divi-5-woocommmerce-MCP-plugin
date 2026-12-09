# Real preview screenshots and release acceptance (Divi 5 / WooCommerce)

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
| Divi 5 page | Create a unique dated draft page, write native Section/Row/Column/Text/Button via MCP, read it back; assert post remains draft and server render succeeds. |
| Theme Builder | Validate only if an actual Theme Builder API is available. If absent, record **not supported / not tested**, never claim success. Do not modify the active global template as a substitute. |
| WooCommerce product | Create a unique SKU simple product with \`status=draft\`, read through WooCommerce and the MCP product Abilities; never publish or generate real orders. |
| WooCommerce cart and checkout | Create **separate draft** cart/checkout pages with the real WooCommerce shortcodes/blocks; read them back and verify draft status, without replacing the live WooCommerce page assignments. |
| Screenshot | Run real browser screenshot on the new Divi draft at desktop and mobile widths; validate image bytes, dimensions and preview contents. A renderer-unavailable result is a **fail** for a release that promises screenshots. |
| Regression | Check WordPress, Divi 5 and WooCommerce versions, permissions, errors, MCP capabilities, update checks and whether private fixtures remained unpublished. |
| Changelog | Exact release version has at least two substantive change bullets in BOTH \`CHANGELOG.md\` and \`readme.txt\`. Run \`composer run validate-version\`. |

For each candidate, store a dated QA report identifying: version, Git commit SHA/ZIP hash, site (hostname only), plugin/Divi/WooCommerce versions, test IDs, result per check, screenshot pixel dimensions and any blocking errors. No secrets, signed preview URLs, customer data or access tokens should appear in the report.

**Publication rule:** if the required checks fail or their evidence cannot be verified, do not publish a stable/beta release. Fix and rerun validation. It is not acceptable to label a server-side \`divi-render\` response as a screenshot or a normal draft page as a verified Theme Builder template.

## Hostinger acceptance on 2026-12-09

MCP authenticated against \`mediumturquoise-starling-563163.hostingersite.com\`. Initial live tests ran on installed v1.3.0; the site was then successfully upgraded through the plugin's \`update-self\` Ability to **v1.4.0-beta.1**, and \`get-status\` confirmed \`installed_release_type=beta\`, \`installed_beta_number=1\`, \`selected_update_channel=latest\`.

- Draft Divi page ID **221**: native Section/Row/Column/Text/Button (five blocks) saved, read back and rendered with no warnings.
- Draft WooCommerce product ID **222**: SKU \`MCP-QA-20261209\`, read successfully through the plugin's product Ability.
- WooCommerce cart and checkout draft pages **223** and **224**: created, without changing production page assignments.
- Screenshot on draft ID 221: returned **\`render_engine_unavailable\`**, both before and after the beta. This is a genuine failed pixel-capture acceptance check, not a pass.
- No Theme Builder API was exposed by the connected plugin/Hostinger custom post types. Theme Builder write acceptance remains untested.

The above checks **do not** approve beta.3 for release, and should not be copied as passing evidence for a later version.