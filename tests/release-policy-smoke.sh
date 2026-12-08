#!/usr/bin/env bash
# Offline release-policy acceptance; fake GH CLI represents signed GitHub
# release metadata, never a remote network or a real repository mutation.
set -Eeuo pipefail

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

cat > "$tmp/gh" <<'MOCK'
#!/usr/bin/env bash
if [[ "$1" != "api" ]]; then
  exit 2
fi
printf '%s\n' "${MOCK_BETA_TAGS:-}"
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
export MOCK_BETA_TAGS='v1.4.0-beta.1'
bash "$policy" '1.4.0-beta.1' >/dev/null
must_fail '1.4.0'
must_fail '1.4.0-beta.latest'
must_fail '1.4.0-rc.1'

export STABLE_RELEASE_APPROVED_VERSION='1.5.0'
must_fail '1.4.0'

export STABLE_RELEASE_APPROVED_VERSION='1.4.0'
export MOCK_BETA_TAGS='v1.4.0-beta.other'
must_fail '1.4.0'
export MOCK_BETA_TAGS='v1.5.0-beta.1'
must_fail '1.4.0'
export MOCK_BETA_TAGS='v1.4.0-beta.0'
must_fail '1.4.0'
export MOCK_BETA_TAGS='v1A4B0-beta.1'
must_fail '1.4.0'
export MOCK_BETA_TAGS='v1.4.0-beta.1'
bash "$policy" '1.4.0' >/dev/null

echo 'PASS release-policy: beta only, deny unaccepted stable, deny unrelated or malformed beta, accept specifically approved tested-version promotion'
