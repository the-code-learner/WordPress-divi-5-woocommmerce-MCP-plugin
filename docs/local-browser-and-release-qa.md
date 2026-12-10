# Local WordPress browser rendering and release acceptance

> **Current status snapshot, 11 December 2026:** this long document preserves
> QA notes for individual prior betas; the old beta.90–95 troubleshooting
> steps are *not* instructions to downgrade or reinstall a development site.
> The authorized Hostinger installation reports **beta.108**.
> `divi-browser-diagnostics` still reports Chromium
> `local_browser_sigtrap` before `--version`; soft/hard
> `RLIMIT_AS` is **2–4 GiB**. A fixed on-host mmap diagnostic captured
> 32 GiB `ENOMEM` failures; static binary analysis corroborates a
> `PartitionAlloc` intentional `INT3` failure path. **No true browser
> PNG has passed**. Separately, current Go and PHP Dompdf/GD CSS-subset
> preview abilities returned real on-host PNGs for Divi draft #231.
> Refer to [current host compatibility and safe gates](chromium-compatibility-status.md)
> before using any experimental Chromium source build.


## 1.4.0-beta.95 — keep PHP approximate text inside column and mobile viewport

Visual inspection of Hostinger's real beta94 `divi-layout-approximation` PNG for post 231 (390×800 and 768×800) confirmed native Divi content and button labels are now present, and red/black section colors are correct. However, the long native section headline `WE MAKE BRANDS IMPOSSIBLE TO IGNORE.` was drawn beyond the bounding column, particularly on the phone-width image, because the tiny PHP font renderer clipped only at the whole image edge, not within the assigned module card.

Beta95 calculates safe line lengths from the **actual column width and the fixed six-pixel glyph advance**. It wraps words into at most two lines, truncates when necessary, and signals `content_clipped`; button text and image placeholders remain one line and bounded. These are geometric safety measures in an **approximate-only PHP preview**, not CSS font wrapping or browser layout. Do not mark visual fidelity accepted until a real beta95 PNG confirms titles no longer overdraw column edges on Hostinger mobile/tablet/desktop.

The real Chromium on-host sandbox, browser process, `divi-screenshot` contract and Hostinger `local_browser_sigtrap` diagnostic are unchanged. Strict on-host-only processing and updater-only deployments still apply.

## 1.4.0-beta.94 — correct real Divi content mapping after Hostinger image inspection

Hostinger beta93 returned valid layout approximation PNGs at 390×800, 768×800 and 1440×800; the raw images showed red/black section backgrounds and column geometry, but **generic text/button placeholders** instead of the real Divi copy. This is a genuine beta93 defect missed by tests whose fixture mistakenly nested `content` and `button` under `module`.

Actual Divi 5 attributes use distinct top-level groups: `attrs.module` contains module metadata/section styling, while `attrs.content.innerContent.desktop.value`, `attrs.content.decoration.bodyFont.body.font` and `attrs.button.innerContent.desktop.value.text` contain text/button copy and selected font attributes. Beta94 corrects those paths and adds tests using that actual shape. Text, font/color and button results must be visually inspected again on the installed Hostinger beta94 before declaring PHP approximation functional beyond structural blocks. No arbitrary CSS/JS execution, remote image download or external screenshot provider.

On Hostinger beta93, browser diagnostics still reported SIGTRAP on Chromium `--version` even though loader version, ELF verification, ELF dependencies and private-glibc probes passed. PHP process indicators were `php_seccomp_mode=0`, `php_no_new_privs=true`, and `kernel_userns_enabled=null`. Those are **PHP worker observations** only. Chromium startup root cause remains undetermined; unchanged real screenshot QA stays blocked.

## 1.4.0-beta.93 — portable native-layout approximation and PHP hosting indicators

### Independent PHP approximation (not browser pixels)

The separate `divi-layout-approximation` read-only MCP Ability uses the actual WordPress `parse_blocks()` native Divi 5 attributes. It samples section background colors, selected text and button content, text colors and sizes, basic percentage row widths and **phone/desktop column arrangement** into a bounded server-side RGB PNG using only core PHP and zlib. It returns JSON-safe `image_base64`, `preview_kind: layout_approximation`, `visual_fidelity: approximate_only` and `is_browser_screenshot: false`. There are **zero remote requests, CSS executions, JavaScript calls, GD/Imagick dependencies or subprocesses**. Unsupported CSS, fonts, media and interactive visual states are never approximated as exact.

