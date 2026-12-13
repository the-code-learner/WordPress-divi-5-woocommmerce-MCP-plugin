<?php
/**
 * Genuine QEMU/Chromium PNG through PHP's bounded WordPress-like relay.
 * Release gate uses a private fixture only; no live WordPress credentials.
 */
declare(strict_types=1);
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
                '<body>MCP<script src="https://example.test/wp-content/screen.js?ver=1"></script>');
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
$engine = new \CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotEngine();
$result = $engine->render_with_relay(
    array('url'=>$document, 'width'=>390, 'height'=>360, 'full_page'=>false, 'format'=>'png'),
    $relay
);
if (!$result['success']) {
    fwrite(STDERR, 'PHP_QEMU_SCREENSHOT_FAILED code=' . $result['error_code'] . "\n");
    exit(1);
}
if (!in_array($document, $hits, true) ||
    !in_array($origin . '/wp-content/screen.css?ver=1', $hits, true) ||
    !in_array($origin . '/wp-content/screen.js?ver=1', $hits, true)) {
    fwrite(STDERR, "PHP_QEMU_SCREENSHOT_ASSETS_MISSING\n");
    exit(2);
}
if (!is_string($result['image_data']) || strlen($result['image_data']) > 26214400) {
    fwrite(STDERR, "PHP_QEMU_SCREENSHOT_INVALID_PNG\n");
    exit(3);
}
file_put_contents($argv[2], $result['image_data']);
echo 'PHP_QEMU_GUESTFWD_REAL_PNG_PASS requests=' . count($hits) .
    ' bytes=' . strlen($result['image_data']) . "\n";
