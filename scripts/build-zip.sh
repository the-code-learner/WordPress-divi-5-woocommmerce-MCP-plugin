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

# Only official, verified distribution builds package a real local browser.
# No runtime downloads or third-party screenshot services are involved.
if [[ "${BUNDLE_LOCAL_BROWSER:-0}" == "1" ]]; then
  bash "${ROOT_DIR}/scripts/bundle-local-browser.sh" "${STAGE_DIR}"
  test -x "${STAGE_DIR}/browser/chrome-headless-shell-linux64/chrome-headless-shell"
fi

# The Go engine remains optional; production CI sets this explicitly.
# Runtime never compiles a binary or contacts another rendering service.
if [[ "${BUNDLE_GO_RENDERER:-0}" == "1" ]]; then
  bash "${ROOT_DIR}/scripts/bundle-go-renderer.sh" "${STAGE_DIR}"
  test -x "${STAGE_DIR}/browser/go-webengine-linux-amd64/render"
  test -s "${STAGE_DIR}/browser/go-webengine-linux-amd64/sha256.txt"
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
