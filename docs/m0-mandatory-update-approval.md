# M0: Mandatory one-time approval for every MCP self-update entry point

**Status: development-only stacked branch based on PR #54 (human approval).
Nothing here has been merged, released or deployed.**

This change closes the legacy MCP `update-self` bypass documented in
the earlier M0 PR. The **central** `SelfUpdater::update_self` method now
requires a verified WordPress-admin approval regardless of whether the
caller uses `update-self` or `update-self-approved` and regardless of
whether the caller invokes the Ability API or a direct PHP callback.

## The only permitted MCP update sequence

1. Read `site-describe` and `get-update-status` to identify the exact
   WordPress site and the expected stable/beta release.
2. Call `request-self-update-approval` with `expected_site_id` and
   `expected_version`. This creates **pending** state only; MCP cannot
   authorize an installation.
3. The **same** WordPress user signs in to **Settings > MCP Bridge** and
   explicitly approves the exact requested version using the WordPress
   session and nonce. The approval is valid for up to 10 minutes.
4. Call either `update-self` (legacy Ability name) **or**
   `update-self-approved` with **all three required fields**:
   `expected_site_id`, `expected_version`, `approval_id`.
5. The common updater verifies current `update_plugins` **and**
   `manage_options` permissions (including privilege revocation after
   confirmation),
   exact site, valid version, enabled GitHub update policy, and **atomically
   consumes** the approved user/site/version-bound request before any
   remote release check or WordPress updater execution.

A single successful conditional delete of the approved record permits
at most **one update attempt**. Pending, expired, wrong user, wrong site,
wrong version, missing/malformed approval, and consumed IDs all fail closed.

The central updater never accepts an internal `skip_approval`, trusted
flag, raw bearer token or hidden bypass argument from the MCP client.

## Deliberate compatibility break

This is **breaking for previous v1.3.0 MCP clients** using only
`update-self(expected_version)` (or its optional site ID).

The old Ability **name remains** but its JSON schema now requires an
exact site fingerprint and 128-bit approval ID. There is deliberately
no fallback to an insecure legacy mode. Clients must adopt the explicit
approval sequence above before this development branch can be released.

Release/version planning and migration notes are required before merging.
The plugin metadata is left at its existing development version on this
branch; no new release is implicitly published.

## Approval claim and failure semantics

An approval authorizes **one attempt**, not guaranteed installation.
It is intentionally consumed before GitHub release lookup, downloading
or filesystem changes, so network failures, version races or upgrader
errors require a new explicit approval. This favors non-replayability
over automatic retries.

The separate `update-self-approved` Ability no longer consumes state
itself and then forwards to an unguarded updater: it forwards the three
validated fields to the central method, which owns both the atomic claim
and all plugin/version/source verification.

The normal **WordPress dashboard/manual update flow is not disabled**
and WordPress itself may still have automatic update policies outside
the MCP bridge. This requirement applies to the **MCP self-update APIs**,
not every possible update mechanism inside WordPress or a hosting panel.

Approval remains scoped to the current WordPress user, exact site and
version. Binding the authorization to a specific OAuth client_id and
real browser interaction tests remain separate M0 acceptance gates.

## Test coverage

- PHPUnit asserts both modern and legacy Abilities require the same
  `expected_site_id`, `expected_version`, and `approval_id` with
  strict schemas and destructive annotations.
- Disposable WordPress CI rejects a legacy update without approval,
  rejects pending approval and cross-site identity, rejects replay of
  a consumed approval, rejects revoked `manage_options` on an already
  approved request, and preserves the previous tests of one-time
  admin confirmation, wrong version and subscriber denial.
- CI executes against pinned Divi 5 and WooCommerce in WordPress before
  and after a disposable WordPress 7.2 upgrade, without downloading or
  installing an update package.

Still needed for full release: client_id-bound OAuth consent, approval
form browser/nonce E2E, review of all other mutating Divi/WordPress/
WooCommerce/filesystem endpoints, a release migration plan and
independent security review. No live WordPress site was modified.
