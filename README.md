<p align="center">
  <img src="./assets/repository-banner.svg" alt="WordPress-divi-5-woocommmerce-MCP-plugin — repository banner" width="100%" />
</p>

# MCP Bridge for Divi 5 and WooCommerce

A WordPress plugin that exposes controlled WordPress and Divi 5 capabilities to MCP clients through the WordPress Abilities API and the official `wordpress/mcp-adapter` bridge.

The primary Divi surface is the **clean-break Runtime + Document API**: runtime-driven discovery, normalized document reads, dry-run validation, atomic semantic/native mutation, server-side render inspection, and an optional real-pixel screenshot ability.

> **Latest published plugin release (2026-12-15):** `1.4.0-beta.154` (prerelease; stable remains `1.3.0`)  
> **Clean-break API generation:** `clean-break-1`  
> **Clean-break API version:** `1.2.0-alpha.1`  
> **Primary API:** `clean-break-runtime-document+generic-runtime-bridge`

### First workflow

On staging, read one document, identify a heading and preview a single text change with a dry run. Read the document again and confirm that the original heading is unchanged before considering a write.
[Selected changes](./docs/project-tour/changes.md)

## Requirements

- WordPress **6.9+** because the plugin uses the core Abilities API.
- PHP **7.4+**.
- Divi 5 for Divi runtime discovery and native authoring. Divi is detected at runtime and is not bundled.
- WooCommerce is optional and detected at runtime; it is not bundled.
- Composer is required for development builds. Production release ZIPs include the required PHP dependencies.

## Installation

For initial WordPress setup, OAuth connection, permission ceilings and renderer troubleshooting, follow the [installation and first connection guide](docs/installation-and-first-connection.md).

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

## Current release, deployment, and renderer support (verified 2026-12-14)

**Published beta:** [v1.4.0-beta.145](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.145), published 2026-12-15 00:13:25 UTC. Official 21.97 MB ZIP installed on Hostinger via MCP first try; all 61 persistent runtime files and the new capture overlay verified. Actual draft #259 capture stalled and subsequent start returned busy; no real-page PNG or current-token dry-run fix.

**Published beta.146:** [v1.4.0-beta.146](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.146), Installed on Hostinger; persistent runtime retained. Two real-page jobs returned CDP capture ACK timeout with worker lock released; later minimum viewport job never started in WP-Cron. No live PNG.

**Published beta.147:** [v1.4.0-beta.147](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.147), installed on Hostinger; 64MiB guest tmpfs verified on a real capture, but CDP capture still timed out. Two asynchronous jobs lost their scheduled events before worker entry.

**Published beta.148:** [v1.4.0-beta.148](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.148), installed on Hostinger after a connector timeout and successful retry. Screencast reached capture but timed out on two real pages; both workers released their locks.

**Published beta.149:** [v1.4.0-beta.149](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.149), installed on Hostinger. Local-only job expired before worker entry; real View CSS-only capture timed out with all resources delivered. Disposable real Divi HTTP tests passed published/draft View and draft Screencast.

**Published beta.150:** [v1.4.0-beta.150](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.150), official ZIP published 2026-12-15 13:34:22 UTC. Bounded guest health and local bootstrap evidence verified in CI; live Hostinger acceptance remains pending.

**Published beta.151:** [v1.4.0-beta.151](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.151), official ZIP published 2026-12-15 14:10:53 UTC and installed on Hostinger. Optional explicit BeginFrame viewport capture; all eleven real pixel CI modes and isolated Divi HTTP tests passed. Live BeginFrame capture pending.

**Published beta.152:** [v1.4.0-beta.152](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.152), published 2026-12-15 15:01:19 UTC; installed and tested on Hostinger. Local bootstrap reached WordPress but directory admission still failed (71).

**Published beta.153:** [v1.4.0-beta.153](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.153), published 2026-12-15 15:55:18 UTC; installed and tested on Hostinger. Local worker reported web-site identity mismatch; cron capture stalled before early init.

