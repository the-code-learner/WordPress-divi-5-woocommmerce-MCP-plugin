<p align="center">
  <img src="./assets/repository-banner.svg" alt="WordPress-divi-5-woocommmerce-MCP-plugin — repository banner" width="100%" />
</p>

# MCP Bridge for Divi 5 and WooCommerce

A WordPress plugin that exposes controlled WordPress and Divi 5 capabilities to MCP clients through the WordPress Abilities API and the official `wordpress/mcp-adapter` bridge.

The primary Divi surface is the **clean-break Runtime + Document API**: runtime-driven discovery, normalized document reads, dry-run validation, atomic semantic/native mutation, server-side render inspection, and an optional real-pixel screenshot ability.

> **Plugin development version:** `1.4.0-beta.106` (the site may run an older published beta)  
> **Clean-break API generation:** `clean-break-1`  
> **Clean-break API version:** `1.2.0-alpha.1`  
> **Primary API:** `clean-break-runtime-document+generic-runtime-bridge`

## Requirements

- WordPress **6.9+** because the plugin uses the core Abilities API.
- PHP **7.4+**.
- Divi 5 for Divi runtime discovery and native authoring. Divi is detected at runtime and is not bundled.
- WooCommerce is optional and detected at runtime; it is not bundled.
- Composer is required for development builds. Production release ZIPs include the required PHP dependencies.

## Installation

Install the production asset from a tagged GitHub Release:

```text
mcp-bridge-for-divi-woocommerce.zip
```

Upload it through **Plugins > Add New > Upload Plugin** in WordPress, install, and activate it.

For a development checkout:

```bash
composer install
```

A source checkout is not the distributable package. Production builds are created by `scripts/build-zip.sh` after installing the locked production dependencies.

## Current beta capabilities and release status

**Beta.106 candidate (not published):** run a fixed, no-physical-RAM on-host virtual address-space diagnostic (bucketed resource limits plus 32/16 GiB and 256 MiB transient `PROT_NONE` reservations) to test whether shared-hosting address-space restrictions explain the deliberate `INT3` reached in Chromium beta105. A successful transient mmap test cannot exclude Chromium-specific alignment or initialization failure.


**Beta.105 (published 2026-12-10 16:31:09 UTC; installed and tested on Hostinger):** test whether the signal-time file mapping is Chromium itself. The GNU private loader may expose the main PIE with an empty ELF name, which beta.104 skipped. Capture its fixed `main-program` mapping and independently cross-check the actual `chrome-headless-shell` name in the kernel maps before exposing a relative instruction offset. A matched result is a diagnostic runtime correlation, not an assertion that the uninstrumented process has the same fault.


**Beta.104 verified on Hostinger:** released 10 December 2026 at 15:52:49 UTC and installed through the WordPress updater. Administrator-only, private GNU `LD_AUDIT` diagnostics returned a bounded 24-event ring, ending at `activity consistent` following `libmd.so.0` registration; `la_preinit` was not reached. Signal-time `/proc/self/maps` found a file mapping, but no verified module/offset was exposed. This is **not proof** that `libmd` or `libgpg-error` caused SIGTRAP. Chromium remains unusable for real browser previews on Hostinger; independent Go and Dompdf/GD CSS-subset fallbacks continue working.

**Latest published beta: 1.4.0-beta.104**, released 10 December 2026 at 15:52:49 UTC and installed on Hostinger using the built-in WordPress updater. The instrumented loader intercepted a kernel SIGTRAP after registering 55 ELF images but did not match the fault address to a tracked image. Neither the last registered libmd nor the previously traced libgpg-error is proven responsible. Administrator-only on-host tests prove that the private-loader `dlopen` initializations of `libgpg-error.so.0`, `libgcrypt.so.20` and `libglib-2.0.so.0` each pass in isolation. Chromium 159 still exits with `local_browser_sigtrap` before `--version` completes, and beta.101 reports `ptrace_denied` on Hostinger; this is **not** a successful real browser screenshot. Static `DT_NEEDED` origin is `chrome-headless-shell → libdbus-1.so.3 → libsystemd.so.0 → libgcrypt.so.20 → libgpg-error.so.0`, confirming normal dependency loading rather than evidence of an error callback. The failure point within full Chromium startup is still unknown. Go and Dompdf/GD still produce native Divi CSS-subset PNGs from editable test post 231 (Go 390×1588, PHP GD 390×800). The last stable plugin release is **1.3.0**. GitHub beta labels do not establish visual screenshot compatibility with every hosting environment.