In Tools → MCP Preview Studio the new distinct PHP layout mode is available alongside the old block-hierarchy wireframe and real Chromium screenshot. When Chromium fails, the page displays the **original browser failure plus a labelled PHP approximation**, never a real screenshot. Actual `divi-screenshot` remains unchanged, the PHP approximation never implements `ScreenshotEngineInterface`, and stable promotion continues to require real responsive browser PNGs.

Performance and security boundaries: 1 MiB source post limit, authenticated `edit_post` and per-user permission ceilings, size 240–1600×320–1200, at most 12 sections, eight rows per section, four columns per row and seven direct children per column, 4 MiB compressed PNG and finite render height. White-listed RGB hex literals and numeric pixels/percentages only; no arbitrary CSS declarations or URL parsing.

### Chromium SIGTRAP hypothesis investigation

Beta92 Hostinger already proved private GNU loader starts, verifies ELF and lists all dependencies, and matched private glibc self-test passes; actual Chromium `--version` and fixed raster still fail `local_browser_sigtrap` before any browser pixels. Beta93 additionally records only fixed, sanitized PHP worker indicators in `hosting_constraints`: `php_seccomp_mode` (0/1/2 or null), `php_no_new_privs`, `kernel_userns_enabled`, process-functions availability and scratch writeability. These indicators describe **the PHP process and optional kernel toggle**, not the Chromium child, and do **not** establish SIGTRAP root cause. The production Chromium sandbox stays enabled; no external browser, root setup, network request, arbitrary command or private process logs are involved.

### QA checklist

- Run PHPUnit exact PNG CRC/base64 JSON, responsive column selection, safe attribute parsing and no-media-fetch tests.
- Run the pinned WordPress/Divi/WooCommerce integration and CI on the same merged commit.
- Install official beta93 release ZIP through `update-self(expected_version:1.4.0-beta.93)` only.
- On actual Hostinger site, request `divi-layout-approximation` for post 231 at 390×800, 768×800 and 1440×800; verify `success=true`, PNG signature, explicit non-screenshot metadata and no transport error.
- Repeat `divi-browser-diagnostics` and actual `divi-screenshot` on phone and desktop. If SIGTRAP persists, record sanitized indicators in issue #78 and leave stable visual acceptance blocked.

## 1.4.0-beta.92 — corrected PHP wireframe MCP image transport

Real Hostinger beta.91 diagnostic results: local Chromium version startup and explicit private-loader Chromium startup both fail with `local_browser_sigtrap` and no stderr; loader version, ELF `--verify`, private shared-library dependency listing (`--list`) and matched private glibc self-test **all pass**. This narrows the failure to Chromium initialization after dependency resolution; it does not prove a specific kernel restriction or justify removing sandbox protection.

The initial beta.91 `divi-wireframe-preview` Ability returned raw PNG bytes, which is correct for the WordPress Preview Studio AJAX binary response and for **direct MCP image content**. But the official generic `mcp-adapter/execute-ability` tool first nests the Ability output in its `{success, data}` JSON wrapper, where raw PNG contains invalid UTF-8. On real Hostinger beta.91, this was exposed as an internal MCP tool failure despite correctly registered schemas.

Beta.92 preserves the native post/edit permission checks and the bounded same-host PHP PNG raster but adds a **JSON-safe MCP wireframe transport**: `image_base64` with `encoding: base64`, `mimeType: image/png`, `image_byte_size`, `preview_kind: structural_wireframe`, and `is_browser_screenshot: false`. The real PNG remains available directly from the authenticated WordPress Preview Studio. Consumers decode `image_base64` before displaying it. The generic wrapper is now strictly JSON serializable, with an explicit regression test for exact decoded PNG equality and image metadata. The real `divi-screenshot` contract remains unchanged: PHP schematics never satisfy pixel-accurate or Awwwards visual QA.

## 1.4.0-beta.91 — on-host browser probes and PHP-only fallback

