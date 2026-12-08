# Delegated WordPress-user authorization (M0 implementation)

## What is implemented

Every plugin Ability uses the **current authenticated WordPress user** and live
capabilities, not a stored OAuth-time role and never a shared administrator.
For the pinned OAuth library (`wp-media/mcp-oauth`, locked in `composer.lock`),
the Authorization Code consent records the WordPress user ID, the access JWT
carries that subject and an application-password ID, and the MCP HTTP transport
verifies signature, expiration, audience, issuer, application-password
revocation, and user existence before setting that user as current.

The plugin's `Security/DelegatedPermissions` rechecks `current_user_can()`
on every permission callback **and on direct execute callbacks** for
WordPress status/update, Divi runtime/document/mutation/render/screenshot,
native module editing, and WooCommerce reads. Direct self-updater calls
also refuse users without `update_plugins`.

Capabilities are never inferred from role names alone. For instance, editing
one document checks `edit_post` on that exact post ID; unfiltered native
attributes require `unfiltered_html`; WooCommerce inventory reads require
`manage_woocommerce`; updating this plugin requires `update_plugins`.

### New MCP Ability: `divi5-woocommerce-mcp/get-access-profile`

Read-only; requires the invoking WordPress user to have `read`.
Returns `user_id`, current `site_url`, and booleans for *that user's*
selected capabilities (e.g. `edit_posts`, `upload_files`,
`manage_woocommerce`, `update_plugins`, `install_plugins`,
`update_core`, `unfiltered_html`).

These flags describe WordPress permissions, **not available plugin tools** and
not permission for every individual post. They are never cached as grants.
For an actual operation, its per-object check is performed again. The profile
does not reveal other users, email addresses, OAuth tokens or credentials.

## Tests

- PHPUnit registration tests for the new Ability and direct denied results.
- Real disposable WordPress/Divi 5.20.1/WooCommerce 11.3.1 acceptance:
  authenticated admin / editor / subscriber / shop manager;
  cross-user post handling; direct callback bypass attempts;
  editor's role downgraded after the initial grant;
  WordPress Abilities API rejection and underlying updater rejection;
  re-run on WordPress 7.2. No live sites are changed.

## Additional M0 development: site identity

The separate [M0 site identity](m0-site-identity.md) implementation introduces
a stable, clone-aware `site_id`, a read-only `site-describe` Ability, and
an optional expected-site precondition on the legacy self-updater. Alias
attestation, per-client OAuth scopes, persistent audit, one-use approval
tokens and other M0 safety gates remain future work.

## Additional M0 development: human update approvals

The [M0 approval workflow](m0-human-approval.md) adds an admin-screen,
session-nonce-gated, expiring and one-time approval to a **new protected
self-update Ability**. The pre-existing update-self endpoint remains available
for backwards compatibility, so universal approval enforcement and persistent
auditing are still pending.

## Boundaries still to implement

This milestone does **not** implement per-client selective OAuth scopes
(e.g. allowing an administrator to grant only read access to a specific MCP
client). The pinned upstream OAuth server advertises the generic `mcp`
scope; do not claim client-specific read/write grants until a compatible
token/consent policy and binding are implemented and tested end-to-end.
Likewise, a real multi-client OAuth connect/revoke browser E2E and network
auth attack suite are separate acceptance milestones.

The filesystem, WordPress Core/theme/package management, WooCommerce writes
and associated approval workflows remain in the broader
[full scope](full-wordpress-control-mcp-scope.md). User capabilities alone
must never be treated as permission to expose secrets or arbitrary PHP
execution. Host filesystem permissions and explicit confirmations remain
independent requirements.

No release version bump or deployment to the `divi5` test site is part of
this change. A later tagged release will be needed to install these updates
on that site.
