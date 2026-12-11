# GitHub release channels, MCP self-update and site identity

> **Historical incident, not a current upgrade instruction.** The
> beta.9 → beta.90 recovery below was completed on 9 December 2026.
> As verified 11 December 2026, the latest plugin prerelease is
> **1.4.0-beta.108**, installed on the authorized Hostinger development site;
> the last stable release is **1.3.0**. The update channel and available
> version must be checked afresh with `get-update-status` before invoking
> `update-self`. Never pass a historical expected version blindly.

## 1.4.0-beta.90 — semantic updater recovery for two-digit beta versions

Observed: GitHub's releases listing placed `v1.4.0-beta.10` **after `v1.4.0-beta.2`**, even though beta.10 was published later. The previous PUC GitHub strategy selected the **first** matching release; installed beta.9 therefore returned `no_update_available` for beta.10 despite the valid GitHub Release and ZIP.

Beta.90 is a transitional GitHub prerelease whose name is greater than beta.9 under the old lexical list ordering as well as under SemVer. It carries the beta.10 private ELF diagnostics and changes only the PUC release selection strategy to pick the highest **eligible** version using `version_compare()` across bounded official GitHub releases. The strategy constructs a PUC Reference pointing only to the official `mcp-bridge-for-divi-woocommerce.zip` asset; it does not fetch or install source branch archives or unverified URLs. Stable-only channel still rejects prereleases.

The Hostinger beta.9 installation must update to beta.90 through `update-self(expected_version="1.4.0-beta.90")`, never manual installation. Subsequent versions will no longer rely on lexicographical API ordering. Beta.10 is a historical diagnostic candidate; the beta.90 release must be Hostinger-tested independently.


From plugin v1.3.0, open **WordPress Admin > Settings > MCP Bridge > Updates**.

**GitHub updates** remains enabled by default and can be disabled. The new
**Release channel** setting offers:

- **Stable releases only** (default): GitHub Releases marked as non-prerelease,
  with a strict `vX.Y.Z` tag and exactly named plugin ZIP asset.
- **Latest release (including beta)**: newest eligible published GitHub Release,
  either stable `vX.Y.Z` or prerelease `vX.Y.Z-beta.N`. No draft,
  missing asset, RC, arbitrary tag or unrelated ZIP is considered.

Changing channels **never downgrades** the currently installed plugin.
The normal WordPress plugin updater and the OAuth-protected MCP Abilities
use the same selected channel. No beta is installed automatically simply
by changing the setting; an authorized user still needs to initiate an
update. The existing `update-self` Ability requires the exact
`expected_version`, an authenticated user with `update_plugins`
permission, and GitHub updates enabled.

MCP calls (read-only unless noted):

- `divi5-woocommerce-mcp/get-status`: returns `site_url`, `site_host`,
  `wordpress_url`, `mcp_endpoint`, plugin version and Divi/WooCommerce
  detection. The URLs are derived from the connected WordPress installation.
- `divi5-woocommerce-mcp/get-update-status`: returns
  `release_channel`, `current_version`, `available_version` and
  `update_available`.
- `divi5-woocommerce-mcp/update-self` (write operation): supply
  `{"expected_version":"1.3.0"}`, or a numbered beta version when opted in.
  It cannot update WordPress itself, Divi or WooCommerce.

## Tested release publication

Both CI and the disposable WordPress/Divi 5/WooCommerce integration
must succeed on the exact same upstream `main` commit before
`.github/workflows/publish-verified-release.yml` publishes that commit's
versioned GitHub plugin release ZIP. This action only runs following a
successful upstream `CI` push workflow, has a fixed official repository
guard, rejects an old main SHA, skips already-published tags and uses
read-only checkout credentials. It does not publish to WordPress.org.

The release tag must match the plugin main file, `src/Version.php`, and
the `readme.txt` stable tag. Stable packages become GitHub's Latest
release; beta packages are marked prerelease and do not replace Latest.
The asset is always named `mcp-bridge-for-divi-woocommerce.zip`.
The public Divi 5 fixture `ci-divi-5.20.1` is never an updater source.

## Security and test limitations

The update transport uses only the official GitHub repository and a strictly
validated plugin release asset filename/tag. The existing WordPress update
executor attempts to preserve plugin activation and reports failures.
No code is executed from arbitrary user-provided URLs.

Automated tests cover release selection and rejection rules, version
compare-and-swap, per-user permissions, connected site URL/host and
ephemeral native Divi layout persistence / WooCommerce product inspection.

A test site's previous 1.2.0 plugin cannot opt into beta until it installs
a channel-aware version. A separate end-to-end WordPress upgrade from 1.2.0
to 1.3.0 should be performed before rolling out to production; neither
publishing a release nor passing disposable CI updates live WordPress sites.
