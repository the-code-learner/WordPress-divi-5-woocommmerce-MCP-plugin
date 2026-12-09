# M2 cached-update preflight: plugin, theme and WordPress Core

**Development-only stacked branch based on PR #55 package inventory and
PR #52 exact site identity.** This is not a distributable beta or a live
site deployment, and it introduces no installation/update callback.

## Three new read-only MCP Abilities

- \`wp-plan-plugin-update\`: plan a single *already installed* plugin,
  identified by its exact \`plugin_file\` from \`wp-list-plugins\`.
- \`wp-plan-theme-update\`: plan a single *already installed* theme,
  identified by its exact \`stylesheet\` from \`wp-list-themes\`.
- \`wp-plan-core-update\`: inspect one cached WordPress Core upgrade
  recommendation against the site's currently installed version.

Each requires \`expected_site_id\` (64 lowercase SHA256 hex characters),
\`expected_installed_version\` and \`expected_target_version\`, plus
the exact plugin/theme key where appropriate. No wildcard, all-updates,
source package URL, arbitrary filesystem path, or remote shell argument.

The permission callback **and direct execute callback** require the
authenticated WordPress user to hold \`manage_options\` plus the
applicable native \`update_plugins\`, \`update_themes\` or \`update_core\`
capability. Every call checks the exact fingerprint from
\`site-describe\`. Subscriber, wrong site, permission revocation and
malformed identifiers fail closed.

## Evidence contract

WordPress itself populates \`update_plugins\`, \`update_themes\`, and
\`update_core\` site transients. The preflight reads **only this preexisting
metadata**. It does not call \`wp_update_plugins\`, \`wp_update_themes\`,
\`wp_version_check\` or make its own network requests.

A preflight succeeds only when:
1. The target WordPress site and current user are permitted.
2. The requested plugin/theme is genuinely installed, or the reported
   WordPress Core version is current.
3. The last WordPress transient check occurred at most **12 hours** ago.
4. The caller's installed version exactly matches the current version.
5. The caller's target exactly matches an advertised cached newer version.
6. The target is strictly newer than the installed version.

Successful results identify current and intended versions, cache age,
current plugin/theme activation hints, the intended *future* WordPress
Upgrader route, and the required safety checks for any later executor.
They **explicitly** state:
\`modified_wordpress=false\`, \`performed_network_request=false\`,
\`downloaded_package=false\`,
\`can_execute_from_this_ability=false\`,
\`requires_backup=true\`,
\`requires_separate_approval=true\`,
\`requires_source_validation=true\` and
\`requires_live_recheck=true\`.

Errors distinguish invalid inputs, wrong site/capability, changed
installed version, missing or stale update cache, and unavailable or
mismatched target versions. A missing cached update **does not mean**
the plugin/theme/Core is up to date; it means no safe preflight can be
established from this cached evidence.

**A recent cached update hint is NOT a verified package.** A hostile
third-party updater can inject untrusted package metadata into WordPress
transients. No package URLs are returned or used, and a future executor
must independently validate official distribution provenance, package
signatures/hashes where available, rollback, backups and one-time
WordPress administrator approval. Preflight success is not a grant to
perform an update.

## Explicit non-goals

No plugin/theme installation, deactivation, deletion, activation,
downgrade, arbitrary ZIP import, WordPress Core upgrade, forced update
cache refresh, or automatic background update is implemented here.

No general remote filesystem operations and no sensitive WordPress
configuration options, database credentials, installed source code,
MCP tokens, arbitrary URLs or customer data are disclosed.

## Tests

- PHPUnit: strict site/version/resource schemas, truthful read-only
  annotations, direct unprivileged callback denial.
- Disposable WordPress with Divi 5 and WooCommerce: preflights using
  **synthetic, local-only WordPress update transients**. Tests three
  successful exact matches, rejects wrong site, version drift,
  traversal-like plugin identifiers, missing packages, stale caches,
  absent update records and subscriber operations. Verifies that
  plugin, Divi theme and WordPress Core versions were unchanged.
- WordPress CI repeats the tests before and after the disposable
  WordPress 7.2 compatibility upgrade.

The synthetic update records in CI are **not claims of real network
releases**; no update packages are downloaded or installed by this test.

## Next M2 gate

Implement an approved package updater separately, using exact
site/resource/version, mandatory live user permissions, independently
verified repository/package provenance, backup + rollback and an
administrator's one-time confirmation bound to the exact operation.

**Release policy:** any distribution of newly implemented M2 features
must first ship as a \`-beta.N\` prerelease to the authorized development
installation, never as an untested stable.
