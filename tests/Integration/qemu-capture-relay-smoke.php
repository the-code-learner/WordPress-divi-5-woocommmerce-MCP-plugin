<?php
/**
 * Genuine QEMU/Chromium PNG through PHP's bounded WordPress-like relay.
 * Release gate uses a private fixture only; no live WordPress credentials.
 */
declare(strict_types=1);
$mode = $argv[3] ?? 'normal';
$capture_path = $argv[4] ?? 'auto';
$nojs = $mode === 'nojs' || $mode === 'stress-nojs' || $mode === 'fullpage-nojs';
$external = $mode === 'external-delayed' || $mode === 'external-empty';
$empty = $mode === 'external-empty';
$delayed = $mode === 'fullpage-delayed' || $mode === 'external-delayed';
$fullpage = $mode === 'fullpage' || $mode === 'fullpage-nojs' || $mode === 'fullpage-delayed';
$compositor = $mode === 'compositor';
$stress = $mode === 'stress' || $mode === 'stress-nojs' || $compositor;
$preset = $argv[5] ?? 'custom';
$anchor = $argv[6] ?? '';
require_once __DIR__ . '/../../src/Divi/ScreenshotPresets.php';
$geometry = \CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotPresets::resolve(array('preset'=>$preset,'width'=>390,'height'=>$fullpage ? null : 360,'full_page'=>$fullpage,'capture_path'=>$capture_path,'anchor'=>$anchor));
if ($geometry === null || $geometry['full_page'] !== $fullpage) { throw new RuntimeException('invalid fixture preset'); }
$width=$geometry['width'];
$height=$geometry['height'];
$capture_path=$geometry['capture_path'];
$anchor=$geometry['anchor'];
$capped=$preset !== 'custom' && $fullpage;
if (!in_array($mode, array('normal', 'nojs', 'stress', 'stress-nojs', 'fullpage', 'fullpage-nojs', 'compositor', 'fullpage-delayed', 'external-delayed', 'external-empty'), true)) {
    fwrite(STDERR, "invalid fixed smoke mode\n");
    exit(6);
}
define('DIVI5_WC_MCP_DIR', rtrim($argv[1], '/') . '/');
// CLI-only proof may exercise the exact authenticated runtime, not a
// reconstructed bundled guest. No real WordPress installation is used.
$ci_wp_root = getenv('MCP_CI_WP_ROOT');
if (is_string($ci_wp_root) && $ci_wp_root !== '') {
    define('ABSPATH', rtrim($ci_wp_root, '/') . '/');
    function wp_salt(string $scheme): string { return str_repeat('ci-runtime-only-secret', 4); }
}