- **Installed build and delegated permissions:** Settings → MCP Bridge identifies the actual installed version and numbered beta independently of the selected update channel. Tools → MCP permissions allows each logged-in WordPress user to inherit or further restrict their native WordPress capabilities for all MCP clients authenticated as that user. The plugin cannot grant new permissions; no separate per-client OAuth permission profile or per-action admin approval is required.
- **Telemetry:** bounded, pseudonymous, opt-out-capable lifecycle and diagnostic events complement the acknowledged weekly heartbeat. Settings → MCP Bridge reports confirmation, pending events, delivery state and the administrator test. A separate Cloudflare Worker receives telemetry; **it never renders pages or captures screenshots**. See [telemetry design](docs/telemetry-events-beta.md).
- **Local browser diagnostics:** official beta ZIPs bundle Chrome for Testing headless-shell plus a private runtime on the WordPress host. The administrator-only `divi-browser-diagnostics` ability probes local browser startup and the private ELF loader without sending pages to an external browser. Hostinger beta.91 reports `local_browser_sigtrap` before any real screenshot pixels despite successful bundled loader, ELF verification, dependency-list and glibc self-test probes. The failure is now isolated beyond dependency loading but is not yet resolved. The server-side Divi renderer works, but browser visual acceptance remains blocked. See [browser QA](docs/local-browser-and-release-qa.md).


