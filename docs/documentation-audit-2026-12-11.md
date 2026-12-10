# Documentation audit — 11 December 2026

Scope: root `README.md`, WordPress `readme.txt`, `CHANGELOG.md`,
`SECURITY.md`, `CONTRIBUTING.md`; all checked-in technical
`docs/*.md` pages; relevant plugin metadata, native-renderer code contracts,
release workflows and the public GitHub release list. This audit **does not**
modify production PHP, packaged binaries or the running A/B/C/D builds.

## Primary discrepancies found and corrected

| Severity | Before (main at audit start) | Correction in this documentation PR |
| --- | --- | --- |
| Critical: release status | README claimed installed/latest beta.104, beta.106 candidate, development beta.106; beta.108 was already installed | README now reports verified beta.108, stable 1.3.0 and authoritative separate installation status |
| Critical: published releases | Ledger contained 47 rows, declared **39**, and omitted beta.108; other documents repeated 39/47 | Added beta.108 at exact GitHub published UTC timestamp and reconciled **48** plugin releases, excluding Divi CI fixture |
| Critical: renderer status | README called Go/Dompdf modes an unmerged PR, though released in beta.96 and installed; WordPress FAQ suggested only wireframe fallback | README/readme.txt now describe separate Go, PHP/GD and PHP/zlib capabilities and Hostinger verification; no false browser-fidelity claim |
| High: security policy | Security support incorrectly described a project in 0.x, OAuth as a target, and optional browser unclear | Security policy now separates stable/prerelease support, shipped OAuth, user capability ceilings, optional local browsers and insecure research binary prohibition |
| High: Chromium cause | Old guides still emphasized beta.90/95 SIGTRAP without the 32 GiB reservation / exact INT3 evidence | Current compatibility guide records pinned source and binary correlation, V8 vs Chrome differences and safe on-host acceptance gates |
| High: authorization scope | Some milestone notes referred to mandatory approval workflows | Scope restored: no per-OAuth-client grant profiles, no per-action admin approval; per-user capabilities and scoped preconditions still apply |
| Medium: install/connection | No clear end-user path from official release ZIP to HTTPS OAuth login, access profile and safe preview expectations | Added administrator first-connection guide and a central documentation navigation page |
| Medium: maintainability | No focused local consistency check for Markdown links or release counts/chronology | Added offline documentation QA for relative links, 48-row chronological ledger, duplicate tags and version metadata, with a separate free-runner workflow |

## Evidence from actual systems

**Release inventory:** public GitHub Releases API returned **49 release
objects**, of which **48** are plugin tags; one is the Divi CI
fixture `ci-divi-5.20.1`. The latest plugin tag is
`v1.4.0-beta.108`, published **2026-12-10 20:33:32 UTC**.

**Installed version:** `divi5-woocommerce-mcp/get-status` returned
`plugin_version=1.4.0-beta.108`, `installed_release_type=beta`,
`installed_beta_number=108`, and detected active Divi and WooCommerce
on the authorized development site.

**Browser/hosting limits:** `divi-browser-diagnostics` still reports
`local_browser_sigtrap` before Chromium `--version`; soft/hard
`RLIMIT_AS` is 2–4 GiB; 16/32 GiB reservations fail ENOMEM.
Source/binary static analysis identifies an intentional PartitionAlloc
fatal path. A full-symbolized C++ stack and an actual browser raster
success remain unavailable.

**Fallback results:** On draft #231, the on-host PHP Dompdf/GD backend
returned a **390×800 PNG** and the Go backend returned a **390×1588 PNG**,
both explicitly labelled `css_subset_only`. They do not execute site JS
or certify pixel fidelity.

**Chromium build research:** independent pinned free-runner experiments
A/B/C/D are *not* installed plugin releases. The new
[full-runtime binary workflow](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/actions/runs/48672710259)
was independently started, without cancelling the older source builds.
The workflow is gated on actual compilation and package SHA256, and its
experimental outputs are not safe to serve untrusted pages by default.
Documentation edits do not change its workflow paths.

## Open documentation / product gaps that are **not silently solved**

1. **Real browser acceptance is missing:** neither the stock browser nor a
   research candidate has passed secure Hostinger startup, inert PNG and
   actual Divi frontend comparison. The documents must never imply otherwise.
2. **Security review of experimental Chromium:** A/B/C disable V8's heap
   sandbox; D modifies PartitionAlloc. Separate independent review is
   needed before any user-content execution or production distribution.
3. **Host compatibility matrix:** one restricted Hostinger account cannot
   establish behavior across other shared hosts/architectures, PHP versions
   or browser sandboxes. A reproducible matrix of verified environments
   and functional modes remains future work.
4. **Visual-fidelity reference suite:** CSS subset PNG generation works,
   but actual responsive parity, fonts, theme assets, layout measurement
   and interactive-state screenshot comparisons have not passed.
5. **WordPress.org handoff:** `readme.txt` still has a deliberate
   `TODO-wordpress-org-username` placeholder; directory-compatible
   telemetry consent, disclosure, release path and distribution metadata
   need review. The repository currently distributes through GitHub Releases.
6. **Full product scope M0–M6:** documentation distinguishes approved
   future WordPress/filesystem/WooCommerce workflows from implemented
   plugin Abilities. A scope proposal must not be presented as a feature list.
7. **Private security contact:** there is no verified fixed security email
   or guaranteed private-vulnerability entry. `SECURITY.md` therefore
   offers only the confirmed conditional private reporting procedure.
8. **Documentation freshness:** the offline checker can validate static
   links/version metadata/chronology, but cannot independently prove every
   historical technical statement or remotely verify current site behavior.
   New release owners must update the current-status snapshot and re-run
   authorized on-host checks.
9. **GPL distribution notice:** the checked-in `LICENSE` is currently a
   short GPL-2.0-or-later notice, not the complete license text. Verify the
   full GPLv2 license copy and bundled native dependency license notices are
   available in every future redistributed package, especially before
   WordPress.org submission; do not assume the short notice is a complete
   redistribution audit.
10. **API/schema reference:** the README lists principal MCP Abilities, but
    a versioned machine-generated listing of all registered ability schemas,
    capability requirements and example requests is not yet a maintained
    user guide. Runtime discovery remains authoritative.

## Ongoing documentation release checklist

See [documentation index](documentation-index.md#documentation-maintenance-checklist)
and [contributor instructions](../CONTRIBUTING.md). Publication chronology
uses **GitHub published_at**, not alphabetical GitHub result ordering;
installed version uses the site's `get-status` Ability; actual screenshot
support requires an image returned by a secure real browser renderer.
