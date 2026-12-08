#!/usr/bin/env bash
# Fail-closed release policy for the CI-verified main-branch publisher.
#
# Beta versions can be published as GitHub prereleases. A new stable
# version requires (1) an existing published matching beta and (2) a
# repository-administrator-controlled version-specific acceptance marker.
# No user-supplied PR source file is accepted as evidence of acceptance.
set -Eeuo pipefail

version="${1:-}"
if [[ ! "${version}" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-beta\.[1-9][0-9]*)?$ ]]; then
  echo '::error::Unsupported version. Use X.Y.Z or X.Y.Z-beta.N.' >&2
  exit 1
fi

if [[ "${version}" == *-beta.* ]]; then
  echo "Beta ${version}: GitHub prerelease required; stable publication prohibited."
  exit 0
fi

if [[ "${STABLE_RELEASE_APPROVED_VERSION:-}" != "${version}" ]]; then
  echo "::error::Stable ${version} is blocked. After testing a beta on the authorized staging site, a repository administrator must set STABLE_RELEASE_APPROVED_VERSION=${version}." >&2
  exit 1
fi

if [[ -z "${GITHUB_REPOSITORY:-}" ]]; then
  echo '::error::Missing trusted GitHub repository context.' >&2
  exit 1
fi

# All pages, not only the first 100 releases. Do not silently conclude that
# a beta exists based on source version strings or arbitrary PR metadata.
if ! beta_tags="$(
  gh api "repos/${GITHUB_REPOSITORY}/releases?per_page=100" \
    --paginate \
    --jq '.[] | select(.prerelease == true and .draft == false and (any(.assets[]?; .name == "mcp-bridge-for-divi-woocommerce.zip"))) | .tag_name'
)"; then
  echo '::error::Could not independently verify prior GitHub beta releases.' >&2
  exit 1
fi

# Compare exact X.Y.Z-beta.N prerelease names, not prefixes such as
# X.Y.Z-beta.other or unrelated minor/patch versions.
escaped_version="${version//./\\.}"
if ! printf '%s\n' "${beta_tags}" | grep -Eq "^v${escaped_version}-beta\.[1-9][0-9]*$"; then
  echo "::error::Stable ${version} blocked: no previously published v${version}-beta.N prerelease is verified." >&2
  exit 1
fi

echo "Stable ${version}: matching published beta and explicit repository acceptance marker verified."
