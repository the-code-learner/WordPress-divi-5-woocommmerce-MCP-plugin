#!/usr/bin/env bash
# Experimental, offline-input renderer compatibility probe.
# Runs only on disposable CI runners, never against a production WordPress host.
set -Eeuo pipefail

candidate="${1:?candidate required}"
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
fixture="$root/tests/RendererBench/offline-divi-like.html"
out="${RUNNER_TEMP:-/tmp}/mcp-renderer-probe/${candidate}"
mkdir -p "$out"
printf 'candidate=%s\nfixture=%s\n' "$candidate" "$(basename "$fixture")" > "$out/status.txt"
start="$(date +%s)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

say(){ printf '%s\n' "$*" | tee -a "$out/status.txt"; }
render3() {
  local width
  for width in 390 768 1440; do
    say "viewport=${width}x800"
    "$@" "$width" "$out/${candidate}-${width}x800.png"
  done
}
try_go(){
  say "source=go-webengine/engine @ f889cf71069e2a572ba690001effe63310be3a7e"
  git clone --quiet --filter=blob:none --depth=1 https://github.com/go-webengine/engine.git "$work/engine"
  cd "$work/engine"
  test "$(git rev-parse HEAD)" = f889cf71069e2a572ba690001effe63310be3a7e
  export CGO_ENABLED=0
  go build -trimpath -o "$work/render-go" ./cmd/render
  render3 bash -c '"$1" -file "$2" -w "$3" -h 800 -out "$4"' _ "$work/render-go" "$fixture"
}
try_shotkit(){
  say 'package=@pixel.js/shotkit@0.4.1 (native WebCore, no JS)'
  cd "$work"
  npm init --yes >/dev/null
  npm install --no-audit --no-fund --ignore-scripts --save-exact @pixel.js/shotkit@0.4.1
  cat > render.mjs <<'JS'
import * as packageModule from '@pixel.js/shotkit';
const [source, width, target] = process.argv.slice(2);
const screenshot = packageModule.screenshot ?? packageModule.default?.screenshot;
if (typeof screenshot !== 'function') {
  throw new Error('SDK screenshot API missing; exports=' + Object.keys(packageModule).join(','));
}
await screenshot({ file: source, path: target, viewport: { width: Number(width), height: 800 }, fullPage: false });
JS
  for width in 390 768 1440; do
    node render.mjs "$fixture" "$width" "$out/shotkit-${width}x800.png"
  done
}
try_pagecore(){
  say "source=n0madic/pagecore @ 8de9c42e09b282c4069867e8cf41bdf179da0ea6"
  git clone --quiet --filter=blob:none --depth=1 https://github.com/n0madic/pagecore.git "$work/pagecore"
  cd "$work/pagecore"
  test "$(git rev-parse HEAD)" = 8de9c42e09b282c4069867e8cf41bdf179da0ea6
  cmake -S . -B "$work/build" -DCMAKE_BUILD_TYPE=Release -DPAGECORE_IMAGE_DECODER=stb -DPAGECORE_ENABLE_WEBP=OFF -DPAGECORE_ENABLE_SVG=OFF
  cmake --build "$work/build" --target pagecore_cli -j2
  for width in 390 768 1440; do
    "$work/build/pagecore_cli" --file "$fixture" --format png --output "$out/pagecore-${width}x800.png" --viewport "${width}x800"
  done
}
try_portable_chromium(){
  say 'source=gabion-dev/chromium-headless-shell @ chromedp-157.0.8103.27'
  local root_url=https://github.com/gabion-dev/chromium-headless-shell/releases/download/chromedp-157.0.8103.27
  mkdir -p "$work/browser" "$work/libs"
  for part in chromium-headless-shell-linux-amd64 chromium-headless-shell-libs-linux-amd64; do
    curl -fsSL --retry 2 -o "$work/$part.tar.gz" "$root_url/$part.tar.gz"
    curl -fsSL --retry 2 -o "$work/$part.tar.gz.sha256" "$root_url/$part.tar.gz.sha256"
    (cd "$work" && sha256sum -c "$part.tar.gz.sha256")
  done
  tar -xzf "$work/chromium-headless-shell-linux-amd64.tar.gz" -C "$work/browser"
  tar -xzf "$work/chromium-headless-shell-libs-linux-amd64.tar.gz" -C "$work/libs"
  local binary
  binary="$(find "$work/browser" -type f \( -name headless-shell -o -name chrome-headless-shell \) | head -1)"
  test -n "$binary"
  chmod +x "$binary"
  export LD_LIBRARY_PATH="$work/libs"
  "$binary" --version
  for width in 390 768 1440; do
    (cd "$out" && timeout 60 "$binary" --headless --disable-gpu --disable-dev-shm-usage --hide-scrollbars --window-size="${width},800" --screenshot="chromium-portable-${width}x800.png" "file://$fixture")
  done
}
try_dompdf(){
  say 'package=dompdf/dompdf:^3.1.6; CPDF PDF plus GD Canvas direct PNG under no-exec PHP'
  cd "$work"
  composer require --no-interaction --no-progress --prefer-dist dompdf/dompdf:^3.1.6
  cat > render.php <<'PHP'
<?php
require __DIR__ . '/vendor/autoload.php';
$options = new Dompdf\Options();
$options->set('isRemoteEnabled', false);
$options->set('isPhpEnabled', false);
$options->set('isJavascriptEnabled', false);
$dompdf = new Dompdf\Dompdf($options);
$dompdf->setPaper([0, 0, 1080, 1600]);
$dompdf->loadHtml(file_get_contents($argv[1]));
$dompdf->render();
file_put_contents($argv[2], $dompdf->output());
PHP
  php -d disable_functions=exec,shell_exec,system,passthru,proc_open,popen render.php "$fixture" "$out/dompdf-pdf-only.pdf"
  # Dompdf also ships a GD Canvas adapter, which can rasterize directly in
  # the PHP process without any PDF converter or native executable.
  cat > render-gd.php <<'PHP'
<?php
require __DIR__ . '/vendor/autoload.php';
if (!extension_loaded('gd')) {
    fwrite(STDERR, "GD extension required for direct Dompdf PNG.\n");
    exit(4);
}
$html = file_get_contents($argv[1]);
$width = (int) $argv[2];
$height = 800;
$options = new Dompdf\Options();
$options->setPdfBackend('GD');
$options->setDpi(96);
$options->setIsRemoteEnabled(false);
$options->setIsPhpEnabled(false);
$options->setIsJavascriptEnabled(false);
$options->setChroot(dirname($argv[1]));
$dompdf = new Dompdf\Dompdf($options);
$dompdf->setPaper([0, 0, $width * 72 / 96, $height * 72 / 96]);
$dompdf->loadHtml($html);
$dompdf->render();
$png = $dompdf->output(['type' => 'png', 'page' => 1]);
if (!is_string($png) || substr($png, 0, 8) !== "\x89PNG\r\n\x1a\n") {
    fwrite(STDERR, "GD backend did not produce PNG bytes.\n");
    exit(5);
}
$actualWidth = unpack('N', substr($png, 16, 4))[1];
$actualHeight = unpack('N', substr($png, 20, 4))[1];
if ($actualWidth !== $width || $actualHeight !== $height) {
    fwrite(STDERR, "Unexpected GD raster bounds: {$actualWidth}x{$actualHeight}\n");
    exit(6);
}
file_put_contents($argv[3], $png);
printf("Dompdf PHP GD direct PNG: %dx%d, %d bytes; peak=%d bytes; no process launch\n", $actualWidth, $actualHeight, strlen($png), memory_get_peak_usage(true));
PHP
  for width in 390 768 1440; do
    php -d memory_limit=128M -d disable_functions=exec,shell_exec,system,passthru,proc_open,proc_close,proc_get_status,popen render-gd.php "$fixture" "$width" "$out/dompdf-gd-${width}x800.png"
  done
  say 'png_capability=direct_PHP_GD_without_child_process; CSS2.1_subset_only'
}
try_fagus(){
  say 'package=nforst/fagus:^1.3, native Rust worker via proc_open; NOT no-executable fallback'
  cd "$work"
  composer init --no-interaction --name=divi/renderer-probe --type=project --description="Isolated rendering probe"
  composer config --no-interaction allow-plugins.nforst/fagus true
  composer require --no-interaction --no-progress --prefer-dist nforst/fagus:^1.3
  cat > render.php <<'PHP'
<?php
require __DIR__ . '/vendor/autoload.php';
Fagus\Fagus::html(file_get_contents($argv[1]))->save($argv[2]);
PHP
  php render.php "$fixture" "$out/fagus-pdf-only.pdf"
  say 'png_capability=not_tested; subprocess_required=true'
}
# Run the candidate within an errexit-protected subshell: a failed download,
# build or PNG render must never be reported as a successful test.
status=0
set +e
(
  set -Eeuo pipefail
  case "$candidate" in
    go-webengine) try_go ;;
    shotkit) try_shotkit ;;
    pagecore) try_pagecore ;;
    chromium-portable) try_portable_chromium ;;
    dompdf) try_dompdf ;;
    fagus) try_fagus ;;
    *) say "Unknown candidate $candidate"; exit 2 ;;
  esac
)
status=$?
set -e
say "exit_status=$status"
say "seconds_elapsed=$(( $(date +%s) - start ))"
python3 - "$out" <<'PY'
import os,struct,sys
folder=sys.argv[1]
for name in sorted(os.listdir(folder)):
 if name.endswith('.png'):
  path=os.path.join(folder,name)
  with open(path,'rb') as f: header=f.read(24)
  ok=header[:8]==b'\x89PNG\r\n\x1a\n'
  print('png',name,'valid_header',ok,'dimensions',struct.unpack('>II',header[16:24]) if ok else None,'bytes',os.path.getsize(path))
PY
# Experimental candidates can fail without blocking the plugin's main CI.
exit "$status"
