#!/usr/bin/env bash
# Build the independent CSS subset Go renderer only in official CI.
# The executable is bundled inside the ZIP, never downloaded at runtime.
set -Eeuo pipefail

STAGE="${1:?distribution stage required}"
SHA="f889cf71069e2a572ba690001effe63310be3a7e"
for program in git go sha256sum; do
  command -v "$program" >/dev/null || { echo "Missing Go release build tool: $program" >&2; exit 1; }
done
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
git clone --quiet --filter=blob:none --depth=1 https://github.com/go-webengine/engine.git "$TMP/engine"
test "$(git -C "$TMP/engine" rev-parse HEAD)" = "$SHA" || {
  echo 'Unpinned source commit detected: refusing build.' >&2
  exit 1
}
(cd "$TMP/engine" && go mod verify)
OUT="$STAGE/browser/go-webengine-linux-amd64"
mkdir -p "$OUT"
(
  cd "$TMP/engine"
  CGO_ENABLED=0 GOOS=linux GOARCH=amd64 go build -trimpath -ldflags='-s -w' -o "$OUT/render" ./cmd/render
)
test -s "$OUT/render"
chmod 0755 "$OUT/render"
sha256sum "$OUT/render" | awk '{print $1}' > "$OUT/sha256.txt"
test -s "$TMP/engine/LICENSE"
cp "$TMP/engine/LICENSE" "$OUT/LICENSE-go-webengine.txt"
(cd "$TMP/engine" && go list -m -f '{{.Path}}@{{.Version}}' all) > "$OUT/GO-MODULES.txt"
test -s "$OUT/GO-MODULES.txt"
test "$(wc -c < "$OUT/sha256.txt")" -eq 65
"$OUT/render" -help >/dev/null 2>&1 || {
  echo 'Bundled Go CSS engine failed its CLI startup preflight.' >&2
  exit 1
}
echo "Bundled Go CSS renderer commit $SHA, digest $(cat "$OUT/sha256.txt")"
