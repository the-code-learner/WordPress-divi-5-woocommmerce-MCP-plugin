#!/usr/bin/env bash
set -euo pipefail

SLUG="${1:-mcp-bridge-for-divi-woocommerce}"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD_DIR="${ROOT_DIR}/build"
STAGE_DIR="${BUILD_DIR}/${SLUG}"
ZIP_PATH="${BUILD_DIR}/${SLUG}.zip"

command -v rsync >/dev/null 2>&1 || {
  echo "rsync is required to build the distributable." >&2
  exit 1
}

command -v zip >/dev/null 2>&1 || {
  echo "zip is required to build the distributable." >&2
  exit 1
}

rm -rf "${BUILD_DIR}"
mkdir -p "${STAGE_DIR}"

rsync -a \
  --exclude-from="${ROOT_DIR}/.distignore" \
  "${ROOT_DIR}/" \
  "${STAGE_DIR}/"

# The direct/native Chromium build is retired after the repeated Hostinger SIGTRAP.
# Refuse legacy flags instead of accidentally shipping duplicate Chromium payloads.
if [[ "${BUNDLE_LOCAL_BROWSER:-0}" == "1" ]]; then
  echo "Direct Chromium is retired: package only QEMU Chromium 159." >&2
  exit 1
fi

# The Go engine remains optional; production CI sets this explicitly.
# Runtime never compiles a binary or contacts another rendering service.
if [[ "${BUNDLE_GO_RENDERER:-0}" == "1" ]]; then
  bash "${ROOT_DIR}/scripts/bundle-go-renderer.sh" "${STAGE_DIR}"
  test -x "${STAGE_DIR}/browser/go-webengine-linux-amd64/render"
  test -s "${STAGE_DIR}/browser/go-webengine-linux-amd64/sha256.txt"
fi

# Ordinary releases ship only this small guest helper overlay, never a new
# copy of the already verified persistent Chromium/QEMU runtime.
if [[ "${BUNDLE_QEMU_CAPTURE_OVERLAY:-0}" == "1" ]]; then
  : "${MCP_PINNED_RUNTIME_ARCHIVE:?Official pinned runtime archive required to build overlay}"
  overlay="$STAGE_DIR/browser/qemu-capture-overlay"
  mkdir -p "$overlay"
  helper="$(mktemp)"
  trap 'rm -f "$helper"' EXIT
  cc -static -O2 -Wall -Wextra -Werror -DMCP_CAPTURE_SHM_PROBE -DMCP_CAPTURE_SCREENCAST -DMCP_CAPTURE_ACK_SECONDS=45 \
    '-DMCP_CAPTURE_OPTIMIZE_FOR_SPEED="true"' \
    "$ROOT_DIR/scripts/qemu-guest-cdp-screenshot.c" -o "$helper"
  cc -static -O2 -Wall -Wextra -Werror "$ROOT_DIR/scripts/qemu-capture-watchdog.c" -o "$overlay/watchdog"
  cc -static -O2 -Wall -Wextra -Werror "$ROOT_DIR/scripts/qemu-capture-launcher.c" -o "$overlay/capture-launcher"
  cc -static -O2 -Wall -Wextra -Werror "$ROOT_DIR/scripts/qemu-guest-serial-http-proxy.c" -o "$overlay/serial-proxy"
  python3 "$ROOT_DIR/scripts/build-pinned-capture-overlay.py" \
    "$MCP_PINNED_RUNTIME_ARCHIVE" "$helper" "$overlay/guest-capture.cpio.gz"
  rm -f "$overlay/capture-launcher" "$overlay/serial-proxy"
  rm -f "$helper"
  trap - EXIT
fi

if [[ "${BUNDLE_QEMU_BROWSER:-0}" == "1" ]]; then
  bash "${ROOT_DIR}/scripts/bundle-qemu-browser.sh" "${STAGE_DIR}"
  test -s "${STAGE_DIR}/browser/qemu-chromium159/guest-root.qcow2"
  test -x "${STAGE_DIR}/browser/qemu-chromium159/qemu/run-qemu"
fi

(
  cd "${BUILD_DIR}"
  zip -qr "${SLUG}.zip" "${SLUG}"
)

printf 'Built %s\n' "${ZIP_PATH}"
