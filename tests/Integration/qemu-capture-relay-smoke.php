<?php
/**
 * Genuine QEMU/Chromium PNG through PHP's bounded WordPress-like relay.
 * Release gate uses a private fixture only; no live WordPress credentials.
 */
declare(strict_types=1);
$nojs = ($argv[3] ?? '') === 'nojs';
if (isset($argv[3]) && !$nojs) {
    fwrite(STDERR, "invalid fixed smoke mode\n");
    exit(6);
}
define('DIVI5_WC_MCP_DIR', rtrim($argv[1], '/') . '/');
require __DIR__ . '/../../src/Divi/ScreenshotEngineInterface.php';
require __DIR__ . '/../../src/Divi/QemuBrowserProbe.php';
require __DIR__ . '/../../src/Divi/QemuSameOriginRelay.php';
require __DIR__ . '/../../src/Divi/QemuScreenshotEngine.php';
$origin = 'https://example.test';
$document = $origin . '/draft/?_divi_mcp_ss_sig=SENSITIVE';
$hits = array();
$relay = new \CodeLearner\Divi5WooCommerceMCP\Divi\QemuSameOriginRelay(
    $document, $origin . '/',
    static function (string $url) use ($document, &$hits): array {
        $hits[] = $url;
        if ($url === $document) {
            return array('status'=>200, 'mime'=>'text/html', 'body'=>
                '<!doctype html><meta charset="utf-8">' .
                '<link rel="stylesheet" href="https://example.test/wp-content/screen.css?ver=1">' .
                '<body>MCP<script src="https://example.test/wp-content/screen.js?ver=1"></script>' .
                // The live Hostinger pages contain ~310 KiB of WordPress HTML.
                // Exercise gzip+virtio-serial transport with equivalent size,
                // while preserving the original real CSS/JS pixel assertion.
                str_repeat('<!-- Divi editor-rendered markup and styles fixture -->', 6500));
        }
        if ($url === 'https://example.test/wp-content/screen.css?ver=1') {
            return array('status'=>200, 'mime'=>'text/css',
                'body'=>'body{background:#d30000;color:white}');
        }
        if ($url === 'https://example.test/wp-content/screen.js?ver=1') {
            return array('status'=>200, 'mime'=>'application/javascript',
                'body'=>"document.body.style.backgroundColor='#00a050';document.body.dataset.ready='1';");
        }
        return array('status'=>404);
    }
);
// Independently exercise the identical distributed static helper directly,
// with no guest/Chromium and no signed document fetch. This distinguishes a
// host helper permission/connect failure from guestfwd/SLIRP failures.
$isolated = new \CodeLearner\Divi5WooCommerceMCP\Divi\QemuSameOriginRelay(
    $document, $origin . '/',
    static function (): array {
        throw new \RuntimeException('forbidden_probe_must_not_reach_upstream');
    }
);
$method = (new \ReflectionClass(\CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotEngine::class))
    ->getMethod('probe_helper_loopback');
$method->setAccessible(true);
$helper_result = $method->invoke(null,
    DIVI5_WC_MCP_DIR . 'browser/qemu-chromium159/host-loopback-relay', $isolated);
if ($helper_result !== 'pass' || !$isolated->helper_spawned()) {
    fwrite(STDERR, 'PHP_QEMU_HOST_HELPER_PROBE_FAILED class=' . $helper_result . "\n");
    exit(4);
}
echo "PHP_QEMU_HOST_HELPER_LOOPBACK_PASS\n";
$engine = new \CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotEngine();
$result = $engine->render_with_relay(
    array('url'=>$document, 'width'=>390, 'height'=>360, 'full_page'=>false,
          'format'=>'png', 'javascript'=>!$nojs),
    $relay
);
if (!$result['success']) {
    fwrite(STDERR, 'PHP_QEMU_SCREENSHOT_FAILED code=' . $result['error_code'] . "\n");
    // The engine itself creates only a static, bounded enum/count diagnostic.
    // Never print native output, signed fixture URL or private response bytes.
    foreach (($result['warnings'] ?? array()) as $warning) {
        if (is_string($warning) && strlen($warning) < 800 &&
            preg_match('/^qemu_capture_diagnostic:v10;[a-z0-9_=;\\-]+$/D', $warning)) {
            fwrite(STDERR, "PHP_QEMU_SAFE_DIAGNOSTIC " . $warning . "\n");
        }
    }
    exit(1);
}
if (!in_array($document, $hits, true) ||
    !in_array($origin . '/wp-content/screen.css?ver=1', $hits, true) ||
    (!$nojs && !in_array($origin . '/wp-content/screen.js?ver=1', $hits, true))) {
    fwrite(STDERR, "PHP_QEMU_SCREENSHOT_ASSETS_MISSING\n");
    exit(2);
}
// Keep the full gzip+virtio-serial pixel test mandatory even when the
// Chromium capture deadline is bounded: the original >300KiB WordPress
// document must have been accepted and actually sent over the guest wire.
$stats = $relay->statistics();
if (($stats['root_document_bytes'] ?? 0) <= 300000 ||
    ($stats['root_content_encoding'] ?? '') !== 'gzip' ||
    ($stats['root_wire_bytes'] ?? 0) < 1 ||
    ($stats['root_wire_bytes'] ?? PHP_INT_MAX) >= ($stats['root_document_bytes'] ?? 0) ||
    ($stats['serial_frames_queued'] ?? 0) < ($nojs ? 2 : 3) ||
    ($stats['serial_frames_sent'] ?? 0) < ($nojs ? 2 : 3)) {
    fwrite(STDERR, "PHP_QEMU_LARGE_GZIP_RELAY_ASSERTION_FAILED\n");
    exit(5);
}
if (($result['javascript_enabled'] ?? null) !== !$nojs ||
    !is_string($result['image_data']) || strlen($result['image_data']) > 26214400) {
    fwrite(STDERR, "PHP_QEMU_SCREENSHOT_INVALID_PNG\n");
    exit(3);
}
file_put_contents($argv[2], $result['image_data']);
echo ($nojs ? 'PHP_QEMU_CSS_ONLY_REAL_PNG_PASS requests=' : 'PHP_QEMU_GUESTFWD_REAL_PNG_PASS requests=') . count($hits) .
    ' bytes=' . strlen($result['image_data']) . "\n";
