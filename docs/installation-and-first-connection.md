# Install and connect MCP Bridge from WordPress

This guide applies to the **GitHub-distributed** plugin. It does not claim
that any specific hosting provider supports a full on-host Chromium browser.

## 1. Check server and WordPress prerequisites

- WordPress **6.9 or later**, PHP **7.4 or later**.
- A WordPress Site Address configured with **HTTPS** for the OAuth flow.
- A WordPress account with the appropriate existing capabilities for the
  actions you intend to authorize. The MCP plugin cannot grant them.
- Activate **Divi 5** if you want Divi native modules and authoring abilities.
  WooCommerce is optional; the plugin detects it rather than bundling it.
- Rendering requirements vary by mode. The MCP/OAuth integration does **not**
  require the browser to start, and a hosting account's executable/virtual
  address limits can prevent real frontend screenshots.

## 2. Install a verified plugin release

Download **`mcp-bridge-for-divi-woocommerce.zip`** from the official
[GitHub Releases](https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases).
This is **not** the repository's `Source code (zip)`, a GitHub Actions
research artifact, a modified Chromium tarball, or a Divi CI fixture.

For an initial installation, use **WordPress Admin → Plugins → Add New →
Upload Plugin**, choose the verified release ZIP, install and activate.
The release ZIP contains the Composer dependencies and any supported bundled
on-host executable renderer components. A bare source checkout is not
installable as a supported release.

For an **existing installation**, use WordPress Admin →
**Settings → MCP Bridge → Updates** to enable GitHub updates and select the
release channel. Use the normal WordPress updater, or the authorized
`divi5-woocommerce-mcp/update-self` Ability with an **exact**
`expected_version` returned by `get-update-status`. Do not replace an
active site plugin with a GitHub source-branch archive. Switching from
beta-inclusive to stable-only does not automatically downgrade.

As verified 11 December 2026, the latest plugin beta is
`1.4.0-beta.108`; the last stable release is `1.3.0`.
A prerelease is an evaluation build, not a visual compatibility guarantee.

## 3. Connect an MCP client via OAuth

Use the endpoint formed from **your site's HTTPS URL**:

```text
https://your-wordpress.example/wp-json/mcp/mcp-oauth-server
```

This is an illustrative placeholder domain; replace it with your actual
WordPress Site Address. Configure your MCP client to use its normal OAuth
authorization flow and sign in as the WordPress user whose capabilities
the integration should inherit. The server implements Authorization Code
and PKCE S256, user-bound tokens and revocation/discovery.

**Never** append your username, Application Password, bearer/refresh token,
authorization code, cookies, or any secret to the MCP URL or share a
signed non-public WordPress draft preview link.

## 4. Set an appropriate permission ceiling

Under **WordPress Admin → Tools → MCP permissions**, the WordPress user may
inherit their current WordPress capabilities or remove capabilities from the
MCP-exposed set. The effective permissions are re-evaluated for that
authorized WordPress user on each Ability call. This setting **cannot
increase** WordPress access or grant another user's capabilities.

Permissions are **per authorized WordPress user, not per OAuth client**.
There is no required second administrator approval prompt on every action.
Sensitive operations still use their own capability checks, expected state,
validation and other safety preconditions. For the precise model see
[delegated authorization](delegated-wordpress-authorization.md).

## 5. Confirm the connection without making changes

Using the connected MCP client, read:

- `divi5-woocommerce-mcp/get-status`: verifies the **actually installed**
  version, site/endpoint, Divi and WooCommerce availability.
- `divi5-woocommerce-mcp/get-access-profile`: read-only summary of the
  logged-in authorized user's WordPress capabilities and restrictions.
- `divi5-woocommerce-mcp/divi-runtime-describe`: discover real runtime
  support before attempting authoring operations.
- `divi5-woocommerce-mcp/get-update-status`: read release-channel
  availability without installing anything.

Use a disposable **draft**, never a production post, for initial native
Divi authoring QA; validate and read a snapshot token before mutation.

## 6. Choose the correct preview result

| Goal | Ability / mode | Requirements | What it proves |
| --- | --- | --- | --- |
| Real frontend pixels, CSS/JS execution | `divi-screenshot` | On-host compatible, sandboxed Chromium and adequate virtual-address space | Actual browser raster only if success is returned |
| CSS-subset layout without Chromium | `divi-go-css-preview` | Plugin-bundled Go renderer and host process permission | Approximate native Divi styling, not theme/browser fidelity |
| CSS-subset layout without native process | `divi-php-css-preview` | PHP GD, DOM and bundled Dompdf | CSS2.1 approximation; no JavaScript |
| Emergency structural diagram | `divi-wireframe-preview`, `divi-layout-approximation` | PHP/zlib | Block structure/approximate geometry only |

MCP callers normally supply a **WordPress `post_id`**, not a
user-specified external screenshot URL. Non-public previews require
authorized editing rights and short-lived same-site HMAC permissions.

On the authorized Hostinger development install (beta.108), real Chromium
fails before `--version` with `local_browser_sigtrap` under a 2–4 GiB
`RLIMIT_AS` cap. The Go and PHP CSS-subset modes did return PNGs there,
but must not be used to claim real screenshot fidelity. See
[current Chromium compatibility](chromium-compatibility-status.md) for
diagnostics and the research-vs-production boundary.

## 7. Diagnose without altering production

If an OAuth client cannot connect, check the exact HTTPS Site Address,
whether the plugin is active, and that the WordPress user can log in and
has the required permissions. Do not copy tokens or debug request bodies
into public issue trackers.

If `divi-screenshot` fails, an authorized administrator can run the
**read-only** `divi-browser-diagnostics` Ability. It uses fixed local
browser startup and inert raster probes and reports bounded safe failure
codes; it does not browse external sites. Missing GD prevents the PHP CSS
mode, and disallowed process creation prevents Chromium and Go.

Under **Settings → MCP Bridge**, review telemetry preferences separately
from rendering. Optional pseudonymous telemetry may reach an independent
collector for development diagnostics; it is **not** an off-host screenshot
service. See [telemetry disclosure](telemetry-events-beta.md) and
[security policy](../SECURITY.md).

For API details and release acceptance, consult the
[documentation index](documentation-index.md).
