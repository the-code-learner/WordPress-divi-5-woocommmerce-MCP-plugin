# Beta 1.4.0-beta.1 — Installed version and personal WordPress permissions

This build is a **prerelease**, not a stable version. It adds user-facing
version identification and **deny-only** per-user MCP Bridge capability
controls. The existing stable 1.3.0 remains separate until the beta is
actually published and installed.

## What appears in WordPress

- **Settings → MCP Bridge** shows the *actual installed version*, e.g.
  **1.4.0-beta.1 (Beta 1)**. It shows the update **channel** separately.
  Choosing Latest (including beta) allows future beta updates but does
  **not** make an installed 1.3.0 into a beta.
- **Tools → MCP permissions** is visible to any authenticated WordPress
  user who has the native `read` capability. A link also appears on the
  MCP Bridge settings page and under **Plugins → Installed Plugins**.
- **Use all my WordPress permissions** (default): preserves the existing
  delegated-access behavior of the currently authenticated WordPress user.
- **Only the selected permissions**: an explicit allowlist across content,
  media, WooCommerce and administration. Unchecked capabilities are
  **denied to MCP Bridge**, even if WordPress still grants them.
  Checkbox options the current user lacks in WordPress are disabled.
- Settings are specific to the **currently signed-in user** and cannot
  change another WordPress user's role, user metadata or permissions.
  Each form submission requires a WordPress admin-post nonce.

Example: a WordPress administrator can keep `read`, `edit_posts`,
`edit_pages` and `upload_files` for MCP Bridge while leaving
`update_plugins`, `manage_woocommerce` and `manage_options`
unchecked. WordPress's own admin dashboard permissions stay unchanged.

## Security model

Every MCP Bridge call using the central `DelegatedPermissions::can`
checks **both** live `current_user_can` and the current user's stored
policy. The allowlist can **never grant WordPress capabilities**.

For post-specific `edit_post`, `read_post` and `delete_post`, WordPress's
native `map_meta_cap` maps to the required primitive permissions; the
policy checks *all* mapped primitives. Thus excluding
`edit_others_pages` denies an MCP edit on another user's page, even
if the WordPress administrator can normally perform it.

Malformed stored policies fail closed. No existing policy means
`inherit` for backward compatibility. A user can always return to
Tools → MCP permissions using normal WordPress `read` permission,
even after disabling that permission for MCP Bridge.

The policy covers **MCP Bridge's delegated Abilities**, not unrelated
Hostinger, WordPress Core or WooCommerce third-party connectors.
It currently applies across **all** OAuth clients authenticated as
that WordPress user, not per-client. Isolated OAuth client IDs/scopes,
separate admin confirmations for high-risk actions, and the proposed
M0 audit improvements remain future security gates.

The MCP `get-access-profile` reports both the WordPress native capability
snapshot and the **effective MCP** snapshot, plus `permission_mode`,
without creating new grants. The read-only `get-status` reports
`installed_release_type`, `installed_beta_number` and
`selected_update_channel` alongside the exact `plugin_version`.
These are facts about the installed package, not predictions.

## Test and release gates

Unit tests prove strict normalization, unknown-capability rejection,
duplicate removal and exact beta sequence identification. Disposable
WordPress/Divi 5/WooCommerce integration checks two separate WordPress
user accounts, role limits, denial of MCP self-update despite native
admin `update_plugins`, post-owner primitive mapping, restoration
to inherit, version UI and status, before/after the WordPress 7.2
upgrade. Version metadata is validated across the plugin header,
Version class, and readme.

A beta must pass all CI and integration workflows and be distributed
as GitHub prerelease `v1.4.0-beta.1` with the official ZIP.
It must not be called installed until a real WordPress plugin
installation confirms the matching version in both the plugins list
and MCP `get-status`.

The Hostinger development site already has the stable/beta **update
channel selector** in MCP Bridge 1.3.0. To install this build through
the official updater, the administrator must choose
**Settings → MCP Bridge → Release channel → Latest (including beta)**
before the MCP self-update tool can consider prerelease assets.

These user-managed limitations do not bypass application-level validation
or permit MCP to perform operations it does not implement.