**Three on-host renderers in development (PR #90, NOT yet released):** Chromium remains the only real frontend screenshot engine. The explicit `divi-go-css-preview` Ability uses a hash-verified on-host Go HTML/CSS subset executable where process launching is permitted; `divi-php-css-preview` uses Dompdf/GD inside PHP with no child process where GD and DOM are available. Both use a bounded, offline projection of native Divi design attributes and cannot reproduce the actual full site CSS, JavaScript, assets or theme header/footer. The existing PHP/zlib wireframe remains the emergency diagnostic fallback. They are never silently substituted for a failed `divi-screenshot`. Read [renderer architecture](docs/three-renderer-architecture.md) and [PR #90](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/pull/90). Hostinger remains on beta95 until official publication and updater installation.

The new **`divi-wireframe-preview`** MCP Ability (Base64-encoded PNG for generic MCP JSON transport) and WordPress Preview Studio fallback (raw PNG) create *structural schematics* with PHP/zlib even if Chromium cannot start. These are visually watermarked as **NOT screenshots** and cannot be used to pass real-pixel responsive QA. They do not download external assets, execute PHP code from content, or interpret CSS. The real Chromium screenshot API remains separate.

**Beta.95 narrow-screen text fit:** The on-host PHP visual approximation now wraps longer native Divi headlines within the actual module/column width instead of letting text overprint the adjacent column or run outside the phone viewport. This is still a non-browser, fixed-glyph approximation and is never real screenshot QA. 

**Beta.94 corrective release:** A live Hostinger PNG exposed missing content in beta93's approximation, because native Divi 5 `content` and `button` are **root-level attribute groups**, not children of `module`. Beta94 fixes text, button labels and selected typography mappings with real-shape tests. This is still only a PHP visual approximation and no Chromium screenshot acceptance. 

**Beta.93 fallback:** `divi-layout-approximation` is a separate, permission-gated MCP Ability that returns JSON-safe Base64 PNG approximating native Divi 5 sections, responsive row/column arrangement, selected text and colors; Tools → MCP Preview Studio offers it as a clearly labelled on-host PHP mode and uses it after a failed Chromium screenshot. The original structural wireframe remains available. Neither PNG is an actual screenshot, CSS/JS execution, DOM inspection or visual QA proof. The Chromium admin diagnostic additionally reads only narrow PHP worker kernel indicators (seccomp, no-new-privs and userns toggle when exposed), without claiming the kernel caused SIGTRAP.

### Complete chronological release history

The [published release inventory](docs/release-history.md) lists the **39 verified GitHub plugin releases through beta.99**, in **reverse chronological order by actual UTC publication time** (newest first), including previously omitted `0.1.9`, `0.2.0`, `0.2.1`, and all `1.4.0-beta.1` through `beta.10` plus `beta.90`.

The published December 2026 sequence is **beta.99 → beta.98 → beta.97 → beta.96 → beta.95 → beta.94 → beta.93 → beta.92 → beta.91 → beta.90 → beta.10 → beta.9 → beta.8 → beta.7 → beta.6 → beta.5 → beta.4 → beta.3 → beta.2 → beta.1**, newest first (beta.99 published 2026-12-10 12:32:37 UTC). GitHub's automatic release listing can place `beta.10` below `beta.2`, which is not the publication chronology. The plugin updater selects the highest *semantic version* independently of this historical display ordering.

Full release-by-release technical notes are in [CHANGELOG.md](CHANGELOG.md). The `ci-divi-5.20.1` asset is an external Divi CI fixture and is not one of the 39 published plugin versions. Versions 0.1.0–0.1.2 were development milestones included in the first separately published `v0.1.3`.

## MCP endpoint and OAuth

The OAuth MCP endpoint is:

```text
/wp-json/mcp/mcp-oauth-server
```

OAuth uses Authorization Code with PKCE S256, bearer access tokens, rotating refresh tokens, revocation, issuer/resource binding, and protected-resource discovery. OAuth is enabled only when the canonical WordPress Site Address uses HTTPS.

WordPress usernames, Application Passwords, bearer tokens, refresh tokens, authorization codes, and other credentials must not be embedded in MCP server URLs.

## Current abilities

### Status and updates

- `divi5-woocommerce-mcp/get-status`
- `divi5-woocommerce-mcp/get-update-status`
- `divi5-woocommerce-mcp/update-self`

The self-update path is restricted to this plugin and its selected official GitHub release channel (stable-only by default, or latest including beta). `update-self` requires the live WordPress `update_plugins` capability, the user's MCP permission ceiling and an exact expected version. Since beta.90, candidate selection uses semantic version comparison rather than alphabetic tag order.

### Runtime and registry discovery

- `divi5-woocommerce-mcp/divi-runtime-describe`
- `divi5-woocommerce-mcp/divi-runtime-list-registries`
- `divi5-woocommerce-mcp/divi-runtime-describe-registry`
- `divi5-woocommerce-mcp/divi-module-describe`

Runtime capabilities are derived from the active Divi installation. Unknown systems remain `unknown`; the plugin does not infer support merely from product or field names.

### Snapshot-bound document authoring

- `divi5-woocommerce-mcp/divi-document-get`
- `divi5-woocommerce-mcp/divi-document-validate`
- `divi5-woocommerce-mcp/divi-document-mutate`
- `divi5-woocommerce-mcp/divi-document-native-validate`
- `divi5-woocommerce-mcp/divi-document-native-mutate`

Document reads return a SHA-256 `document_token` for optimistic concurrency. Validation and mutation are bound to that exact snapshot. Stale tokens are rejected instead of applying a plan to changed content.

Writes are intentionally conservative:

- normal Divi mutation is limited to `draft`, `pending`, or `auto-draft` content;
- complete batches are validated before one persistence operation;
- arbitrary nested native paths are rejected unless runtime metadata or a narrow Divi adapter contract proves the location;
- responsive writes require an exact runtime-discovered persisted path for the requested breakpoint;
- state writes require an explicit runtime-proven native state path;
- unsafe event-handler Custom Attributes are rejected;
- wrapper class/id and safe Custom Attributes use verified Divi 5 native storage.

### Server-side render inspection

- `divi5-woocommerce-mcp/divi-render`

`divi-render` executes WordPress/Divi server-side block rendering and can report markup, classes, IDs, inline CSS, warnings, and basic selector matches. It does **not** claim to provide browser layout, computed-style cascades, dimensions, or interactive-state execution.

### Real-pixel screenshot ability

- `divi5-woocommerce-mcp/divi-screenshot`
- `divi5-woocommerce-mcp/divi-wireframe-preview` — PHP-only structural hierarchy PNG, clearly not a screenshot.
- `divi5-woocommerce-mcp/divi-browser-diagnostics` (administrator-only)

The `divi-screenshot` contract originated in 1.2.0 and requires actual browser-rendered frontend pixels, never reconstructed pixels from `do_blocks()`, DOM parsing, GD, Imagick or PDF layout. Starting with **1.4.0-beta.3**, the official release ZIP **does bundle Chromium headless-shell**, running inside the WordPress hosting environment. Later betas added portable shared libraries, private GNU loader/GLIBC and safe local startup diagnostics. No Cloudflare browser rendering, SaaS screenshot API or visitor browser is used.

The bundled local implementation currently supports **viewport PNG only**. JPEG and automatic full-page capture are unavailable for the bundled engine. A compatible externally installed local engine may implement the `ScreenshotEngineInterface` filter, but remote browser services are excluded from project scope. Chromium startup remains dependent on hosting process/kernel constraints; on the tested Hostinger installation beta.90 fails with `local_browser_sigtrap`, so **real screenshot output has not passed Hostinger acceptance testing**. Server-side `divi-render` remains distinct and does not provide computed browser styles.

The caller supplies a WordPress `post_id`, not an arbitrary URL. The plugin checks same-site host/port, signs non-public preview access with short-lived HMAC tied to the post, user, target and expiry, and validates returned PNG data and dimensions before MCP transport.

See [local browser and acceptance](docs/local-browser-and-release-qa.md) and [screenshot security contract](docs/divi-screenshot.md).

### Legacy compatibility abilities

The earlier v0.4 path-oriented abilities remain available as compatibility shims, including layout inspection, constrained save/update, module discovery/schema inspection, native insertion, delete, move, and duplicate operations. New integrations should prefer the clean-break runtime/document surface.

## Dependency integrity and reproducible builds

`composer.lock` is committed and is the authoritative dependency graph for CI and releases. Normal CI and production builds use `composer install`; they do not float dependencies with `composer update`.

The dedicated **Dependency Integrity** check:

1. requires `composer.lock`;
2. runs `composer validate --strict`;
3. installs the locked dependency graph;
4. verifies `wp-media/mcp-oauth` provenance and installed revision against the lock;
5. runs `composer audit --locked`;
6. verifies installation did not mutate the lock.

The OAuth integrity validator has no independent hard-coded expected commit. It verifies that the lock points to the trusted `wp-media/mcp-oauth` Git repository and that Composer installed exactly the revision recorded in the lock.

Pull requests also run GitHub **Dependency Review** with `fail-on-severity: high`.

An intentional dependency update therefore requires an explicit lock update in a reviewed commit; a moving development branch cannot silently change the dependency installed by CI or a release build.

## Build and CI

The main quality workflow covers:

- deterministic Composer installation;
- version consistency;
- PHP syntax;
- WordPress Coding Standards;
- PHPUnit;
- production dependency installation;
- distributable ZIP build and content verification;
- WordPress Plugin Check;
- distributable artifact upload.

Run the core checks locally with:

```bash
composer install
composer validate --strict
composer run validate-oauth-dependency
composer audit --locked
composer run validate-version
composer run lint:syntax
composer run lint
composer run test
```

Build the production ZIP with:

```bash
./scripts/build-zip.sh
```

The resulting asset is:

```text
build/mcp-bridge-for-divi-woocommerce.zip
```

Development-only files such as `.github/`, tests, scripts, local tooling configuration, dependency caches, and `node_modules` are excluded from the distributable.

## Release process

The project uses numbered semantic versions, including prerelease suffixes such as `1.4.0-beta.90`. Version metadata in `src/Version.php`, the main plugin header and `readme.txt` must match.

1. Changes are reviewed through a pull request and pass dependency, PHP, WordPress Plugin Check and integration checks.
2. The verified change is merged to `main`.
3. Both independent **CI** and **WordPress/Divi 5/WooCommerce integration** workflows must succeed on the **exact same `main` commit**.
4. The guarded publication workflow verifies the commit and version, builds the browser-including plugin ZIP from locked dependencies, and publishes the matching GitHub Release if it does not already exist.
5. The installed WordPress site uses the plugin's **built-in updater** to install an official eligible release; beta releases require separate real-host visual acceptance and must not be presented as stable before that acceptance.

GitHub may list some beta tags alphabetically instead of chronologically. Publication chronology lives in [release-history.md](docs/release-history.md); update eligibility follows validated semantic version ordering.

## Architecture and safety boundaries

The plugin is self-contained for its core MCP operation:

- PHP + WordPress APIs on the server;
- WordPress Abilities API as the capability registry;
- official `wordpress/mcp-adapter` package as the MCP bridge;
- Jetpack Autoloader to reduce dependency-version conflicts;
- runtime-derived Divi module and registry introspection rather than a static vendor catalog;
- WordPress block parsing/serialization for normalized reads and atomic persistence.

The plugin is not a generic SQL console, arbitrary PHP executor, arbitrary filesystem writer, generic URL fetcher, or unrestricted publishing surface. Publishing remains separate from draft editing.

Version 1.2.0 is not presented as a complete Visual Builder replacement. Design-variable/relative-color CRUD, complete authoritative state/preset/provider registries, Theme Builder/global systems, publish workflows, and browser computed-style inspection remain future work or runtime-dependent capabilities.

## Telemetry and WordPress.org handoff

During the temporary GitHub-distribution phase, usage telemetry and automatic fatal-error reporting are separate administrator settings under **Settings > MCP Bridge** and can be disabled independently.

Before WordPress.org submission, the repository still requires the documented handoff work: telemetry/error reporting must be reviewed and changed to explicit opt-in as required by current directory policy, the final WordPress.org slug/contributor must be set, and the temporary GitHub updater/Update URI must be removed from the WordPress.org package path.

The WordPress.org deployment workflow remains guarded and disabled unless the repository is explicitly configured after approval.

## Documentation

- [Scope completo M0–M6 (decisioni approvate)](docs/full-wordpress-control-mcp-scope.md): WordPress, Divi 5, WooCommerce e filesystem; permessi solo per utente WordPress, senza approvazioni aggiuntive per azione.

- [`docs/clean-break-runtime-document-foundation.md`](docs/clean-break-runtime-document-foundation.md) — clean-break runtime/document architecture.
- [`docs/divi-screenshot.md`](docs/divi-screenshot.md) — real-pixel screenshot renderer contract and security model.
- [`CHANGELOG.md`](CHANGELOG.md) — release history.
- [`SECURITY.md`](SECURITY.md) — security policy and reporting.

## License

GPL-2.0-or-later.
