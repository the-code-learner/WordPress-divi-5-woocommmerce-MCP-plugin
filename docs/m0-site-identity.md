# M0: Site identity and cross-site preconditions

This document describes the draft M0 implementation following PR #71, based on the owner-approved scope merged in PR #69.
It is **not** a release/deployment claim.

## Purpose

Multiple WordPress environments can show matching content and plugin versions
without being the same installation. Callers must discover the exact site
before issuing sensitive operations. A human-visible hostname is not enough.

## New read-only Ability

`divi5-woocommerce-mcp/site-describe` requires the current authenticated
WordPress user's `read` capability; the execute callback repeats the check.
It returns:

- `site_id`: SHA-256 fingerprint combining a persisted, random 128-bit
  WordPress installation option, the configured WordPress URL and the blog ID.
- `site_url`, `wordpress_url`, `site_host`, `wordpress_host` and
  `mcp_endpoint`: **configured** location information.
- `blog_id`, `is_multisite`, `identity_status=configured_only` and
  `aliases_verified=false`.

`get-status` and `get-access-profile` also include `site_id`, without
changing existing returned keys. The ID is **not a secret or bearer grant**.
Only the existing WordPress user, that user's optional MCP restrictions and
per-object WordPress capability checks authorize operations. There are no
independent per-client OAuth permission profiles.

## Storage, cloning and migration

The option `mcp_bridge_installation_identity_v1` is created atomically with
`add_option` on first read; it is not derived from a public hostname.
The fingerprint also includes the configured WordPress URL and blog ID, so a
staged clone on a different configured WordPress URL cannot inherit the same
site_id just by copying options. If the canonical WordPress URL is changed,
the fingerprint changes and connected clients must verify the target again.
A same-URL database clone cannot be distinguished without independent hosting
evidence; do not treat the ID as a cryptographic proof of physical host.

The code does **not** infer that two domains are aliases from similar page
counts, WordPress versions, or installed plugins. Configured URLs may differ
from the actual request hostname. Alias verification needs independent
hosting/WordPress configuration proof and remains a separate M0 task.

## Precondition and backward compatibility

`SiteIdentity::matches($expected)` uses strict 64-character lowercase hex
validation and `hash_equals`. It fails closed if ID storage is unavailable.
New dangerous Abilities must require `expected_site_id` in JSON Schema and
validate again in their direct execute callbacks immediately before side
effects, in addition to the user's real WordPress capabilities.

Existing `update-self` accepts an **optional** `expected_site_id` to avoid
breaking currently deployed beta clients; when provided, a mismatch is rejected
**before** GitHub/network/upgrade operations. If the local site identity cannot
be established, self-update fails. Omitting `expected_site_id` is currently
supported only as a **legacy compatibility mode** and does not provide
cross-site precondition protection. A later API transition may require the
site ID as a standard mis-targeting precondition, but it must **not** add an
extra mandatory WordPress administrator approval for every operation.

The dashboard **Settings > MCP Bridge** displays the local site fingerprint
and labels aliases as unverified. Hostinger updates continue only through the
plugin's official GitHub self-updater and must target the already connected
canonical installation; this draft branch does not alter the live test site.

## Tests

`SiteIdentityTest` verifies deterministic IDs, clone/canonical-URL
separation, per-blog separation, malformed IDs and optional-vs-required guards.
Ability registration tests cover read-only site discovery and the additive
`update-self` input schema. WordPress/Divi/WooCommerce E2E and CI remain
required before a release; passing a PHP unit suite alone does not establish
host-alias authenticity or finished M0 permissions.
