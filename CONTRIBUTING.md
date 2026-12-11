# Contributing to MCP Bridge for Divi 5 and WooCommerce

## Normal contribution workflow

1. Branch from `main`; keep changes focused and scoped to the feature.
2. Update relevant tests, README/readme.txt and technical docs when behavior,
   security boundaries or renderer capabilities change.
3. Use `composer install` from the committed lockfile, then run
   `composer check` (see [README build commands](README.md#build-and-ci)).
   CI also checks WordPress integration, code style, dependency integrity,
   version consistency and the WordPress Plugin Check.
4. Open a PR and wait for code/security review and successful CI. Passing an
   isolated research workflow is **not** release acceptance.
5. For Chromium/V8 experiments, prefer separate branches and workflows.
   Do not cancel running multi-hour public-runner builds when altering
   documentation. Never bundle or install reduced-sandbox executables on a
   production WordPress site.

## Versioning and official release gates

The project uses Semantic Versioning, including numbered prereleases
(`1.4.0-beta.108` and `v1.4.0-beta.108` are distinct display/tag forms).
A **release commit**, not a documentation-only or PR build, must keep:

- `src/Version.php`;
- the main plugin `Version:` header;
- `readme.txt` `Stable tag:`;
- the intended Git tag `vX.Y.Z` or `vX.Y.Z-beta.N`;
- the GitHub Release's versioned official plugin ZIP

consistent. Run `composer run validate-version` before a release.
The guarded release process additionally requires **CI and ephemeral
WordPress/Divi/WooCommerce integration** to pass on the same `main` SHA.
Do not publish research archives under the plugin update asset name.

Maintain the [actual chronological release ledger](docs/release-history.md)
from verified GitHub `published_at` timestamps, not display order.
Follow the [documentation maintenance checklist](docs/documentation-index.md#documentation-maintenance-checklist).

## Security and render QA requirements

- Respect WordPress user's capabilities and user-selected permission ceilings.
  Per-OAuth-client permission profiles and extra per-action administrator
  confirmations are not required product features.
- Never conflate `divi-screenshot` real frontend pixels with Go/PHP
  CSS-subset or structural PNGs. See [renderer boundaries](docs/three-renderer-architecture.md)
  and [host compatibility](docs/chromium-compatibility-status.md).
- Do not leak credentials, ephemeral signed preview URLs, sensitive paths,
  PIDs, or raw customer content through diagnostics or CI artifacts.
- Do not weaken the Chromium/V8 sandbox in a shipped plugin to compensate
  for a hosting virtual-memory limit without separate security review and
  explicit approval.

## WordPress.org handoff

The current distribution is through verified GitHub Releases. Before a
WordPress.org package is considered, confirm GPL compatibility,
WordPress.org-compatible contributor metadata, external telemetry consent
and disclosures, and removal of the temporary GitHub updater path from
that distribution. Do not add hidden mandatory SaaS services, non-commercial
restrictions or unannounced external data sharing.

See [SECURITY.md](SECURITY.md) for private vulnerability reporting.
