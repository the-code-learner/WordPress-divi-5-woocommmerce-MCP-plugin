#!/usr/bin/env bash
# Offline release-policy acceptance: emulate gh api's --jq filtering against
# GitHub release objects, including prerelease flags and official ZIP assets.
set -Eeuo pipefail

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

cat > "$tmp/gh" <<'MOCK'
#!/usr/bin/env bash
if [[ "${1:-}" != "api" ]]; then
  exit 2
fi
shift
query=''
while (( $# )); do
  if [[ "$1" == "--jq" ]]; then
    query="$2"
    shift 2
  else
    shift
  fi
done
if [[ -z "$query" ]]; then
  exit 2
fi
printf '%s\n' "${MOCK_RELEASES_JSON:-[]}" | jq -r "$query"
MOCK
chmod +x "$tmp/gh"

export PATH="$tmp:$PATH"
export GITHUB_REPOSITORY='the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin'
policy="./scripts/check-release-policy.sh"

must_fail() {
  if bash "$policy" "$1" >/dev/null 2>&1; then
    echo "Expected release policy to reject $1" >&2
    exit 1
  fi
}

unset STABLE_RELEASE_APPROVED_VERSION || true
export MOCK_RELEASES_JSON='[{"tag_name":"v1.4.0-beta.1","prerelease":true,"draft":false,"assets":[{"name":"mcp-bridge-for-divi-woocommerce.zip"}]}]'
bash "$policy" '1.4.0-beta.1' >/dev/null
must_fail '1.4.0'
must_fail '1.4.0-beta.latest'
must_fail '1.4.0-rc.1'

export STABLE_RELEASE_APPROVED_VERSION='1.5.0'
must_fail '1.4.0'

export STABLE_RELEASE_APPROVED_VERSION='1.4.0'
export MOCK_RELEASES_JSON='[{"tag_name":"v1.4.0-beta.other","prerelease":true,"draft":false,"assets":[{"name":"mcp-bridge-for-divi-woocommerce.zip"}]}]'
must_fail '1.4.0'
export MOCK_RELEASES_JSON='[{"tag_name":"v1.5.0-beta.1","prerelease":true,"draft":false,"assets":[{"name":"mcp-bridge-for-divi-woocommerce.zip"}]}]'
must_fail '1.4.0'
export MOCK_RELEASES_JSON='[{"tag_name":"v1.4.0-beta.0","prerelease":true,"draft":false,"assets":[{"name":"mcp-bridge-for-divi-woocommerce.zip"}]}]'
must_fail '1.4.0'
export MOCK_RELEASES_JSON='[{"tag_name":"v1A4B0-beta.1","prerelease":true,"draft":false,"assets":[{"name":"mcp-bridge-for-divi-woocommerce.zip"}]}]'
must_fail '1.4.0'

export MOCK_RELEASES_JSON='[{"tag_name":"v1.4.0-beta.1","prerelease":false,"draft":false,"assets":[{"name":"mcp-bridge-for-divi-woocommerce.zip"}]}]'
must_fail '1.4.0'
export MOCK_RELEASES_JSON='[{"tag_name":"v1.4.0-beta.1","prerelease":true,"draft":true,"assets":[{"name":"mcp-bridge-for-divi-woocommerce.zip"}]}]'
must_fail '1.4.0'
export MOCK_RELEASES_JSON='[{"tag_name":"v1.4.0-beta.1","prerelease":true,"draft":false,"assets":[]}]'
must_fail '1.4.0'
export MOCK_RELEASES_JSON='[{"tag_name":"v1.4.0-beta.1","prerelease":true,"draft":false,"assets":[{"name":"unofficial-ci-fixture.zip"}]}]'
must_fail '1.4.0'

export MOCK_RELEASES_JSON='[{"tag_name":"v1.4.0-beta.1","prerelease":true,"draft":false,"assets":[{"name":"mcp-bridge-for-divi-woocommerce.zip"}]}]'
bash "$policy" '1.4.0' >/dev/null

echo 'PASS release-policy: beta only, no unaccepted stable, exact version, published prerelease and official ZIP prerequisite'