**Track A: real browser.** The administrator-only `divi-browser-diagnostics` ability still starts exactly the bundled Chrome binary with its production ELF interpreter. If `chrome-headless-shell --version` fails, it now checks (a) matching private GNU loader startup, (b) ELF verification, (c) dependency closure using private `ld-linux --library-path ... --list` (which does not enter Chromium), (d) a matched bundled glibc self-test under that loader, and (e) actual direct-loader Chromium startup. Outputs are bounded status/error enums; neither raw logs nor private paths, page URLs, command arguments, or user content are exposed. These probes are diagnostic only. Chromium production sandbox flags are unchanged, and there is no remote browser.

**Track B: PHP-only structural fallback.** The new `divi5-woocommerce-mcp/divi-wireframe-preview` read-only Ability uses the current user's edit permission and personal MCP ceiling, WordPress `parse_blocks()`, and a bounded PHP scanline/PNG encoder using `gzcompress()`. This renders a hierarchy diagram of real native Divi blocks, labelled **structural-only, NOT a screenshot**, in a fixed PNG viewport. No `proc_open`, browser binary, GD, Imagick, PDF renderer or external HTTP request is used. It is limited to 64 nodes, seven nesting levels, max 1600×1200 pixels and 4 MiB compressed PNG. If PHP zlib is unavailable, it fails honestly with `php_zlib_unavailable`.

**WordPress dashboard:** Tools → MCP Preview Studio provides an explicit PHP schematic fallback, and automatically displays it with a persistent explanation if the real Chromium screenshot request fails. It never silently claims to be a screenshot or changes the existing `divi-screenshot` real-pixel contract.

**Honest QA boundary:** structural schematics cannot reproduce CSS, flexible columns, absolute positioning, media, typography or interactive Divi states. Real responsive visual tests, Awwwards comparisons and stable acceptance still require valid *browser* screenshots on the actual WordPress hosting installation. A future, separately marked partial HTML/CSS renderer can improve fallback fidelity, but cannot truthfully replace Blink.

## 1.4.0-beta.90 — diagnostics plus semantic updater recovery

The beta.10 private loader diagnostics are included unchanged in beta.90, which is the Hostinger self-update-compatible transition release. Beta.10 could not be installed on Hostinger through the old first-release GitHub strategy because the GitHub list placed beta.10 behind beta.9; the new strategy in beta.90 uses semantic version selection. Real image QA must be re-run against the actually installed beta.90.

## 1.4.0-beta.10 — isolate startup before raster

Live Hostinger beta.9 successfully updated through `update-self`, but even a **plain local bundled Chromium `--version`** terminated with `local_browser_sigtrap`. Because no HTML/CSS or renderer launch is needed for `--version`, the result does not justify attributing the crash to a page, responsive breakpoint or Chromium sandbox without additional evidence.

On beta.10, the same administrator-only, argument-free `divi-browser-diagnostics` ability first runs `chromium --version`; if it fails, it performs three independent fixed probes: the **bundled GNU loader's own `--version`**, private loader `--verify` of the fixed Chromium ELF binary, and explicit private `ld-linux --library-path <bundled-runtime-libs> <bundled-chromium> --version`. Only the actual on-host bundled files are executable targets. No user-supplied path, URL, shell command or external browser is accepted.

The response contains fixed failure codes, whether each stage passed, an optional boolean indicating private stderr presence, and a conservative `failure_scope` enum. It does not expose raw stdout/stderr, library paths or signed WordPress previews. The direct-loader probe is **diagnostic only**, not a runtime screenshot substitute: Chromium's subprocess identity may differ when launched as a loader argument. Normal pixel capture remains unchanged and sandboxed.

## 1.4.0-beta.9 — private two-stage diagnostic

The administrator-only MCP ability `divi5-woocommerce-mcp/divi-browser-diagnostics` runs two real commands **on the WordPress host** with the exact bundled private ELF runtime: first `chrome-headless-shell --version`, then an inert hard-coded data-document screenshot at 390×360. The latter uses the production sandbox, never `--no-sandbox`. The output is a safe `version_probe` and `raster_probe` status/error enum and validated dimensions. The tool has **no parameters**, never accepts external URLs or executable paths, never returns raw stderr or captured pixels, and requires the WordPress `manage_options` capability under the user's MCP ceiling.

