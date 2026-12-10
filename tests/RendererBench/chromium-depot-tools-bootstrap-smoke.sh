#!/usr/bin/env bash
# No network, Chromium source, build tools or large memory required.
set -Eeuo pipefail
bash -n scripts/chromium-depot-tools-bootstrap.sh
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
tools="$work/depot_tools"
mkdir -p "$tools/.git"
cat > "$tools/ensure_bootstrap" <<'BOOT'
#!/usr/bin/env bash
set -Eeuo pipefail
printf 'mock-python\n' > "$(dirname "$0")/python3_bin_reldir.txt"
BOOT
cat > "$tools/gn" <<'GN'
#!/usr/bin/env bash
test "${1:-}" = --version
GN
chmod +x "$tools/ensure_bootstrap" "$tools/gn"
test ! -e "$tools/python3_bin_reldir.txt"
bash scripts/chromium-depot-tools-bootstrap.sh "$tools" --check-gn |
  grep -qx 'depot_tools_bootstrap=passed'
test -s "$tools/python3_bin_reldir.txt"
rm "$tools/python3_bin_reldir.txt"
bash scripts/chromium-depot-tools-bootstrap.sh "$tools" |
  grep -qx 'depot_tools_bootstrap=passed'
test -s "$tools/python3_bin_reldir.txt"
if bash scripts/chromium-depot-tools-bootstrap.sh "$tools" --unknown >/dev/null 2>&1; then
  echo 'Invalid mode incorrectly accepted' >&2
  exit 1
fi
if bash scripts/chromium-depot-tools-bootstrap.sh "$work/not-existing" >/dev/null 2>&1; then
  echo 'Missing checkout incorrectly accepted' >&2
  exit 1
fi
echo 'Verified GN wrapper health and post-runhooks marker recovery.'