**Published beta.154:** [v1.4.0-beta.154](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.154), published 2026-12-15 16:57:33 UTC. Installed on Hostinger with retained runtime. CLI admission and bounded recovery verified live; actual page PNG fidelity not yet reproduced.

**Published beta.155:** [v1.4.0-beta.155](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.155), published 2026-12-15 18:00:39 UTC; installed on Hostinger with retained runtime. First draft request after 61.163s returned valid HTTP 200 following recovery; View still timed out and BeginFrame returned no PNG for draft or published Shop.

**Published beta.156:** [v1.4.0-beta.156](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.156), published 2026-12-15 20:00:32 UTC; installed on Hostinger with retained runtime. CSS-only and JavaScript BeginFrame returned six responses without screenshot data despite valid root HTTP and all resources delivered.

**Published beta.157:** [v1.4.0-beta.157](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.157), published 2026-12-15 20:45:19 UTC; installed on Hostinger with retained runtime. All three live captures committed the document but did not observe DOM/load/paint; no PNG.

**Published beta.158:** [v1.4.0-beta.158](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.158), published 2026-12-15 22:07:01 UTC; installed on Hostinger with retained runtime. First live CSS-only capture booted on the first attempt but produced no PNG. Compact native and semantic validation returned structured errors on a native Divi draft; full responses still failed.

**Published beta.159:** [v1.4.0-beta.159](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.159), published 2026-12-15 22:50:06 UTC; installed on Hostinger with retained runtime. Two actual 390x360 screenshots of native Divi draft 259 succeeded, with JavaScript disabled and enabled; the guest proxy fix restored observed document lifecycle and real PNG output.

**Published beta.160:** [v1.4.0-beta.160](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.160), published 2026-12-16 00:30:14 UTC; installed on Hostinger. Both named screen presets succeeded; mobile full-page returned incomplete pixels and is not accepted as live full-page QA.

**Published beta.161:** [v1.4.0-beta.161](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.161). Published 2026-12-16 02:33:31 UTC; installed on Hostinger; workflow guide, simple external viewport and internal mobile full-page PNG verified. Monument viewport yielded premature blank frames and full-page explicitly failed readiness.

**Published beta.162:** [v1.4.0-beta.162](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.162). Published 2026-12-16 11:29:38 UTC; installed on Hostinger; Example.com screenshot passed readiness and actual PNG, Monument returned explicit document-not-ready instead of a blank PNG. Retained existing browser runtime and screenshot history.

**Published beta.163:** [v1.4.0-beta.163](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/tag/v1.4.0-beta.163). Published 2026-12-16 12:33:57 UTC; installed and tested on Hostinger; real internal PNG and failed external Monument diagnostic both acknowledged and observed in Cloudflare D1. A missing telemetry schedule was observed; Monument rendering remains unresolved.

**Candidate beta.164:** Allow public cross-origin CDN styles, scripts and dynamic GET resources for external screenshots through guest-only CDP interception and the DNS-pinned HTTPS relay. Remove external resource extension, query and MIME allowlists while retaining internal WordPress restrictions. Preserve isolated guest networking, public IP/TLS verification, bounded transfers, no cookies or forwarded authentication, and actual document readiness/PNG acceptance. Exercise CDN stylesheet, extensionless script and dynamic JSON GET in the real Chromium pixel fixture. Recover missing telemetry delivery schedules from persisted queues without bypassing retry deadlines and preserve successful heartbeat acknowledgements until usage telemetry is disabled. Mandatory live Hostinger CDN screenshot QA pending.

External reference capture requires an authorized administrator MCP session but no hostname allowlist or `wp-config.php` changes. Any syntactically valid public HTTPS homepage is eligible; each outbound fetch must resolve to public IPv4 addresses and connect to a pinned address with verified TLS. Private, reserved and local destinations are rejected. Use `divi-screenshot-external-start` with `url` (HTTPS homepage only) and a named preset. Retrieve through the existing status/result tools. Public cross-origin CDN resources and dynamic GET requests are supported through the isolated relay; no extension, query-key or resource MIME allowlist applies to external resources. Redirects, non-GET requests, direct guest networking, custom geometry and non-homepage initial targets remain unsupported. Resource sizes, count and time remain bounded; missing resources may affect fidelity. Inspect actual pixels before accepting a result.