require __DIR__ . '/../../src/Divi/ScreenshotEngineInterface.php';
require __DIR__ . '/../../src/Divi/QemuBrowserProbe.php';
require __DIR__ . '/../../src/Divi/ExternalScreenshotPolicy.php';
require __DIR__ . '/../../src/Divi/QemuSameOriginRelay.php';
require __DIR__ . '/../../src/Divi/QemuScreenshotEngine.php';
if (is_string($ci_wp_root) && $ci_wp_root !== '') {
    if (\CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore::source() !== 'persistent_verified'
        || \CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore::verified_file_count() !== 61) {
        throw new RuntimeException('fixture must use verified persistent runtime');
    }
}
$origin = $external ? 'https://example.org' : 'https://example.test';
$document = $external ? $origin.'/' : $origin . '/draft/?_divi_mcp_ss_sig=SENSITIVE';
$style_url=$external?'https://cdn.example.net/styles?theme=dark&version=2026':$origin.'/wp-content/screen.css?ver=1';
$script_url=$external?'https://cdn.example.net/library?build=2026&format=js':$origin.'/wp-content/screen.js?ver=1';
$config_url='https://api.example.net/config?theme=dark';
$hits = array();
$fixture = static function (string $url) use ($document,$origin,$style_url,$script_url,$config_url,$external, &$hits, $stress, $fullpage, $compositor, $capped, $anchor, $delayed, $empty): array {
        $hits[] = $url;
        if ($url === $document) {
            if ($empty) return array('status'=>200,'mime'=>'text/html','body'=>'<!doctype html><meta charset="utf-8"><body style="background:#760000"></body>');
            $extra = '';
            if ($stress || $delayed) {
                // Thirty authorized first-party requests and a DOM with
                // thousands of *actual elements*, not just HTML comments.
                // No live site text, credentials, draft URLs or cookies.
                for ($i = 1; $i <= ($compositor ? 89 : ($delayed ? 25 : 27)); ++$i) {
                    $extra .= '<link rel="stylesheet" href="'.$origin.'/wp-content/fixture-' .
                        sprintf('%02d', $i) . '.css?ver=1">';
                }
            }
            $markup = $stress
                ? str_repeat('<section class="et_pb_section"><div class="et_pb_row"><div class="et_pb_text">sample product item</div></div></section>', 3000)
                : ($fullpage
                    ? '<main style="height:' . ($capped ? '100000' : '1800') . 'px">Tall first-party page body</main>' .
                        str_repeat('<!-- Divi editor-rendered markup and styles fixture -->', 6500)
                    : str_repeat('<!-- Divi editor-rendered markup and styles fixture -->', 6500));
            if ($anchor !== '') {
                $markup='<div style="height:8000px">Before anchor</div><section id="section-2" style="background:#1450d3;height:8500px">Target</section>' . str_repeat('<!-- Divi editor-rendered markup and styles fixture -->',6500);
            }
            if ($compositor) {
                // Real painted layers, nested DOM, independent CSS resources.
                // Keep the center background visible for the existing red/green
                // pixel check. No real WordPress data or external requests.
                $layers = '';
                for ($i=1; $i<=89; ++$i) {
                    $layers .= '<div class="mcp-compositor-layer layer-' . $i . '">Card ' . $i . '</div>';
                }
                $markup = '<div class="mcp-compositor-scene">' . $layers . '</div>' . $markup;
            }
            return array('status'=>200, 'mime'=>'text/html', 'body'=>
                '<!doctype html><meta charset="utf-8">' .
                '<link rel="stylesheet" href="'.htmlspecialchars($external?substr($style_url,6):$style_url,ENT_QUOTES).'">' .
                $extra .
                '<body>MCP<script src="'.htmlspecialchars($script_url,ENT_QUOTES).'"></script>' .
                $markup);
        }
        if (($stress || $delayed) && preg_match('~^'.preg_quote($origin,'~').'/wp-content/fixture-[0-9]{2}\\.css\\?ver=1$~D', $url)) {
            if ($delayed) { usleep(650000); }
            $css = '.et_pb_section{display:block}.et_pb_row{min-height:1px}';
            if ($compositor && preg_match('/fixture-(\d{2})\.css/', $url, $m)) {
                $i=(int)$m[1];
                $css .= '.layer-'.$i.'{position:absolute;width:136px;height:110px;left:'
                    .($i%2===0 ? 8 : 246).'px;top:'.(($i*17)%230).'px;'
                    .'background:linear-gradient(135deg,#d9e3f2,#334155);'
                    .'transform:translateZ(0) rotate('.(($i%9)-4).'deg);'
                    .'will-change:transform;box-shadow:0 6px 12px #0005;'
                    .'filter:contrast(1.05);border-radius:8px;overflow:hidden}'
                    .'.mcp-compositor-scene{position:relative;height:360px}';
            }
            return array('status'=>200, 'mime'=>'text/css','body'=>$css);
        }
        if ($url === $style_url) {
            return array('status'=>200, 'mime'=>'text/css',
                'body'=>'body{background:#d30000;color:white}');
        }
        if ($url === $script_url) {
            $js=$external ? "fetch('".$config_url."').then(r=>r.json()).then(d=>{document.body.style.backgroundColor=d.color;document.body.dataset.ready='1';});" :
                "document.body.style.backgroundColor='#00a050';document.body.dataset.ready='1';";
            return array('status'=>200, 'mime'=>'application/javascript','body'=>$js);
        }
        if ($external && $url===$config_url) return array('status'=>200,'mime'=>'application/json','body'=>'{"color":"#00a050"}');
        return array('status'=>404);
    };
$relay=$external ? \CodeLearner\Divi5WooCommerceMCP\Divi\QemuSameOriginRelay::external($document,$fixture) :
    new \CodeLearner\Divi5WooCommerceMCP\Divi\QemuSameOriginRelay($document,$origin.'/',$fixture);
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
    \CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore::package_root() . 'host-loopback-relay', $isolated);