The live 1.4.0-beta.8 screenshot of draft 231 failed with `local_browser_sigtrap` despite the binary/loader readiness signals; this is NOT proof of a particular sandbox cause. Running this diagnostic on beta.9 distinguishes an ELF/startup failure from raster startup. If its inert raster probe passes while draft capture fails, investigate authenticated preview/network behavior separately. If the inert probe fails, do not claim visual acceptance or automatically remove Chromium sandbox protections.

## Private GNU loader and GLIBC since 1.4.0-beta.7

On hosts with older system GLIBC, copying more libraries is insufficient:
Chrome's ELF interpreter still loads the hosting system's libc. To avoid any
global configuration changes, the verified official GitHub release ZIP ships
a **matching GNU `ld-linux-x86-64.so.2`, `libc.so.6`, and required runtime
libraries** from the pinned Ubuntu 22.04 release builder.

The plugin starts its short-lived Chromium child process via the exact
private ELF interpreter with `--library-path` pointing exclusively at
the plugin's `runtime-libs` directory. This is a supported GNU dynamic
linker interface. **The WordPress/PHP process does not load or replace
GLIBC**, no package manager/SSH/system-wide `LD_LIBRARY_PATH` is used,
and no external browser or screenshot service is involved.

CI validates actual screenshots using these libraries in both the build
host and an **isolated Ubuntu 20.04 container (older host GLIBC)** with
the network disabled. Only the disposable container CI test permits
`--no-sandbox` because it runs as root; that flag is never used in
WordPress screenshots. A target hosting kernel may still deny Chromium
sandbox/user namespaces or impose memory/process quotas. Such failures
are reported accurately, not bypassed.

## Portable on-host dependencies since 1.4.0-beta.6

The officially published GitHub ZIP includes both the pinned Chrome for Testing
headless-shell executable and a dependency closure of Linux shared libraries.
The release workflow copies verified build-host libraries from Ubuntu 22.04
into the browser's private `runtime-libs/` directory, with SHA-256 manifest
and available copyright notices. The PHP renderer passes `LD_LIBRARY_PATH`
to **only the local Chromium child process**. There is no runtime download,
package installation, SSH setup, external renderer, or browser sharing.

The beta6 package did not include glibc or the dynamic loader; since
beta7, those two components are included and **isolated in the Chromium
child process**, without changing the loader/libc used by PHP. The Chromium
sandbox remains enabled. Therefore older glibc, user namespace restrictions,
or kernel resource policies can still prevent Chromium starting on some
hosting platforms. The plugin reports explicit failures rather than faking
screenshots or silently disabling security protections. If a library is
unavailable, the MCP error message may show **only the ELF SONAME** (e.g.
`libnss3.so`), not private stderr, signed draft URLs, or host filesystem paths.
A package is only considered working once real PNG pixels are validated on
the target WordPress host, not merely when the executable exists.

## What the plugin contains

The **official GitHub release ZIP** bundles **Chrome for Testing headless-shell**, a real HTML/CSS/JavaScript browser engine built by Google. PHP uses an argument-array `proc_open` call to start that browser on the **SAME host where WordPress is installed**. Neither Cloudflare Browser Rendering nor another screenshot SaaS, external browser server, API key, browser-sharing permission or user browser process is involved in automated captures.

The official release build obtains a pinned upstream Chromium package during trusted CI *before distribution*; the WordPress updater receives it as part of the one normal plugin ZIP. During runtime, the screenshot engine never downloads a browser, launches a process on another machine, or makes a request to an external screenshot provider.