**Mandatory live beta acceptance:** Every published beta must be installed on Hostinger and tested through MCP for the exact installed version, retained runtime, changed abilities and relevant regressions. CI is necessary but does not constitute live acceptance. A genuine nonwhite page PNG is still required for screenshot fidelity. Do not install unpublished candidate ZIPs or replace an already verified runtime unnecessarily.

**Hostinger beta.109 QA (11 December 2026):** Updated through the plugin's own `update-self` MCP Ability; the installed version and six history Abilities were confirmed. Created a private draft QA page #259: initial full snapshot `snap:260`, later complete copies `snap:261` and `snap:263`, rejected a stale restore with no mutation, then restored the original as **new full commit `snap:266`**, retaining the older versions and native WordPress revisions. Historic PNGs from PHP/GD and pinned Go both succeeded, carried the selected snapshot SHA, and differed from current-page PNGs. Chromium `--version` still SIGTRAPs under Hostinger's 2–4 GiB RLIMIT_AS bucket; **no browser screenshot had passed at beta.109**.

| Feature | Actual deployed status on the verified Hostinger site | Important limitation |
| --- | --- | --- |
| WordPress MCP OAuth and Divi 5 runtime/document authoring | Active, with permissions delegated to the authenticated WordPress user | Divi operations depend on supported runtime schema and edit rights |
| On-host Chromium 159 in bundled QEMU microvm | Native Chromium was removed in beta.111. Beta.121 installs private BIOS/ROM firmware and is installed on Hostinger: 12/12 startup stages and two independent full Chromium 159 synthetic PNG+JS probes passed (~53/~57 seconds). Beta.122 introduced the restricted, authenticated WordPress frontend relay; it is installed but real Divi #231 and published #214 captures fail with `qemu_capture_guest_failed`. | Offline synthetic on-host browser proof is established. Beta.123 adds privacy-safe host diagnostics to isolate the failure; full-page/JPEG and external network remain unsupported. |
| On-host Go WebEngine (`divi-go-css-preview`) | Verified CSS-subset PNG on existing Divi 5 draft #231 (390 × 1588) | **Not a real frontend screenshot**; no site JavaScript or full Divi CSS |
| PHP Dompdf/GD (`divi-php-css-preview`) | Verified CSS-subset PNG on draft #231 (390 × 800) | No child process; GD/DOM required; not browser-fidelity |
| Emergency PHP/zlib wireframe and layout diagram | Available separately from real screenshot | Structural or approximate image only; never passes visual QA |

**QEMU startup resolved; real-page gate remains:** The initial Hostinger SIGABRT came from missing modular TCG support (fixed in beta.119); subsequent pre-kernel `machine/could_not` exits came from absent microVM firmware (fixed by the private BIOS/ROM bundle in beta.121). On Hostinger, all 12 preflight stages and two full Chromium PNG/JavaScript offline synthetic probes now pass with clean exit. Beta.122 adds a per-render authenticated, same-origin WordPress PHP relay and a real PNG viewport engine; its full PHP-to-QEMU-to-PNG path passed synthetic CI. **Actual draft Divi page capture failed in beta.122 and is under targeted diagnosis**, and no external browser/cloud screenshot service is involved.

**Historical native Chromium failure diagnosis:** administrator-only, privacy-bounded Hostinger diagnostics report `RLIMIT_AS` (soft and hard) in the **2–4 GiB** bucket; anonymous `mmap` of 16/32 GiB fails with `ENOMEM`. An instrumented Chromium startup records two 32-GiB `mmap64` failures and a main-program SIGTRAP at ELF file offset `0x84057f6`. A separate exact-release static disassembly identifies `INT3` at RIP-1 and a source pattern consistent with `partition_alloc::internal::HandlePoolAllocFailure()`. This strongly implicates exhaustion of *virtual address reservations*, **not physical RAM usage or a faulty libgpg-error library**. A complete native-symbolic call stack and a working **native** Hostinger Chromium are still missing; the **QEMU-isolated** upstream Chromium 159 does work on Hostinger.

