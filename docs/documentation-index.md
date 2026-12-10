# Documentation guide — start here

**Verified status on 11 December 2026.** This index differentiates current
release behavior, experimental work, historical beta notes, and proposals.
Old experiment documents describe their own time window and are **not**
claims about the latest installed plugin version.

## Start with the correct audience

| Reader / goal | Start here | What you will find |
| --- | --- | --- |
| WordPress administrator installing or updating | [installation and first connection](installation-and-first-connection.md), [release channels](github-update-channels.md) | Supported PHP/WordPress requirements, official release ZIP, OAuth endpoint, stable/beta selection and safe self-update |
| Administrator diagnosing failed preview | [Chromium compatibility status](chromium-compatibility-status.md), [three renderer modes](three-renderer-architecture.md) | Verified Hostinger SIGTRAP/virtual-address ceiling, prerequisites, CSS-subset fallbacks and actual screenshot acceptance |
| MCP application developer | [Clean-break runtime/document API](clean-break-runtime-document-foundation.md), [delegated WordPress authorization](delegated-wordpress-authorization.md) | Runtime discovery, document tokens, dry-run validation, user-bound capabilities and permissions |
| Plugin contributor | [CONTRIBUTING](../CONTRIBUTING.md), [CI/Divi integration](ci-wordpress-divi5.md) | Contribution checks, ephemeral integration tests and safe release gates |
| Security reviewer | [SECURITY](../SECURITY.md), [screenshot security contract](divi-screenshot.md), [telemetry privacy](telemetry-events-beta.md) | Responsible reporting, same-site preview constraints, permission ceilings, pseudonymous telemetry |
| Product planner | [Approved M0–M6 scope](full-wordpress-control-mcp-scope.md) | Desired future WordPress, Divi, WooCommerce and filesystem capabilities, **not a list of implemented features** |
| Release investigator | [Chronological release history](release-history.md), [CHANGELOG](../CHANGELOG.md) | 48 published plugin releases through beta.108, known QA limits and release-by-release changes |

## Version truth: four distinct states

- **Last stable published plugin:** `v1.3.0`.
- **Latest published numbered beta:** `v1.4.0-beta.108`
  (published 10 December 2026, 20:33:32 UTC).
- **Verified WordPress Hostinger installation:** `1.4.0-beta.108`.
  It exposes real on-host Chromium but currently **cannot start it**
  under this hosting environment's virtual-address restrictions.
- **Unmerged research / CI:** Chromium variants A/B/C/D and
  V8 `d8` memory experiments are **not releases** and their
  source-build CI success, if achieved, is **not** permission to
  serve untrusted user pages.

GitHub's list display is not a chronological guarantee: use timestamps
for publication history and semantic versions for update eligibility.
The local `get-status` Ability is authoritative for **installed** version.
A source branch/version string does not prove a plugin ZIP is installed.

## Rendering terminology — never conflate these

1. **Real browser screenshot:** `divi-screenshot` requires frontend
   Chromium pixels with actual CSS/JavaScript execution. It currently
   fails its Hostinger acceptance at Chromium startup.
2. **Go/PHP CSS-subset previews:** separately requested
   `divi-go-css-preview` and `divi-php-css-preview` produce bounded
   raster PNGs from native Divi attributes. These are *not* full-site
   screenshots and do not execute the site's JavaScript.
3. **Structural diagrams:** `divi-wireframe-preview` and
   `divi-layout-approximation` show limited block hierarchy/geometry.
   They cannot certify responsiveness or visual parity.

See [current compatibility and evidence](chromium-compatibility-status.md)
before promising browser screenshot support on shared hosting.

## Release and verification references

- [Installing and first MCP OAuth connection](installation-and-first-connection.md)
- [GitHub updater and beta channel](github-update-channels.md)
- [Hostinger/local browser QA](local-browser-and-release-qa.md)
- [Current Chromium research and package gates](chromium-compatibility-status.md)
- [Ephemeral WordPress + Divi 5 integration](ci-wordpress-divi5.md)
- [Published UTC release inventory](release-history.md)
- [Dependencies and history](../CHANGELOG.md)
- [Preview-fidelity acceptance constraints](preview-fidelity-reference.md)

## Historical experiments (read with their dates)

These documents preserve evidence and original decisions rather than
overriding the current-status pages.

- [Chromium 157/159 low-virtual-address experiments](chromium-low-va-build-experiments.md)
- [Chromium SIGTRAP A/B / GNU loader audit timeline](chromium-sigtrap-ab.md)
- [Early dual-renderer evaluation](dual-renderer-evaluation.md)
- [Divi PHP layout fallback and old beta QA timeline](local-browser-and-release-qa.md)
- [Beta dashboard and permission-ceiling milestone](beta-dashboard-and-permission-ceiling.md)
- [Awwwards QA fixture selection pool](awwwards-qa-reference-pool.json)

For an evidence-based inventory of corrections and remaining work, see the [11 December documentation audit](documentation-audit-2026-12-11.md).

## Documentation maintenance checklist

For every new *published* plugin release (not a PR or research build):

1. Confirm the GitHub Release's `published_at` timestamp, tag,
   `prerelease` flag and official plugin ZIP; do not rely on API list
   ordering or on `Stable tag` alone.
2. Match plugin metadata (`src/Version.php`, main plugin header,
   `readme.txt`) through the existing version validator; never bump
   it for documentation-only changes.
3. Prepend the release to [release-history.md](release-history.md),
   update the **actual counted rows**, and revise the current README
   release summary. Historical changelog entries must not be rewritten
   as if unverified findings were known when originally published.
4. Distinguish GitHub CI pass, signed/verified archive, WordPress install,
   on-host startup, and actual frontend PNG comparison. Each is a
   separate acceptance gate.
5. Update [readme.txt](../readme.txt) and [SECURITY.md](../SECURITY.md)
   when installation, release channel, limitations or threat model change.
6. Keep browser research binaries outside plugin updates until their
   trust, sandbox and on-host visual gates are satisfied.
