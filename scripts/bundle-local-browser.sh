#!/usr/bin/env bash
# Package Chromium's actual local rendering engine in the WordPress ZIP.
# Downloads happen in official CI *before* distributing the release. At
# runtime screenshots are rendered ONLY on the WordPress hosting machine.
set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
STAGE_DIR="$1"
test -n "$STAGE_DIR"

# Known-good Chrome for Testing version, never "latest" at build time.
CHROME_VERSION="158.0.8127.107"
PLATFORM="$(printenv CHROME_PLATFORM || echo linux64)"

case "$PLATFORM" in
  linux64|linux-arm64) ;;
  *) echo "Unsupported local Chrome platform: $PLATFORM" >&2; exit 1 ;;
esac

for executable in curl unzip sha256sum patchelf; do
  command -v "$executable" >/dev/null || {
    echo "$executable is required for the release browser bundler." >&2
    exit 1
  }
done

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT

ARCHIVE="chrome-headless-shell-$PLATFORM.zip"
URL="https://storage.googleapis.com/chrome-for-testing-public/$CHROME_VERSION/$PLATFORM/$ARCHIVE"
echo "Bundling official Google Chrome for Testing $CHROME_VERSION ($PLATFORM)"
curl --fail --location --retry 3 --connect-timeout 15 --max-time 180 \
  --proto '=https' --tlsv1.2 --silent --show-error \
  --output "$TMP_DIR/$ARCHIVE" "$URL"

test -s "$TMP_DIR/$ARCHIVE"
# Pinned hash from successful official GitHub CI verification, not only TLS.
EXPECTED_SHA256="a471489f6d63a8bf235009d2a74f4465e9adff3c79eb8620602775a284b999af"
printf '%s  %s\n' "$EXPECTED_SHA256" "$TMP_DIR/$ARCHIVE" | sha256sum --check --status || {
  echo "Browser archive SHA256 mismatch; refusing to package an unverified executable." >&2
  exit 1
}

BYTES="$(stat -c '%s' "$TMP_DIR/$ARCHIVE")"
if (( BYTES < 10000000 || BYTES > 240000000 )); then
  echo "Chrome release archive size invalid: $BYTES" >&2
  exit 1
fi

# Refuse ZIP path traversal before extracting executable code into the stage.
ENTRIES="$(unzip -Z -1 "$TMP_DIR/$ARCHIVE")"
if ! printf '%s\n' "$ENTRIES" | grep -Eq "^chrome-headless-shell-$PLATFORM/chrome-headless-shell$"; then
  echo "Browser archive does not contain its expected executable." >&2
  exit 1
fi
if printf '%s\n' "$ENTRIES" | grep -Eq '(^/|(^|/)\.\.(/|$)|\\)'; then
  echo "Unsafe filename inside browser archive." >&2
  exit 1
fi
if printf '%s\n' "$ENTRIES" | grep -Ev "^chrome-headless-shell-$PLATFORM/" | grep -q .; then
  echo "Unexpected top-level path in browser archive." >&2
  exit 1
fi

mkdir -p "$STAGE_DIR/browser"
unzip -q "$TMP_DIR/$ARCHIVE" -d "$STAGE_DIR/browser"
BIN="$STAGE_DIR/browser/chrome-headless-shell-$PLATFORM/chrome-headless-shell"
chmod 0755 "$BIN"
test -x "$BIN"

# Assemble the browser's non-glibc runtime library closure from the
# pinned Ubuntu 22.04 release builder. Libraries are copied into this plugin
# package BEFORE GitHub publishes it; WordPress does not download libraries.
python3 "${ROOT_DIR}/scripts/package-browser-libs.py" "${BIN}"
test -s "${STAGE_DIR}/browser/chrome-headless-shell-${PLATFORM}/runtime-libs/manifest.json"
test -s "${STAGE_DIR}/browser/chrome-headless-shell-${PLATFORM}/runtime-libs/libnss3.so"
test -s "${STAGE_DIR}/browser/chrome-headless-shell-${PLATFORM}/runtime-libs/libc.so.6"
test -x "${STAGE_DIR}/browser/chrome-headless-shell-${PLATFORM}/runtime-libs/ld-linux-x86-64.so.2"

# Reserve a fixed-length ELF PT_INTERP slot BEFORE the release ZIP is
# published. The actual loader path is only known AFTER the ZIP is extracted
# inside WordPress, so LocalElfInterpreter safely replaces this exact slot
# with the absolute path of the included, trusted private ELF interpreter.
# The kernel then executes CHROMIUM (not ld-linux as a standalone program):
# /proc/self/exe, ICU data, crashpad and spawned renderers retain the correct
# executable identity. Never set the interpreter to a host library.
PLACEHOLDER='/__mcp_bridge_private_chromium_elf_interpreter__'
PLACEHOLDER+="$(printf '_%.0s' {1..360})"
patchelf --set-interpreter "$PLACEHOLDER" "$BIN"
test "$(patchelf --print-interpreter "$BIN")" = "$PLACEHOLDER"

# Chrome's crash reporter is another executable, not a loaded library.
# When present, it must be able to launch using the same private glibc.
HELPER="$(dirname "$BIN")/chrome_crashpad_handler"
if test -f "$HELPER"; then
  chmod 0755 "$HELPER"
  patchelf --set-interpreter "$PLACEHOLDER" "$HELPER"
  test "$(patchelf --print-interpreter "$HELPER")" = "$PLACEHOLDER"
fi

# Supply-chain provenance is recorded in CI's build log.
echo "Google Chrome for Testing SHA256 ($PLATFORM):"
sha256sum "$TMP_DIR/$ARCHIVE"
echo "Bundled local Chromium at browser/chrome-headless-shell-$PLATFORM/"