if ($helper_result !== 'pass' || !$isolated->helper_spawned()) {
    fwrite(STDERR, 'PHP_QEMU_HOST_HELPER_PROBE_FAILED class=' . $helper_result . "\n");
    exit(4);
}
echo "PHP_QEMU_HOST_HELPER_LOOPBACK_PASS\n";
$engine = new \CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotEngine();
$boot_observed=array();
\CodeLearner\Divi5WooCommerceMCP\Divi\QemuCaptureProgress::observe(
    static function(string $stage,array $counts) use (&$boot_observed):void {
        foreach ($counts as $key=>$value) {
            if (strpos($key,'boot_')===0) $boot_observed[$key]=max($boot_observed[$key]??0,$value);
        }
    }
);
$result = $engine->render_with_relay(
    array('url'=>$document, 'width'=>$width, 'height'=>$height, 'full_page'=>$fullpage, 'preset'=>$preset, 'anchor'=>$anchor,
          'format'=>'png', 'javascript'=>!$nojs, 'capture_path'=>$capture_path, 'source_type'=>$external?'external':'internal'),
    $relay
);
\CodeLearner\Divi5WooCommerceMCP\Divi\QemuCaptureProgress::observe(null);
echo 'BOOT_CHECKPOINTS '.json_encode($boot_observed).PHP_EOL;
if ($result['success'] && (($boot_observed['boot_kernel_console']??0)!==1 ||
    ($boot_observed['boot_early_init']??0)!==1 || ($boot_observed['boot_root_mounted']??0)!==1 ||
    ($boot_observed['boot_virtio_missing']??1)!==0 || ($boot_observed['boot_mount_failed']??1)!==0 ||
    ($boot_observed['boot_switch_failed']??1)!==0)) {
    throw new RuntimeException('actual successful boot checkpoint missing');
}
if ($result['success'] && is_string($ci_wp_root) && $ci_wp_root !== '') {
    foreach (array('boot_cmdline','boot_memory','boot_devtmpfs','boot_init_entered','boot_proc_begin','boot_proc_ok','boot_sys_begin',
        'boot_sys_ok','boot_dev_begin','boot_dev_ok') as $key) {
        if (($boot_observed[$key]??0)!==1) throw new RuntimeException('actual early mount checkpoint missing: '.$key);
    }
    foreach (array('boot_proc_failed','boot_sys_failed','boot_dev_failed') as $key) {
        if (($boot_observed[$key]??1)!==0) throw new RuntimeException('unexpected early mount failure: '.$key);
    }
}
if ($result['success'] && count(array_keys($hits,$document,true))!==1) {
    throw new RuntimeException('duplicate root document fetch');
}
if ($result['success'] && getenv('MCP_CI_EXPECT_RECOVERY')==='1' &&
    !in_array('qemu_capture_diagnostic:v10;boot_retry=1;first_vm_reaped=1',$result['warnings']??array(),true)) {
    throw new RuntimeException('forced recovery not proven');
}
if ($anchor === 'missing-fixture') {
    if (($result['success']??false) || ($result['error_code']??'') !== 'qemu_capture_anchor_not_found') {
        throw new RuntimeException('missing anchor did not fail explicitly');
    }
    echo "PNG_ANCHOR_MISSING_PASS\n";
    exit(0);
}
if ($anchor !== '' && ($result['anchor_applied']??false)!==true) {
    throw new RuntimeException('actual anchor positioning not confirmed');
}
if ($empty) {
    if (($result['success']??false) || ($result['error_code']??'')!=='qemu_capture_document_not_ready') {
        throw new RuntimeException('external empty document must not be accepted');
    }
    echo "EXTERNAL_EMPTY_REJECTED\n";
    exit(0);
}
if ($external && !array_filter($result['warnings']??array(),static function($w):bool {
    return is_string($w) && strpos($w,'qemu_capture_diagnostic:v10;external_ready=1;')===0
        && preg_match('/;net_ack=1;net_requests=[1-9][0-9]*;/', $w)===1;
})) throw new RuntimeException('external readiness evidence missing');
if (!$result['success']) {
    fwrite(STDERR, 'PHP_QEMU_SCREENSHOT_FAILED code=' . $result['error_code'] . "\n");
    // The engine itself creates only a static, bounded enum/count diagnostic.
    // Never print native output, signed fixture URL or private response bytes.
    foreach (($result['warnings'] ?? array()) as $warning) {
        if (is_string($warning) && strlen($warning) <= 4096 &&
            preg_match('/^qemu_capture_diagnostic:v10;[a-z0-9_=;\\-]+$/D', $warning)) {
            fwrite(STDERR, "PHP_QEMU_SAFE_DIAGNOSTIC " . $warning . "\n");
        }
    }
    exit(1);
}
if (!in_array($document, $hits, true) ||
    !in_array($style_url, $hits, true) ||
    (!$nojs && !in_array($script_url, $hits, true)) ||
    ($external && !in_array($config_url,$hits,true)) ||
    (($stress || $delayed) && count($hits) < 20) || ($compositor && count(array_unique($hits)) < 92)) {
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
if (is_string($ci_wp_root) && $ci_wp_root !== ''
    && !in_array('qemu_capture_diagnostic:v10;overlay_applied=1;proxy_applied=1;guest_shm_64m=1;capture_profile=cdp-bounded-boot-recovery-shm64-proxy-v8;capture_path=' . ($capture_path === 'auto' ? ($fullpage ? 'surface' : 'screencast') : $capture_path),
        $result['warnings'] ?? array(), true)) {
    throw new RuntimeException('actual capture overlay application not confirmed');
}
if ($capture_path === 'beginframe' &&
    !in_array('qemu_capture_diagnostic:v10;beginframe_first=1;beginframe_second=1;beginframe_png=1',
        $result['warnings'] ?? array(),true)) {
    throw new RuntimeException('actual explicit frame ACK and PNG markers not confirmed');
}
if (is_string($ci_wp_root) && $ci_wp_root !== '') {
    $health_ok=false;
    foreach (($result['warnings']??array()) as $warning) {
        if (is_string($warning) && preg_match('/^qemu_capture_diagnostic:v10;guest_health=observed;guest_mem_pre=(lt16m|16to64m|64to256m|ge256m);guest_shm_free_pre=(lt16m|16to64m|64to256m|ge256m);guest_browser_pre=(unknown|none|memory|gpu|renderer|storage);guest_mem_post=(lt16m|16to64m|64to256m|ge256m);guest_shm_free_post=(lt16m|16to64m|64to256m|ge256m);guest_browser_post=(unknown|none|memory|gpu|renderer|storage)(?:;page_nav_ack=[01];page_nav_error=[01];page_commit=[01];page_dom=[01];page_load=[01];page_paint=[01];page_contentful_paint=[01];page_lifecycle_ack=[01])?$/D',$warning)) {
            echo "GUEST_HEALTH_PROOF " . $warning . "\n";
            $health_ok=true;
        }
    }
    if (!$health_ok) { throw new RuntimeException('actual bounded guest health markers not confirmed'); }
    $page_ok=false;
    foreach (($result['warnings']??array()) as $warning) {
        if (is_string($warning) && preg_match('/;page_nav_ack=1;page_nav_error=0;page_commit=1;page_dom=[01];page_load=[01];page_paint=[01];page_contentful_paint=[01];page_lifecycle_ack=1$/D',$warning)) {
            echo "GUEST_PAGE_EVIDENCE_PROOF " . $warning . "\n";
            $page_ok=true;
        }
    }
    if (!$page_ok) { throw new RuntimeException('actual document commit/lifecycle evidence missing'); }
}
if ($fullpage && is_string($ci_wp_root) && $ci_wp_root !== '' && !in_array('qemu_capture_diagnostic:v10;fullpage_ready=1',$result['warnings']??array(),true)) {
    throw new RuntimeException('actual full-page readiness not proven');
}
if ($delayed) { echo 'FULLPAGE_DELAYED_READY_PASS requests='.count($hits).PHP_EOL; }
$image_height = is_string($result['image_data'] ?? null) && strlen($result['image_data']) >= 24
    ? (int) unpack('N', substr($result['image_data'], 20, 4))[1] : 0;
if (($result['javascript_enabled'] ?? null) !== !$nojs ||
    !is_string($result['image_data']) || strlen($result['image_data']) > 26214400 ||
    ($capped ? ($image_height !== 6000 || ($result['full_page_truncated'] ?? false) !== true) :
        ($fullpage ? ($image_height < 1800 || $image_height > 30000) : $image_height !== $height))) {
    fwrite(STDERR, "PHP_QEMU_SCREENSHOT_INVALID_PNG\n");
    exit(3);
}
if ($preset !== 'custom') { echo 'PNG_PRESET_PASS preset=' . $preset . ' width=' . $width . ' height=' . $image_height . ' truncated=' . (int)($result['full_page_truncated']??false) . PHP_EOL; }
file_put_contents($argv[2], $result['image_data']);
echo ($fullpage ? 'PHP_QEMU_FULL_PAGE_REAL_PNG_PASS requests=' :
    ($stress ? 'PHP_QEMU_LARGE_DOM_RELAY_PNG_PASS requests=' :
    ($nojs ? 'PHP_QEMU_CSS_ONLY_REAL_PNG_PASS requests=' :
    'PHP_QEMU_GUESTFWD_REAL_PNG_PASS requests='))) . count($hits) .
    ' image_height=' . $image_height . ' bytes=' . strlen($result['image_data']) . "\n";