- The current plugin ZIP includes the Linux x86_64 executable. Other platforms are not yet supported; the dashboard must show that limitation.
- PHP must allow `proc_open`, the file must be executable, Linux must supply the required browser shared libraries and the browser sandbox must be permitted. These are **non-negotiable OS/hosting constraints**; bundling Chromium eliminates manual installation but cannot override kernel/host permissions.
- WordPress can attempt to restore the executable bit after plugin updates, but cannot enable functions disabled by PHP policy. Sandboxing is **not** turned off automatically.
- Rendering runs with a random mode-0700 scratch directory under the PHP system temp path, bounded timeout, strict HTTPS same-site URL validation, no shell interpolation, image-size validation and automatic cleanup. Screenshot pixels are returned directly through MCP or a nonce-protected WordPress admin request. Files are not written to the public Media Library.
- The initial local Chrome CLI implementation supports **fixed viewport PNG only**. Requests for JPEG or full-page PNG return explicit unsupported codes until a genuine CDP-based implementation is available.

## User workflow — no server configuration

1. Update the plugin by its already-installed GitHub release updater (stable/latest beta), or through the `divi5-woocommerce-mcp/update-self` Ability with an exact `expected_version`. Never manually upload a development ZIP to the connected Hostinger QA site.
2. Open **WordPress Dashboard → Settings → MCP Bridge**. The browser diagnostics show OS architecture, whether the Chromium executable was bundled, whether WordPress can run it and whether PHP exposes `proc_open`. All metadata is local.
3. Go to **Tools → MCP Preview Studio** and select an editable Divi/WordPress/WooCommerce draft. WordPress immediately asks the **bundled on-host Chromium** for a PNG and displays the returned image; the user’s browser only displays the finished PNG. Change to 1440px desktop, 768px tablet or 390px mobile to recapture locally, or press **Capture screenshot** to refresh. There is NO frontend iframe, browser-user screen-sharing or browser-based capture.
4. MCP agents can call `divi-screenshot` with `post_id`, `width`, `height`, `full_page=false` and `format=png`. For an unpublished draft the plugin creates a short-lived signed same-site preview URL; that URL never appears in the public MCP response.
5. The tool must report screenshots unavailable instead of pretending that `divi-render` HTML or an end-user tab screenshot came from the on-host engine.
6. If the on-host binary cannot start on Hostinger, use the diagnostics to document the limitation. Changing PHP/web server settings or calling an off-host screenshot service is **not** an allowed silent fallback.

## Hostinger smoke checks for every beta/stable candidate

The official beta is published via GitHub only after CI and ephemeral WordPress integration pass. Then install that beta on the connected Hostinger environment **using the existing plugin self-updater only**, and validate its exact version. Beta releases may be identified as unverified until this happens. Stable promotion requires completed version-specific Hostinger acceptance evidence.

The live smoke consists of a randomized Awwwards-inspired **native Divi-only draft**, native Section/Row/Column/Heading/Text/Image/Button authoring (no Code/HTML/CSS/JS), mobile/desktop screenshots compared with source, draft WooCommerce product, draft cart and checkout pages, no live orders or assignments, and Theme Builder only where a safe API exists. Unavailable screenshot output is a failure, not a pass.

## Mandatory randomized Awwwards visual challenge — every page-creation test

**The Divi page test is NOT a generic landing-page smoke.** For every beta and stable candidate (and every disposable WordPress integration run), the agent must randomly choose a real Awwwards entry, inspect its design, and **attempt to recreate it as closely as possible using only registered native Divi 5 Visual Builder modules and their built-in controls**.

