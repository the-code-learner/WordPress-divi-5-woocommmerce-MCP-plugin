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
# Fetch the pinned tree by its immutable commit instead of cloning moving
# default-branch HEAD. The old clone --depth=1 rejected legitimate upstream
# commits with "Unpinned source commit detected", blocking CI/release.
git init --quiet "$TMP/engine"
git -C "$TMP/engine" remote add origin https://github.com/go-webengine/engine.git
git -C "$TMP/engine" fetch --quiet --depth=1 --filter=blob:none origin "$SHA"
git -C "$TMP/engine" checkout --quiet --detach FETCH_HEAD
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
# The CLI uses Go's default flag parser, so -help intentionally returns
# status 2. Verify a real PNG instead of treating usage output as startup.
"$OUT/render" -file "$PWD/tests/RendererBench/offline-divi-like.html" -w 390 -h 800 -out "$TMP/preflight.png" || {
  echo 'Bundled Go CSS engine failed its offline PNG preflight.' >&2
  exit 1
}
python3 - "$TMP/preflight.png" <<'PY'
import pathlib,struct,sys
p=pathlib.Path(sys.argv[1]).read_bytes()
assert p[:8]==b'\x89PNG\r\n\x1a\n', 'missing PNG signature'
w,h=struct.unpack('>II',p[16:24])
assert w==390 and 800<=h<=12000,(w,h)
print('Go CSS engine real PNG preflight:',w,h,len(p),'bytes')
PY
echo "Bundled Go CSS renderer commit $SHA, digest $(cat "$OUT/sha256.txt")"
