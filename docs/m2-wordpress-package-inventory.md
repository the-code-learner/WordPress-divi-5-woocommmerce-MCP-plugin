# M2 first slice: WordPress package and Core inventory

This is a **read-only development branch** stacked on the M0 site fingerprint
PR #52. It does not update, install, activate, deactivate, delete or otherwise
modify any plugin, theme, WordPress Core file or WordPress configuration.

## New MCP Abilities

All Abilities require **both** the current authenticated WordPress user's
\`manage_options\` capability **and** an exact \`expected_site_id\` from
\`site-describe\`. This is rechecked in the native execute callback as well
as the WordPress Ability permission callback.

| Ability | Safe response | Never performed |
| --- | --- | --- |
| \`wp-core-describe\` | Site ID, WordPress/PHP/plugin versions, blog ID, multisite flag and configured environment | Core updates, DB version probe, network update check |
| \`wp-list-plugins\` | Paginated installed plugin file/name/version, active/network-active flags and **cached** update hint | Plugin install/update/delete/activation |
| \`wp-list-themes\` | Paginated installed theme stylesheets, name/version, parent template, active flag and **cached** update hint | Theme downloads, installation/update/switch |

Both list tools accept \`offset\` (0–10000) and \`limit\` (1–100, default
50). Malformed direct callback arguments fail closed. Results include
\`total\`, \`next_offset\` (or null) and a site identity to prevent
cross-site ambiguity.

Update hints come **only** from the WordPress site's preexisting update
transients. The response explicitly says \`cached_not_refreshed\` or
\`unknown\`; it does not claim release availability was checked now.
\`wp-core-describe\` explicitly reports \`core_update_checked=false\`.

## Permissions and scope

The inventory is restricted to administrators, not anonymous visitors,
subscribers, editors or shop managers without the actual
\`manage_options\` capability. It does not use a privileged shared
service account or bypass WordPress multisite permissions.

Only safe version/status metadata is returned. Plugin contents, PHP source,
filesystem paths outside installed plugin relative names, tokens,
passwords, WordPress options and user/customer records are not included.

## Acceptance and future M2 work

The CI suite tests registration contracts, matching/mismatching site IDs,
strict pagination, negative direct callbacks and a disposable WordPress site
with an active Divi 5 theme, active WooCommerce and the MCP plugin itself,
both before and after the disposable WordPress 7.2 upgrade.

Future M2 package operations must be separate, high-risk workflows using
the current WordPress user's actual install/update capabilities, exact
site/resource IDs, verified release assets, admin approval, backup,
preflight, progress reporting and rollback.

**The existing legacy self-updater is for this MCP plugin only.**
The new inventory does not magically enable updates of other plugins,
themes or WordPress Core.

No production site has been modified, and this work requires a passing
CI/review before merge.
