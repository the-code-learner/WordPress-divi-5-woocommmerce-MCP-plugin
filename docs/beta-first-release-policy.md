# Release policy: beta first, stable only after proven beta acceptance

This policy is implemented as a **draft repository change**, not a
production release. The existing stable v1.3.0 already provides the
WordPress administrator choice between `stable` and `latest`
(including beta prereleases), so no further bootstrap stable is needed.

## Release paths and fail-closed gates

**Verified main-branch publisher**
(`.github/workflows/publish-verified-release.yml`):

- Must originate from the repository's own **successful CI push on the
  current main commit** with a separate successful pinned Divi 5 +
  WooCommerce disposable WordPress integration for the same SHA.
- `X.Y.Z-beta.N` versions become GitHub **prereleases** and are not
  selected as `latest` stable releases.
- New `X.Y.Z` stable versions require **both** a previously published,
  non-draft GitHub `vX.Y.Z-beta.N` prerelease with the official
  installable `mcp-bridge-for-divi-woocommerce.zip` asset **and** repository variable
  `STABLE_RELEASE_APPROVED_VERSION=X.Y.Z`. With either absent,
  the workflow exits with an explicit error and publishes nothing.
  The variable is controlled outside a pull request by the repository
  maintainer after testing the matching beta; adding a file to a PR
  cannot substitute for that approval.
- The script `scripts/check-release-policy.sh` enforces these conditions,
  and `tests/release-policy-smoke.sh` checks beta, stable, wrong version
  and missing-approval cases with a mocked GitHub release API.
- An existing release is never recreated merely because CI reruns.

**Legacy tag-triggered publisher** (`.github/workflows/release.yml`):

- May build/publish only **numeric `vX.Y.Z-beta.N`** tags; any
  non-beta tag is skipped by the release job.
- Every release created by this path carries `--prerelease` and
  `--latest=false`. A tag-triggered job can **never** publish stable
  or silently promote a prerelease.
- A beta cannot be deployed to WordPress.org by this workflow.
  The old WordPress.org job is deliberately unable to run until a
  separate reviewed stable-release/WordPress.org handoff is defined.
  Stable publication is performed only by the verified main publisher
  after accepted beta testing.

## Concrete beta acceptance procedure

1. Merge an explicitly reviewed beta-version change to main only when
   CI, security review and disposable WordPress/Divi/Woo acceptance pass.
   The plugin version, main header, readme stable tag and any other
   version metadata must agree on `X.Y.Z-beta.N` via
   `composer run validate-version`.
2. Let the verified workflow publish `vX.Y.Z-beta.N` as a GitHub
   prerelease with the official
   `mcp-bridge-for-divi-woocommerce.zip` asset.
3. On the expressly authorized Hostinger development site
   `mediumturquoise-starling-563163.hostingersite.com`, confirm the
   WordPress MCP site identity, capture a backup and use the explicit
   **Settings > MCP Bridge > Release channel > Latest (including beta)**
   option. Do not mix the separate `test.italyinsider.net` identity.
4. Test OAuth authentication, actual delegated WordPress user permissions,
   Divi 5 module reads/writes on disposable drafts, update channels,
   errors/rollback and any new APIs. Record the tested beta tag,
   environment and pass/fail results. Public pages and production data
   must not be used as throwaway test fixtures.
5. Only after owner acceptance of **the matching beta version** may a
   repository maintainer set
   `STABLE_RELEASE_APPROVED_VERSION=X.Y.Z` through GitHub repository
   settings and merge the reviewed stable version bump into main. The
   publisher then independently checks the matching prerelease again.

A repository variable is an explicit maintainer acceptance control,
not automatic evidence of what a browser actually tested. A future
separate test evidence/attestation workflow would improve auditability.
The policy prevents accidental stable publication on a version bump or
an arbitrary pushed stable tag, but it does not prevent an account with
full GitHub administration permissions from changing workflow code or
overriding repository controls.

## Scope

This policy does not create, install or release any plugin version
automatically in this PR. No production site is modified. The installed
Hostinger MCP Bridge remains v1.3.0 until a reviewed beta build is
available and explicitly installed for testing.