1. Run `php scripts/select-awwwards-reference.php` immediately before building the test page. This securely chooses one of the source-verified Awwwards entries in `docs/awwwards-qa-reference-pool.json`. Record the entire random selection object (nonce, index, URL, source name, pool version). Do not cherry-pick or reroll a challenging selection.
2. Open that **specific** Awwwards entry, its screenshot and, when possible, the original live site. Inspect at least its hero, navigation, typography, palette, main sections, imagery, responsive behavior and interactions. If the selected source is inaccessible, document why and stop or make an explicit failed test report; never silently replace it with a convenient generic theme.
3. Create a uniquely named WordPress page with `post_status=draft`. Discover the actual registered Divi 5 module catalog and supported design controls via MCP; build the design with native Section, Row, Column, Heading, Text, Image, Button, Gallery and other **genuine** Divi modules. Use Divi responsive settings and native design attributes; each visual part should map to a real module.
4. **Strictly forbidden:** Divi Code / Fullwidth Code modules; WordPress Custom HTML, HTML blocks, custom CSS, CSS classes containing handcrafted layout CSS, inline `style`, JavaScript, scripts/iframes, embedded SVG/XML, custom shortcodes that construct the page, manually authored HTML layout in Text modules, external widgets, and another page builder. Even a small fragment of handcrafted HTML/CSS/JS used to make the page look correct invalidates this test. Standard text formatting generated by the Divi native editor is acceptable, but no raw inserted markup.
5. Read the resulting **real** Gutenberg/Divi block tree from WordPress or `divi-get-layout`; audit every native block name and Text module contents. The report lists each used `divi/*` module, validates draft status, and explicitly records six false flags: `code_module_used`, `custom_html_used`, `custom_css_used`, `custom_js_used`, `layout_shortcodes_used`, and `text_module_markup_used`.
6. Compare **reference versus own draft preview** at desktop and mobile widths using actual browser screenshots, not just `divi-render` HTML. Review placement, crop, spacing, font scale, colors, hierarchy, responsiveness and missing elements. Document what was replicated and what is impossible with available Divi-native controls. Genuine GSAP/WebGL, complex infinite menus and custom gesture effects cannot be called replicated when no equivalent built-in Divi module exists.
7. Save a version-bound QA report under `docs/release-acceptance/<version>.json` with `awwwards_native_recreation`: the selector's `selection_method`, `selection_nonce`, `selection_index`, `pool_version`, `awwwards_url`, `reference_name`; `native_modules` inventory; `draft_status_verified`, `reference_visual_inspected`, `desktop_visual_compared`, `mobile_visual_compared` all true; `design_comparison_notes` (50+ characters), `unreplicated_features` array, plus the six explicit false flags above. The release acceptance checker recomputes the random choice from the public nonce and rejects missing or forbidden evidence.

The random reference pool is a rotating list of verified Awwwards winners, **not** a library of arbitrary inspirations. No proprietary Awwwards screenshots, commercial logos, or copyrighted site assets should be repackaged into the plugin or published as new assets without rights clearance. The test stays a private WordPress draft. An authentic attempt with documented limitations is better than declaring pixel-perfect imitation without evidence.

### First real Hostinger attempt — 2026-12-09