**Full-Chromium build research is not a release:** pinned A/B/C/D experimental full-source builds are tested separately in free public GitHub Actions runners. A/B/C experiment with a disabled V8 heap sandbox and must **not** be presented as production-safe browsers; D experimentally reduces PartitionAlloc pools and likewise requires validation/security review. The [binary-producing A/B/C/D workflow](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48672710259) is separate from the existing diagnostic-only runs; a successful CI preflight or a standalone V8 `d8` test is **not** proof that a complete Chromium binary starts or renders on Hostinger. No experimental browser binary has been installed on the site. See [Chromium compatibility and QA](docs/chromium-compatibility-status.md).

**Version and rights:** Settings → MCP Bridge shows the **installed** version/beta number independently of the chosen update channel. Tools → MCP permissions allows an authenticated WordPress user to inherit or further restrict that user's own native capabilities across their MCP clients. Permissions cannot be increased by the plugin. No per-OAuth-client permission profiles or additional administrator approval gate for every action are required.

**Telemetry is distinct from rendering:** the bounded pseudonymous weekly heartbeat and selected lifecycle/error events are configurable and may be disabled in WordPress. An independent Cloudflare Worker processes optional telemetry only; it is **never** a remote browser or screenshot service. See [telemetry design](docs/telemetry-events-beta.md). Before any WordPress.org listing, consent and external-service disclosures require separate directory-policy review.

### Complete chronological release history

The [timestamp-ordered published release ledger](docs/release-history.md) records all **103 published plugin GitHub releases through beta.163**, newest first by GitHub `published_at` (not by the GitHub Releases UI order). A separate Divi CI fixture release `ci-divi-5.20.1` is excluded. Historical version numbers and actual publish times answer different questions; the updater uses validated semantic-version ordering. Technical details for each release are in [CHANGELOG.md](CHANGELOG.md).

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

The `divi-screenshot` contract originated in 1.2.0 and requires actual browser-rendered frontend pixels, never reconstructed pixels from PHP DOM, GD or PDF. The early betas briefly bundled native Chromium but the binary was **removed in beta.111** after repeated Hostinger SIGTRAP failures. Beta.121 demonstrated that the upstream Chromium 159 runs inside the local, privately packaged QEMU microVM, with no external browser service. Beta.122 adds a signed-page, same-origin PHP asset relay and genuine PNG viewport screenshot implementation.

The bundled local Chromium/QEMU implementation supports **viewport PNG only** (`full_page=false`, `format=png`, width 240–4096px) through the authenticated WordPress relay. JPEG, full-page captures, third-party external assets and arbitrary page URLs are deliberately blocked. Previous beta.108 native Chromium did not work on Hostinger; **beta.121's QEMU guest proved real synthetic browser pixels on Hostinger**. Beta.122 CI proves the complete PHP relay-to-Chromium-to-PNG path. The official Hostinger beta.122 installation succeeded, but real pages fail at guest capture despite the successful separate offline QEMU fixture; beta.123 adds bounded failure-phase diagnostics. Server-side `divi-render`, Go CSS and Dompdf/GD fallbacks remain separately labelled and do not provide computed browser styles.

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

- [Documentation guide and current status](docs/documentation-index.md): audience, operational instructions, evidence and known limitations.
- [Scope completo M0–M6 (decisioni approvate)](docs/full-wordpress-control-mcp-scope.md): WordPress, Divi 5, WooCommerce e filesystem; permessi solo per utente WordPress, senza approvazioni aggiuntive per azione.

- [`docs/clean-break-runtime-document-foundation.md`](docs/clean-break-runtime-document-foundation.md) — clean-break runtime/document architecture.
- [`docs/divi-screenshot.md`](docs/divi-screenshot.md) — real-pixel screenshot renderer contract and security model.
- [`CHANGELOG.md`](CHANGELOG.md) — release history.
- [`SECURITY.md`](SECURITY.md) — security policy and reporting.

## License

GPL-2.0-or-later.