Randomly selected from current Awwwards references: [Kiss Branding](https://www.awwwards.com/sites/kiss-branding), SOTD Dec 3, 2026. Awwwards records the red `#D30000` and black `#000000` palette and an experimental menu; its entry and a live-site look were inspected.

- Created draft WordPress page **231**, titled "MCP QA · Awwwards Random 2026-12-09 · Kiss Branding · Divi 5 ONLY".
- Built 30 native Divi 5 blocks in four sections, with red/black section backgrounds, native typography and responsive layout values; no Code/Fullwidth Code blocks or raw Text markup.
- Read the exact block tree and confirmed only `divi/placeholder`, `divi/section`, `divi/row`, `divi/column`, `divi/text` and `divi/button`; zero forbidden nodes or raw HTML content; draft persistence and server-side rendering succeeded without warnings.
- Real draft screenshot returned `render_engine_unavailable`; **visual fidelity remains unverified, so the complete Awwwards screenshot acceptance has not passed**.
- This pre-protocol manual random selection is historical evidence only. Future releases must use and record the cryptographic selector nonce.

### Quick preview test

1. Create a test WordPress page as **draft**, never publish it; write a native Divi 5 Section > Row > Column > Text block tree.
2. Call `divi-get-layout` and assert native blocks and draft status.
3. Call `divi-render` and verify successful HTML render with no warnings.
4. Call `divi-screenshot` with `{"post_id": 221, "width": 1280, "height": 720, "full_page": false, "format": "png"}` (replace 221 with the current fixture ID).
5. Pass only if the reply contains `success=true`, `mimeType=image/png`, `image_width=1280`, `image_height=720` and real image bytes that can be decoded as PNG. Repeat at 390 px and with `full_page=true`. Inspect mobile/desktop screenshots for layout overflow and missing assets.
6. If the result is `render_engine_unavailable`, `render_provider_rate_limited`, an invalid image, an unauthorized response or any other error, mark **screenshot acceptance failed**. Do not silently substitute `divi-render`.

The signed preview URL is generated privately by the plugin and has a short expiry; do not log it or copy it to a ticket or public release note.

## Hostinger smoke checks for **every** beta and stable candidate

A GitHub Actions ephemeral WordPress integration run is necessary but **not** equivalent to Hostinger live acceptance. Test the exact ZIP/commit on the connected Hostinger environment before publishing each GitHub Release. Retest after installing the published release. Keep all fixtures in **draft** or **pending** and do not touch live checkout settings or customer data.

| Check | Required acceptance evidence |
| --- | --- |
| Installation/upgrade | Installed plugin version equals the candidate, correct beta/stable identity, plugin active and MCP OAuth endpoint reachable; previous release upgrades without deactivation. |
| Divi 5 page — Awwwards challenge | Randomly select and study an actual Awwwards winner using the recorded selector; recreate its distinctive design in a dated draft using **only native Divi 5 modules/design controls**, audit the exact module tree to reject Code/HTML/CSS/JS/shortcodes, and compare reference vs desktop/mobile renders. A generic Section/Row/Text demo is insufficient. |
| Theme Builder | Validate only if an actual Theme Builder API is available. If absent, record **not supported / not tested**, never claim success. Do not modify the active global template as a substitute. |
| WooCommerce product | Create a unique SKU simple product with `status=draft`, read through WooCommerce and the MCP product Abilities; never publish or generate real orders. |
| WooCommerce cart and checkout | Create **separate draft** cart/checkout pages with the real WooCommerce shortcodes/blocks; read them back and verify draft status, without replacing the live WooCommerce page assignments. |
| Screenshot | Run real browser screenshot on the new Divi draft at desktop and mobile widths; validate image bytes, dimensions and preview contents. A renderer-unavailable result is a **fail** for a release that promises screenshots. |
| Regression | Check WordPress, Divi 5 and WooCommerce versions, permissions, errors, MCP capabilities, update checks and whether private fixtures remained unpublished. |
| Changelog | Exact release version has at least two substantive change bullets in BOTH `CHANGELOG.md` and `readme.txt`. Run `composer run validate-version`. |

For each candidate, store a dated QA report identifying: version, Git commit SHA/ZIP hash, site (hostname only), plugin/Divi/WooCommerce versions, test IDs, result per check, screenshot pixel dimensions and any blocking errors. No secrets, signed preview URLs, customer data or access tokens should appear in the report.

**Two-phase publication rule:** Beta packages are published only after CI and independent ephemeral Divi/WooCommerce checks, with explicit **Hostinger QA pending** release notes. The connected Hostinger QA installation must then update that exact beta **using only its built-in MCP `update-self(expected_version)` ability**, not a manually uploaded ZIP. Run all live draft, screenshot, Theme Builder availability, WooCommerce and Awwwards checks immediately after installing; a missing/failed image keeps the beta **unverified**, prohibits stable promotion, and must be reported. Stable production releases continue to require full version-matched Hostinger acceptance before publishing. It is not acceptable to label a server-side `divi-render` response as a screenshot or a normal draft page as a verified Theme Builder template.

## Hostinger acceptance on 2026-12-09

MCP authenticated against `mediumturquoise-starling-563163.hostingersite.com`. Initial live tests ran on installed v1.3.0; the site was then successfully upgraded through the plugin's `update-self` Ability to **v1.4.0-beta.1**, and `get-status` confirmed `installed_release_type=beta`, `installed_beta_number=1`, `selected_update_channel=latest`.

- Draft Divi page ID **221**: native Section/Row/Column/Text/Button (five blocks) saved, read back and rendered with no warnings.
- Draft WooCommerce product ID **222**: SKU `MCP-QA-20261209`, read successfully through the plugin's product Ability.
- WooCommerce cart and checkout draft pages **223** and **224**: created, without changing production page assignments.
- Screenshot on draft ID 221: returned **`render_engine_unavailable`**, both before and after the beta. This is a genuine failed pixel-capture acceptance check, not a pass.
- No Theme Builder API was exposed by the connected plugin/Hostinger custom post types. Theme Builder write acceptance remains untested.

The above checks **do not** approve beta.3 for release, and should not be copied as passing evidence for a later version.