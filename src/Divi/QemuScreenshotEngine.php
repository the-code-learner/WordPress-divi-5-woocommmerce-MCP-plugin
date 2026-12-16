<?php
// phpcs:disable -- Restricted real-browser QEMU backend under live acceptance.
/**
 * Real viewport PNG capture using the packaged, network-restricted QEMU guest.
 *
 * Browser never sees the WordPress hostname, preview HMAC or user cookies.
 * Only safe static assets and the pinned root document may cross the relay.
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

// CLI/QEMU acceptance probes may require this class without Composer.
require_once __DIR__ . '/QemuRuntimeStore.php';
require_once __DIR__ . '/QemuCaptureOverlay.php';
require_once __DIR__ . '/QemuCaptureProgress.php';

final class QemuScreenshotEngine implements ScreenshotEngineInterface {
    private const MAX_ENCODED = 36700160;
    private const MAX_PNG = 26214400;
    private const DEADLINE_SECONDS = 135;
    private const EARLY_BOOT_SECONDS = 40;
    private const BEGIN = 'MCP_CAPTURE_PNG_BEGIN';
    private const END = 'MCP_CAPTURE_PNG_END';

    public static function register($engine, array $context = array()) {
        return $engine instanceof ScreenshotEngineInterface ? $engine : new self();
    }

    public function id(): string {
        return 'qemu-chromium159-restricted-wordpress';
    }

    public function is_available(): bool {
        $package = QemuBrowserProbe::package_status();
        return !empty($package['qemu_package_present']) &&
            PHP_OS_FAMILY === 'Linux' &&
            in_array(php_uname('m'), array('x86_64', 'amd64'), true) &&
            function_exists('stream_socket_server') &&
            function_exists('proc_open') &&
            function_exists('proc_get_status') &&
            function_exists('proc_terminate');
    }

    private static function error(string $code): array {
        // Fixed codes/messages only; no native output, signed URL or file paths.
        $messages = array(
            'qemu_capture_overlay_invalid' => 'The release-owned capture overlay is missing, incompatible or did not activate.',
            'qemu_capture_unavailable' => 'The packaged QEMU capture backend is unavailable.',
            'qemu_capture_anchor_not_found' => 'The requested HTML anchor was not found in the rendered document.',
            'qemu_capture_anchor_unavailable' => 'The browser could not position the requested HTML anchor.',
            'qemu_capture_unsupported' => 'Only bounded PNG viewport or full-page captures are currently supported.',
            'qemu_capture_origin_invalid' => 'The WordPress screenshot URL is not the configured site origin.',
            'qemu_capture_relay_failed' => 'The host could not start the private Unix asset relay.',
            'qemu_capture_process_failed' => 'The host could not start the packaged QEMU process.',
            'qemu_capture_early_boot_stalled' => 'The isolated guest did not reach early init before the boot deadline.',
            'qemu_capture_document_not_ready' => 'The document did not finish loading and rendering within the bounded capture interval.',
            'qemu_capture_timeout' => 'The isolated Chromium did not finish within the deadline.',
            'qemu_capture_guest_failed' => 'The isolated browser did not complete the requested PNG capture.',
            'qemu_capture_png_invalid' => 'The guest did not return valid bounded PNG bytes.',
            'qemu_capture_document_unavailable' => 'The isolated browser captured a non-HTML or unavailable WordPress root document.',
        );
        return array('success' => false, 'error_code' => $code, 'error_message' => $messages[$code] ?? 'QEMU capture failed.');
    }

    public function render(array $request): array {
        if (!isset($request['url']) || !is_string($request['url']) || !function_exists('home_url')) {
            return self::error('qemu_capture_origin_invalid');
        }
        try {
            $relay = new QemuSameOriginRelay($request['url'], home_url('/'), null, $request['preview_url_factory'] ?? null);
        } catch (\Throwable $e) {
            return self::error('qemu_capture_origin_invalid');
        }
        return $this->render_with_relay($request, $relay);
    }

    /**
     * CI supplies a deterministic in-memory frontend fixture; production
     * uses the WordPress HTTP API through render() exclusively.
     */
    public function render_with_relay(array $request, QemuSameOriginRelay $relay): array {
        $deadline = microtime(true) + self::DEADLINE_SECONDS;
        $first = $this->render_attempt($request,$relay,$deadline,true);
        if (($first['error_code']??'') !== 'qemu_capture_early_boot_stalled' ||
            ($relay->statistics()['requests']??-1)!==0 ||
            microtime(true) + 35 >= $deadline) { return $first; }
        QemuCaptureProgress::report('qemu_boot_retry',array('boot_retry'=>1));
        $second=$this->render_attempt($request,$relay,$deadline,false);
        $warnings=$second['warnings']??array();
        // Preserve the existing overlay/health/BeginFrame acceptance markers.
        $warnings[]='qemu_capture_diagnostic:v10;boot_retry=1;first_vm_reaped=1';
        // Preserve first-attempt phase evidence on failures without exceeding
        // the existing bounded warning inventory on successful images.
        if (empty($second['success']) && isset($first['warnings'][0])) {
            $warnings[]=$first['warnings'][0];
        }
        $second['warnings']=$warnings;
        return $second;
    }

    private function render_attempt(array $request, QemuSameOriginRelay $relay, float $deadline, bool $first_attempt): array {
        QemuCaptureProgress::report('runtime_verify');
        if (!$this->is_available()) {
            return self::error('qemu_capture_unavailable');
        }
        $width = $request['width'] ?? null;
        $full_page = $request['full_page'] ?? false;
        // A full-page image retains an ordinary 900px-high browser viewport;
        // CDP then measures document height without changing responsive CSS.
        $preset = $request['preset'] ?? 'custom';
        $anchor = $request['anchor'] ?? '';
        if (!is_string($anchor) || ($anchor !== '' && !preg_match('/^[A-Za-z0-9_.:-]{1,128}$/D',$anchor))) {
            return self::error('qemu_capture_unsupported');
        }
        $capped = $full_page === true && in_array($preset,array('mobile_full_page','laptop_full_page'),true);
        $height = $full_page === true && !$capped ? 900 : ($request['height'] ?? null);
        $max_height = $capped ? 6000 : 30000;
        $javascript = $request['javascript'] ?? true;
        $external_capture = ($request['source_type'] ?? '') === 'external';
        $requested_path = $request['capture_path'] ?? 'auto';
        if (!in_array($requested_path,array('auto','surface','view','screencast','beginframe'),true)
            || ($full_page === true && !in_array($requested_path,array('auto','surface'),true))) {
            return self::error('qemu_capture_unsupported');
        }
        $expected_path = $requested_path === 'auto' ? ($full_page === true ? 'surface' : 'screencast') : $requested_path;
        if (!is_bool($javascript) || !is_bool($full_page)) {
            return self::error('qemu_capture_unsupported');
        }
        if (!is_int($width) || $width < 240 || $width > 4096 ||
            !is_int($height) || $height < 100 || $height > 8192 ||
            ($request['format'] ?? '') !== 'png') {
            return self::error('qemu_capture_unsupported');
        }

        $root = QemuRuntimeStore::package_root();
        $paths = array(
            'launcher' => $root . 'qemu/run-qemu',
            'binary' => $root . 'qemu/bin/qemu-system-x86_64',
            'loader' => $root . 'qemu/lib/ld-linux-x86-64.so.2',
            'helper' => $root . 'host-loopback-relay',
            'kernel' => $root . 'guest-vmlinuz',
            'initrd' => $root . 'guest-small.cpio.gz',
            'disk' => $root . 'guest-root.qcow2',
        );
        $overlay_required = QemuRuntimeStore::source() === 'persistent_verified';
        if (($expected_path === 'beginframe' || $anchor !== '' || $capped) && !$overlay_required) { return self::error('qemu_capture_overlay_invalid'); }
        if ($overlay_required) {
            $overlay = QemuCaptureOverlay::resolve();
            if ($overlay === null) { return self::error('qemu_capture_overlay_invalid'); }
            $paths['initrd'] = $overlay;
        }
        foreach ($paths as $path) {
            if (!is_file($path) || is_link($path)) {
                return self::error('qemu_capture_unavailable');
            }
        }
        foreach (array('launcher', 'binary', 'loader', 'helper') as $key) {
            $path = $paths[$key];
            if (!is_executable($path) && is_writable($path)) {
                @chmod($path, 0755);
                clearstatcache(true, $path);
            }
            if (!is_executable($path)) {
                return self::error('qemu_capture_unavailable');
            }
        }

        QemuCaptureProgress::report('relay_listen');
        try {
            $socket_path = $relay->listen_unix();
        } catch (\Throwable $e) {
            return self::error('qemu_capture_relay_failed');
        }
        // The guest-facing address and destination helper are fixed. Browser
        // args are numeric. The signed URL never leaves host PHP memory.
        $args = array(
            $paths['launcher'], '-machine', 'microvm',
            '-accel', 'tcg,thread=single,tb-size=128', '-cpu', 'max',
            // Instruction-based virtual time avoids PIT/TSC calibration stalls
            // reproduced under single-core host CPU contention. Keep the
            // existing wall-clock watchdog and capture deadline unchanged.
            '-icount', 'shift=auto,align=off,sleep=on',
            '-smp', '1', '-m', '896M', '-nodefaults',
            // No host AF_INET socket and no QEMU SLIRP dependency.
            // Chromium reaches a guest-only 10.0.2.100/32 listener; its
            // allowed HTTP request lines travel via virtio-serial to PHP.
            '-nic', 'none',
            '-chardev', 'socket,id=mcp_serial,path=' . $socket_path,
            '-device', 'virtio-serial-device,id=mcpserial',
            // microvm officially supports virtconsole with a virtio-mmio bus.
            '-device', 'virtconsole,chardev=mcp_serial',
            '-display', 'none', '-serial', 'stdio', '-monitor', 'none',
            '-no-reboot', '-snapshot',
            '-drive', 'if=none,id=rootdisk,format=qcow2,cache=writeback,file=' . $paths['disk'],
            '-device', 'virtio-blk-device,drive=rootdisk',
            '-kernel', $paths['kernel'], '-initrd', $paths['initrd'],
            '-append', 'console=ttyS0,115200 rdinit=/init loglevel=7 panic=5 mcp_capture=1 mcp_serial=1 mcp_cdp=1 mcp_nojs=' . ($javascript ? '0' : '1') . ' mcp_width=' . $width . ' mcp_height=' . $height . ' mcp_fullpage=' . ($full_page ? '1' : '0') . ' mcp_capture_path=' . $expected_path . ($external_capture ? ' mcp_external_capture=1' : '') . ($capped ? ' mcp_fullpage_cap=6000' : '') . ($anchor !== '' ? ' mcp_anchor_hex=' . bin2hex($anchor) : ''),
        );
        if ($overlay_required) {
            $watchdog = QemuCaptureOverlay::watchdog();
            if ($watchdog === null || (!is_executable($watchdog) && (!@chmod($watchdog,0755) || !is_executable($watchdog)))) {
                $relay->close();
                return self::error('qemu_capture_overlay_invalid');
            }
            $args = array_merge(array($watchdog,(string)getmypid()),$args);
        }
        $env = array('PATH' => '/usr/bin:/bin', 'HOME' => '/tmp',
            'LANG' => 'C', 'TMPDIR' => sys_get_temp_dir());
        $pipes = array();
        $descriptors = array(0=>array('pipe','r'), 1=>array('pipe','w'), 2=>array('pipe','w'));
        $capture_started_at = microtime(true);
        QemuCaptureProgress::report('qemu_spawn');
        $proc = @proc_open($args, $descriptors, $pipes, null, $env, array('bypass_shell'=>true));
        if (!is_resource($proc)) {
            $relay->close();
            return self::error('qemu_capture_process_failed');
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $prefix = '';
        $base64 = '';
        $started = false;
        $finished = false;
        $too_large = false;
        $timed_out = false;
        $exit = null;
        $qemu_stderr_tail = '';
        // Sticky bounded boot observations survive rolling serial-buffer truncation.
        $boot = array('boot_kernel_console'=>0,'boot_early_init'=>0,'boot_root_mounted'=>0,
            'boot_virtio_missing'=>0,'boot_mount_failed'=>0,'boot_switch_failed'=>0,
            'boot_cmdline'=>0,'boot_memory'=>0,'boot_rcu'=>0,'boot_clocksource'=>0,'boot_devtmpfs'=>0,'boot_pci'=>0,'boot_initramfs_wait'=>0,'boot_initramfs_unpack'=>0,'boot_initramfs_freed'=>0,'boot_run_init'=>0,'boot_init_entered'=>0,'boot_proc_begin'=>0,'boot_proc_ok'=>0,'boot_proc_failed'=>0,'boot_sys_begin'=>0,'boot_sys_ok'=>0,'boot_sys_failed'=>0,'boot_dev_begin'=>0,'boot_dev_ok'=>0,'boot_dev_failed'=>0);
        $boot_tail = '';
        $observe_boot = static function (string $chunk) use (&$boot,&$boot_tail): void {
            $candidate = $boot_tail . $chunk;
            foreach (array('boot_kernel_console'=>'Linux version ',
                'boot_early_init'=>'GUEST_EARLY_INIT_STARTED',
                'boot_root_mounted'=>'GUEST_EXT4_ROOT_MOUNTED',
                'boot_virtio_missing'=>'GUEST_VIRTIO_BLOCK_NOT_FOUND',
                'boot_mount_failed'=>'GUEST_EXT4_MOUNT_FAILED',
                'boot_switch_failed'=>'GUEST_SWITCH_ROOT_FAILED',
                'boot_cmdline'=>'Kernel command line:',
                'boot_memory'=>'Memory:',
                'boot_rcu'=>'Hierarchical RCU',
                'boot_clocksource'=>'clocksource:',
                'boot_devtmpfs'=>'devtmpfs: initialized',
                'boot_pci'=>'PCI: Probing PCI hardware',
                'boot_initramfs_wait'=>'Waiting for root device',
                'boot_initramfs_unpack'=>'Trying to unpack rootfs image as initramfs',
                'boot_initramfs_freed'=>'Freeing initrd memory:',
                'boot_run_init'=>'Run /init as init process',
                'boot_init_entered'=>'GUEST_INIT_ENTERED',
                'boot_proc_begin'=>'GUEST_INIT_PROC_BEGIN',
                'boot_proc_ok'=>'GUEST_INIT_PROC_OK',
                'boot_proc_failed'=>'GUEST_INIT_PROC_FAILED',
                'boot_sys_begin'=>'GUEST_INIT_SYS_BEGIN',
                'boot_sys_ok'=>'GUEST_INIT_SYS_OK',
                'boot_sys_failed'=>'GUEST_INIT_SYS_FAILED',
                'boot_dev_begin'=>'GUEST_INIT_DEV_BEGIN',
                'boot_dev_ok'=>'GUEST_INIT_DEV_OK',
                'boot_dev_failed'=>'GUEST_INIT_DEV_FAILED') as $key=>$marker) {
                if (strpos($candidate,$marker)!==false) { $boot[$key]=1; }
            }
            $boot_tail=substr($candidate,-128);
        };
        $early_boot_stalled = false;
        $early_deadline = min($deadline,$capture_started_at+self::EARLY_BOOT_SECONDS);
        try {
            while (true) {
                if (QemuCaptureProgress::due('qemu_poll')) {
                    $checkpoint = $relay->statistics();
                    $checkpoint['host_elapsed_ms'] = (int) ((microtime(true)-$capture_started_at)*1000);
                    $checkpoint['overlay_applied'] = (int) (strpos($prefix,'GUEST_CAPTURE_OVERLAY_APPLIED') !== false);
                    $checkpoint['guest_boot'] = (int) (strpos($prefix,'GUEST_CHROME_BOOTED') !== false);
                    $checkpoint['guest_shm_64m'] = (int) (strpos($prefix,'GUEST_CAPTURE_SHM_64M') !== false);
                    $checkpoint['png_begin'] = (int) $started;
                    $checkpoint['png_end'] = (int) $finished;
                    QemuCaptureProgress::report('qemu_poll',array_merge($checkpoint,$boot));
                }
                // Check the deadline before starting another potentially
                // blocking WordPress upstream request, not only after it.
                if (microtime(true) >= $deadline) {
                    $timed_out = true;
                    QemuCaptureProgress::report('qemu_timeout_kill');
                    proc_terminate($proc, 9);
                    break;
                }
                $relay->poll_serial();
                $out = @stream_get_contents($pipes[1]);
                if (is_string($out) && $out !== '') {
                    if (!$started) { $observe_boot($out); }
                    self::collect($out, $prefix, $base64, $started, $finished);
                }
                // Native stderr stays private. Retain at most a bounded tail
                // to classify known QEMU/SLIRP failures into fixed enum codes.
                // Never return stderr, paths, guest output, or relay secrets.
                $stderr_chunk = @stream_get_contents($pipes[2]);
                if (is_string($stderr_chunk) && $stderr_chunk !== '') {
                    $qemu_stderr_tail = substr($qemu_stderr_tail . $stderr_chunk, -4096);
                }
                if (strlen($base64) > self::MAX_ENCODED) {
                    $too_large = true;
                    QemuCaptureProgress::report('qemu_output_limit_kill');
                    proc_terminate($proc, 9);
                    break;
                }
                if ($overlay_required && $first_attempt && microtime(true)>=$early_deadline &&
                    !$boot['boot_early_init'] && ($relay->statistics()['requests']??-1)===0 &&
                    !$started && !$finished) {
                    // TERM asks our fixed supervisor to kill and reap only its own child.
                    $early_boot_stalled=proc_terminate($proc,15);
                    if ($early_boot_stalled) { break; }
                }
                $status = proc_get_status($proc);
                if (!$status['running']) {
                    $exit = (int) $status['exitcode'];
                    QemuCaptureProgress::report('qemu_exited');
                    $tail = @stream_get_contents($pipes[1]);
                    if (is_string($tail) && $tail !== '') {
                        if (!$started) { $observe_boot($tail); }
                        self::collect($tail, $prefix, $base64, $started, $finished);
                    }
                    $err_tail = @stream_get_contents($pipes[2]);
                    if (is_string($err_tail) && $err_tail !== '') {
                        $qemu_stderr_tail = substr($qemu_stderr_tail . $err_tail, -4096);
                    }
                    break;
                }
                if (microtime(true) >= $deadline) {
                    $timed_out = true;
                    QemuCaptureProgress::report('qemu_timeout_kill');
                    proc_terminate($proc, 9);
                    break;
                }
                usleep(12000);
            }
        } finally {
            QemuCaptureProgress::report('qemu_close_pipes');
            fclose($pipes[1]);
            fclose($pipes[2]);
            QemuCaptureProgress::report('qemu_proc_close');
            $closed = proc_close($proc);
            QemuCaptureProgress::report('relay_close');
            $relay->close();
            QemuCaptureProgress::report('qemu_closed');
            if ($exit === null || $exit < 0) {
                $exit = $closed;
            }
        }
        // Only the supervisor's explicit reaped-child result admits one retry.
        if ($early_boot_stalled && $exit===123 && ($relay->statistics()['requests']??-1)===0) {
            $result=self::error('qemu_capture_early_boot_stalled');
            $diagnostic='qemu_capture_diagnostic:v10;first_vm_reaped=1;early_boot_stalled=1';
            foreach ($boot as $key=>$value) { $diagnostic.=';'.$key.'='.$value; }
            $result['warnings']=array($diagnostic);
            return $result;
        }
        // Capture the elapsed time before unrelated post-failure loopback
        // probes can add delay; this is QEMU process duration only.
        $capture_elapsed_ms = min(135000, max(0, (int) round((microtime(true) - $capture_started_at) * 1000)));
        // Timeout diagnostics must go through the same strictly bounded,
        // privacy-safe phase classifier as a failed guest capture.
        if ($too_large) {
            return self::error('qemu_capture_png_invalid');
        }
        $overlay_applied = strpos($prefix, 'GUEST_CAPTURE_OVERLAY_APPLIED') !== false;
        $proxy_applied = strpos($prefix, 'GUEST_SERIAL_PROXY_OVERLAY_APPLIED') !== false;
        $shm_verified = strpos($prefix, 'GUEST_CAPTURE_SHM_64M') !== false
            && strpos($prefix, 'GUEST_CAPTURE_SHM_OTHER') === false
            && strpos($prefix, 'GUEST_CAPTURE_SHM_256M') === false;
        $paths_seen = array();
        foreach (array('surface','view','screencast','beginframe') as $path_name) {
            if (strpos($prefix,'GUEST_CAPTURE_PATH_' . strtoupper($path_name)) !== false) { $paths_seen[]=$path_name; }
        }
        $capture_path = count($paths_seen) === 1 ? $paths_seen[0] : 'unknown';
        $path_verified = $capture_path === $expected_path
            && ($expected_path !== 'beginframe' || strpos($prefix,'GUEST_BEGINFRAME_LAUNCHER_APPLIED') !== false);
        $beginframe_verified = $path_verified
            && strpos($prefix,'GUEST_BEGINFRAME_FIRST_ACK') !== false
            && strpos($prefix,'GUEST_BEGINFRAME_SECOND_ACK') !== false
            && strpos($prefix,'GUEST_BEGINFRAME_PNG_OK') !== false;
        $health = '';
        foreach (array('pre','post') as $stage) {
            $pattern = '/(?:^|\n)GUEST_HEALTH_' . strtoupper($stage)
                . ' mem=(unknown|lt16m|16to64m|64to256m|ge256m) shm=(unknown|lt16m|16to64m|64to256m|ge256m) browser=(unknown|none|memory|gpu|renderer|storage)(?:\r?\n|$)/';
            if (preg_match($pattern,$prefix,$matches)) {
                $health .= ';guest_mem_' . $stage . '=' . $matches[1]
                    . ';guest_shm_free_' . $stage . '=' . $matches[2]
                    . ';guest_browser_' . $stage . '=' . $matches[3];
            }
        }
        $page_evidence = '';
        $external_ready = false;
        if (preg_match('/(?:^|\n)GUEST_PAGE_EVIDENCE nav_ack=([01]) nav_error=([01]) commit=([01]) dom=([01]) load=([01]) paint=([01]) contentful_paint=([01]) lifecycle_ack=([01])(?:\r?\n|$)/',$prefix,$page_matches)) {
            $external_ready = $page_matches[1]==='1' && $page_matches[2]==='0' && $page_matches[3]==='1'
                && $page_matches[4]==='1' && $page_matches[5]==='1' && $page_matches[7]==='1';
            foreach (array('nav_ack','nav_error','commit','dom','load','paint','contentful_paint','lifecycle_ack') as $index=>$field) {
                $page_evidence .= ';page_' . $field . '=' . $page_matches[$index+1];
            }
        }
        $network_evidence = '';
        if ($external_capture && preg_match('/(?:^|\n)GUEST_NETWORK_EVIDENCE ack=([01]) requests=([0-9]{1,4}) other_origin=([0-9]{1,4}) finished=([0-9]{1,4}) failed=([0-9]{1,4}) http_error=([0-9]{1,4}) script_failed=([0-9]{1,4}) image_failed=([0-9]{1,4}) font_failed=([0-9]{1,4}) media_failed=([0-9]{1,4}) xhr_failed=([0-9]{1,4}) canceled=([0-9]{1,4})(?:\r?\n|$)/',$prefix,$network_matches)) {
            foreach (array('ack','requests','other_origin','finished','failed','http_error','script_failed','image_failed','font_failed','media_failed','xhr_failed','canceled') as $index=>$field) {
                $network_evidence .= ';net_' . $field . '=' . min(4096,(int)$network_matches[$index+1]);
            }
        }
        $anchor_applied = preg_match('/(?:^|\n)GUEST_ANCHOR_APPLIED(?:\r?\n|$)/',$prefix) === 1;
        $fullpage_ready = preg_match('/(?:^|\n)GUEST_FULLPAGE_READY(?:\r?\n|$)/',$prefix) === 1;
        if ($timed_out || !$finished || $exit !== 0 || strpos($prefix, 'GUEST_CAPTURE_EXIT=0') === false
            || ($full_page && $overlay_required && !$fullpage_ready)
            || ($external_capture && !$external_ready)
            || ($anchor !== '' && !$anchor_applied)
            || ($overlay_required && (!$overlay_applied || !$proxy_applied || !$shm_verified || !$path_verified))
            || ($expected_path === 'beginframe' && !$beginframe_verified)) {
            // Fixed, privacy-safe acceptance markers; no native output,
            // HTML, signed preview links, secrets or raw error strings.
            // Snapshot actual guestfwd traffic BEFORE the independent
            // host-only probe. The probe must never masquerade as guest hits.
            $statistics = $relay->statistics();
            // Snapshot QEMU guestfwd helper activity before the independent
            // direct-helper probe overwrites the relay's per-listener marker.
            $guest_helper_spawned = $relay->helper_spawned();
            $qemu_host_error = self::classify_qemu_host_stderr($qemu_stderr_tail);
            // The guest may have been killed with a helper still active.
            // Avoid new socket tests on timeout: return observed phases only.
            QemuCaptureProgress::report('failure_probe');
            $php_probe = $timed_out ? 'skipped' : self::probe_php_loopback();
            $helper_probe = $timed_out ? 'skipped' : self::probe_helper_loopback($paths['helper'], $relay);
            $capture_rc = -1;
            if (preg_match('/(?:^|\\n)GUEST_CAPTURE_EXIT=([0-9]{1,3})(?:\\r?\\n|$)/', $prefix, $matches)) {
                $capture_rc = min(255, (int) $matches[1]);
            }
            $safe_exit = is_int($exit) && $exit >= 0 && $exit <= 255 ? $exit : -1;
            $safe_root = isset($statistics['root_upstream_status']) &&
                is_int($statistics['root_upstream_status'])
                ? $statistics['root_upstream_status'] : -1;
            // Accept only guest-written fixed vocabulary. Native Chromium log
            // lines and arbitrary guest output are never returned over MCP.
            $reason = 'none';
            if (preg_match('/(?:^|\\n)GUEST_CAPTURE_REASON_(WRAPPER|TIMEOUT|EMPTY|LIBRARY|SANDBOX|MEMORY|PERMISSION|NETWORK|SIGNAL|OTHER)(?:\\r?\\n|$)/', $prefix, $reason_matches)) {
                $reason = strtolower($reason_matches[1]);
            }
            $diagnostic = sprintf(
                'qemu_capture_diagnostic:v10;transport=virtio_serial;serial_ready=%d;serial_failed=%d;timed_out=%d;kernel_boot=%d;guest_boot=%d;capture_done=%d;exit=%d;network_ready=%d;network_failed=%d;route_ready=%d;route_failed=%d;browser_started=%d;capture_rc=%d;reason=%s;probe_ok=%d;probe_failed=%d;qemu_host=%s;guest_helper_spawned=%d;php_loopback=%s;helper_direct=%s;png_begin=%d;png_end=%d;accepts=%d;authenticated=%d;requests=%d;blocked=%d;upstream_failures=%d;root_http=%d;root_result=%s;root_bytes=%d;root_fetch_ms=%d;serial_queued=%d;serial_sent=%d;serial_bytes=%d;serial_pending=%d;root_wire=%d;root_encoding=%s;request_first_ms=%d;request_last_ms=%d;requests_after60s=%d;host_elapsed_ms=%d',
                (int) (strpos($prefix, 'GUEST_CAPTURE_SERIAL_READY') !== false),
                (int) (strpos($prefix, 'GUEST_CAPTURE_SERIAL_FAILED') !== false),
                (int) $timed_out,
                $boot['boot_kernel_console'],
                (int) (strpos($prefix, 'GUEST_CHROME_BOOTED') !== false),
                (int) (strpos($prefix, 'GUEST_CAPTURE_DONE') !== false),
                $safe_exit,
                (int) (strpos($prefix, 'GUEST_CAPTURE_NETWORK_READY') !== false),
                (int) (strpos($prefix, 'GUEST_CAPTURE_NETWORK_FAILED') !== false),
                (int) (strpos($prefix, 'GUEST_CAPTURE_ROUTE_READY') !== false),
                (int) (strpos($prefix, 'GUEST_CAPTURE_ROUTE_FAILED') !== false),
                (int) (strpos($prefix, 'GUEST_CAPTURE_BROWSER_STARTED') !== false),
                $capture_rc, $reason,
                (int) (strpos($prefix, 'GUEST_CAPTURE_HTTP_PROBE_OK') !== false),
                (int) (strpos($prefix, 'GUEST_CAPTURE_HTTP_PROBE_FAILED') !== false),
                $qemu_host_error, (int) $guest_helper_spawned,
                $php_probe, $helper_probe,
                (int) $started, (int) $finished,
                min(128, (int) ($statistics['accepted'] ?? 0)),
                min(128, (int) ($statistics['authenticated'] ?? 0)),
                min(128, (int) ($statistics['requests'] ?? 0)),
                min(128, (int) ($statistics['blocked'] ?? 0)),
                min(128, (int) ($statistics['upstream_failures'] ?? 0)),
                $safe_root,
                self::safe_root_result($statistics['root_document_result'] ?? null),
                min(2097152, max(0, (int) ($statistics['root_document_bytes'] ?? 0))),
                min(30000, max(0, (int) ($statistics['root_fetch_ms'] ?? 0))),
                min(128, max(0, (int) ($statistics['serial_frames_queued'] ?? 0))),
                min(128, max(0, (int) ($statistics['serial_frames_sent'] ?? 0))),
                min(30000000, max(0, (int) ($statistics['serial_bytes_sent'] ?? 0))),
                min(2105348, max(0, (int) ($statistics['serial_pending_bytes'] ?? 0))),
                min(2097152, max(0, (int) ($statistics['root_wire_bytes'] ?? 0))),
                ($statistics['root_content_encoding'] ?? '') === 'gzip' ? 'gzip' : 'identity',
                min(135000, max(-1, (int) ($statistics['request_first_ms'] ?? -1))),
                min(135000, max(-1, (int) ($statistics['request_last_ms'] ?? -1))),
                min(129, max(0, (int) ($statistics['requests_after60s'] ?? 0))),
                $capture_elapsed_ms
            );
            foreach ($boot as $key=>$value) { $diagnostic .= ';'.$key.'='.$value; }
            // Guest emits ONLY fixed CDP error markers; never send raw CDP
            // frames, navigation targets or stdout to a user-facing Ability.
            $cdp_error = 'none';
            if (strpos($prefix, 'GUEST_CDP_READ_TIMEOUT') !== false) {
                $cdp_error = 'read_timeout';
            } elseif (strpos($prefix, 'GUEST_CDP_PEER_CLOSED') !== false) {
                $cdp_error = 'peer_closed';
            } elseif (strpos($prefix, 'GUEST_CDP_PROTOCOL_ERROR') !== false) {
                $cdp_error = 'protocol';
            } elseif (strpos($prefix, 'GUEST_CDP_ACK_TIMEOUT') !== false) {
                $cdp_error = 'ack_timeout';
            } elseif (strpos($prefix, 'GUEST_CDP_COMMAND_ERROR') !== false) {
                $cdp_error = 'command_error';
            } elseif (strpos($prefix, 'GUEST_CDP_DIMENSIONS_INVALID') !== false) {
                $cdp_error = 'dimensions_invalid';
            }
            $cdp_stage = 'unknown';
            foreach (array(
                'PAGE' => 'page',
                'VIEWPORT' => 'viewport',
                'SCRIPT' => 'script',
                'NAVIGATE' => 'navigate',
                'DRAIN' => 'drain',
                'STOP' => 'stop',
                'LAYOUT' => 'layout',
                'ACTIVATE' => 'activate',
                'CAPTURE' => 'capture',
            ) as $marker => $label) {
                if (strpos($prefix, 'GUEST_CDP_STAGE_' . $marker) !== false) {
                    $cdp_stage = $label;
                    break;
                }
            }
            $diagnostic .= ';cdp_error=' . $cdp_error . ';cdp_stage=' . $cdp_stage
                . ';overlay_required=' . (int) $overlay_required . ';overlay_applied=' . (int) $overlay_applied . ';proxy_applied=' . (int) $proxy_applied
                . ';guest_shm_64m=' . (int) $shm_verified . ';capture_path=' . $capture_path
                 . ';screencast_ack=' . (int)(strpos($prefix,'GUEST_SCREENCAST_ACK') !== false)
                 . ';screencast_frame=' . (int)(strpos($prefix,'GUEST_SCREENCAST_FRAME') !== false)
                 . ';screencast_png=' . (int)(strpos($prefix,'GUEST_SCREENCAST_VALID_PNG') !== false)
                 . ';beginframe_first=' . (int)(strpos($prefix,'GUEST_BEGINFRAME_FIRST_ACK') !== false)
                 . ';beginframe_second=' . (int)(strpos($prefix,'GUEST_BEGINFRAME_SECOND_ACK') !== false)
                 . ';beginframe_png=' . (int)(strpos($prefix,'GUEST_BEGINFRAME_PNG_OK') !== false) 
                 . ';beginframe_damage_yes=' . (int)(strpos($prefix,'GUEST_BEGINFRAME_DAMAGE_YES') !== false)
                 . ';beginframe_damage_no=' . (int)(strpos($prefix,'GUEST_BEGINFRAME_DAMAGE_NO') !== false)
                 . ';beginframe_data_absent=' . min(6,substr_count($prefix,'GUEST_BEGINFRAME_DATA_ABSENT'))
                 . ';beginframe_data_present=' . (int)(strpos($prefix,'GUEST_BEGINFRAME_DATA_PRESENT') !== false)
                 . ';beginframe_data_invalid=' . (int)(strpos($prefix,'GUEST_BEGINFRAME_DATA_INVALID') !== false) . $health . $page_evidence . $network_evidence;
            foreach ($relay->external_failure_metrics() as $key=>$value) { $diagnostic.=';'.$key.'='.$value; }
            $failure = $timed_out ? 'qemu_capture_timeout' : (($overlay_required && (!$overlay_applied || !$proxy_applied || !$shm_verified || !$path_verified))
                    ? 'qemu_capture_overlay_invalid' : 'qemu_capture_guest_failed');
            if (!$timed_out && (($external_capture && (preg_match('/(?:^|\n)GUEST_EXTERNAL_NOT_READY(?:\r?\n|$)/',$prefix) === 1
                    || ($finished && $exit===0 && !$external_ready && strpos($prefix,'GUEST_CAPTURE_EXIT=0')!==false)))
                    || ($full_page && preg_match('/(?:^|\n)GUEST_FULLPAGE_NOT_READY(?:\r?\n|$)/',$prefix) === 1))) {
                $failure='qemu_capture_document_not_ready';
            } elseif (!$timed_out && $anchor !== '' && preg_match('/(?:^|\n)GUEST_ANCHOR_NOT_FOUND(?:\r?\n|$)/',$prefix) === 1) {
                $failure = 'qemu_capture_anchor_not_found';
            } elseif (!$timed_out && $anchor !== '' && !$anchor_applied && preg_match('/(?:^|\n)GUEST_ANCHOR_FAILED(?:\r?\n|$)/',$prefix) === 1) {
                $failure = 'qemu_capture_anchor_unavailable';
            }
            return array_merge(
                self::error($failure),
                array('warnings' => array($diagnostic))
            );
        }
        QemuCaptureProgress::report('png_decode',array_merge($relay->statistics(),$boot,array('png_begin'=>1,'png_end'=>1,'overlay_applied'=>(int)$overlay_applied,'guest_boot'=>(int)(strpos($prefix,'GUEST_CHROME_BOOTED')!==false),'guest_shm_64m'=>(int)$shm_verified)));
        $base64 = preg_replace('/\s+/', '', $base64);
        $image = is_string($base64) && strlen($base64) <= self::MAX_ENCODED
            ? base64_decode($base64, true) : false;
        $png_height = is_string($image) && strlen($image) >= 24
            ? (int) unpack('N', substr($image, 20, 4))[1] : 0;
        if (!is_string($image) || strlen($image) < 33 || strlen($image) > self::MAX_PNG ||
            substr($image, 0, 8) !== "\x89PNG\r\n\x1a\n" ||
            unpack('N', substr($image, 16, 4))[1] !== $width ||
            ($full_page
                ? ($png_height < $height || $png_height > $max_height || $width * $png_height > 100000000)
                : $png_height !== $height)) {
            return self::error('qemu_capture_png_invalid');
        }
        $cap_applied = strpos($prefix, 'GUEST_FULLPAGE_CAP_APPLIED') !== false;
        $truncated = strpos($prefix, 'GUEST_FULLPAGE_TRUNCATED') !== false;
        if ($capped && (!$cap_applied || ($truncated && $png_height !== $max_height))) {
            return self::error('qemu_capture_png_invalid');
        }
        // A syntactically valid PNG may simply depict the relay's 502
        // "Asset unavailable" text. Root HTML acceptance is mandatory.
        $document_failure = self::root_document_failure($relay->statistics());
        if ($document_failure !== null) {
            return $document_failure;
        }
        $overlay_warning = $overlay_required ? array('qemu_capture_diagnostic:v10;overlay_applied=1;proxy_applied=1;guest_shm_64m=1;capture_profile=cdp-bounded-boot-recovery-shm64-proxy-v8;capture_path=' . $capture_path) : array();
        if ($full_page && $fullpage_ready) { $overlay_warning[]='qemu_capture_diagnostic:v10;fullpage_ready=1'; }
        if ($health !== '') { $overlay_warning[]='qemu_capture_diagnostic:v10;guest_health=observed' . $health . $page_evidence; }
        if ($expected_path === 'beginframe' && $beginframe_verified) {
            $overlay_warning[]='qemu_capture_diagnostic:v10;beginframe_first=1;beginframe_second=1;beginframe_png=1';
        }
        if ($external_capture) {
            $statistics=$relay->statistics();
            $overlay_warning[]='qemu_capture_diagnostic:v10;external_ready=1;relay_blocked='
                . min(129,max(0,(int)($statistics['blocked']??0))) . ';relay_upstream_failures='
                . min(129,max(0,(int)($statistics['upstream_failures']??0))) . ';relay_bytes='
                . min(25165824,max(0,(int)($statistics['bytes_served']??0))) . $network_evidence;
            $last=count($overlay_warning)-1;
            foreach ($relay->external_failure_metrics() as $key=>$value) { $overlay_warning[$last].=';'.$key.'='.$value; }
        }
        $network_notice=$external_capture
            ? 'Public external GET resources, including CDN dependencies, are relayed through DNS-pinned HTTPS. Private destinations, credentials, non-GET traffic and direct guest networking remain blocked.'
            : 'Third-party assets and navigation outside the WordPress static asset allowlist are blocked by the private browser network.';
        return array(
            'success' => true, 'image_data' => $image,
            'full_page_truncated' => $capped && $truncated,
            'anchor_applied' => $anchor !== '' && $anchor_applied,
            'render_method' => $this->id() . ($javascript ? '' : '-css-only'),
            'javascript_enabled' => $javascript,
            'warnings' => array_merge($overlay_warning, $javascript
                ? array($network_notice)
                : array(
                    'JavaScript was explicitly disabled for this Chromium screenshot; dynamic frontend behavior may be absent.',
                    $network_notice,
                )),
        );
    }

    /** Strictly fixed diagnostic codes; never return URL, HTML or headers. */
    private static function safe_root_result($value): string {
        $allowed = array(
            'not_requested', 'upstream_non200', 'invalid_response',
            'empty_document', 'body_too_large', 'mime_unsupported',
            'document_not_html', 'relay_budget_exceeded', 'preview_authorization_denied', 'ok',
        );
        return is_string($value) && in_array($value, $allowed, true)
            ? $value : 'unknown';
    }

    /**
     * Reject even a valid PNG if it depicts an unavailable WordPress page.
     * The upstream HTTP code alone is insufficient: a 200 response may fail
     * our HTML MIME or bounded-size checks and be relayed as synthetic 502.
     */
    private static function root_document_failure(array $stats): ?array {
        $result = self::safe_root_result($stats['root_document_result'] ?? null);
        $raw_status = $stats['root_upstream_status'] ?? null;
        $status = is_int($raw_status) && $raw_status >= 100 && $raw_status <= 599
            ? $raw_status : -1;
        if ($result === 'ok' && $status === 200) {
            return null;
        }
        $count = $stats['requests'] ?? null;
        $count = is_int($count) ? min(128, max(0, $count)) : 0;
        return array_merge(
            self::error('qemu_capture_document_unavailable'),
            array('warnings' => array(sprintf(
                'qemu_root_document:v1;result=%s;upstream_http=%d;requests=%d',
                $result, $status, $count
            )))
        );
    }

    /**
     * Classify native QEMU stderr without returning any original bytes.
     * Fixed status classes only, no untrusted dynamic native output.
     */
    private static function classify_qemu_host_stderr(string $stderr): string {
        if ($stderr === '') {
            return 'none';
        }
        if (preg_match('/(?:guestfwd|guest.forward).*(?:exec|spawn|fork|failed)|(?:execvp|g_spawn_.*failed)/i', $stderr)) {
            return 'guestfwd_spawn';
        }
        if (preg_match('/(?:slirp|user.net|netdev).*(?:fail|error|denied|invalid)/i', $stderr)) {
            return 'user_net';
        }
        if (preg_match('/(?:socket|bind|connect).*(?:permission denied|operation not permitted)/i', $stderr)) {
            return 'socket_denied';
        }
        if (preg_match('/(?:socket|bind|connect).*(?:fail|error|refused|unreachable)/i', $stderr)) {
            return 'socket_error';
        }
        if (preg_match('/(?:resource temporarily unavailable|cannot allocate memory|out of memory)/i', $stderr)) {
            return 'resource';
        }
        if (preg_match('/(?:invalid option|invalid guest forwarding|could not set up guest forward)/i', $stderr)) {
            return 'config';
        }
        return 'other';
    }

    /**
     * Independent socket-only control in the same PHP worker. No WordPress
     * request, preview URL, helper process or credential is sent on the wire.
     * Return a fixed class, never errno, socket names or platform details.
     */
    private static function probe_php_loopback(): string {
        $errno = 0;
        $error = '';
        $server = @stream_socket_server(
            'tcp://127.0.0.1:0', $errno, $error,
            STREAM_SERVER_BIND | STREAM_SERVER_LISTEN
        );
        if (!is_resource($server)) {
            return 'listen_failed';
        }
        try {
            $endpoint = stream_socket_get_name($server, false);
            $pos = is_string($endpoint) ? strrpos($endpoint, ':') : false;
            $port = $pos !== false ? (int) substr($endpoint, $pos + 1) : 0;
            if ($port < 1024 || $port > 65535) {
                return 'listen_failed';
            }
            $client = @stream_socket_client(
                'tcp://127.0.0.1:' . $port, $errno, $error, 2, STREAM_CLIENT_CONNECT
            );
            if (!is_resource($client)) {
                return 'connect_failed';
            }
            try {
                $peer = @stream_socket_accept($server, 1);
                if (!is_resource($peer)) {
                    return 'accept_failed';
                }
                fclose($peer);
                return 'pass';
            } finally {
                fclose($client);
            }
        } finally {
            fclose($server);
        }
    }

    /**
     * Classify only the helper's defined static exit codes and a few generic
     * process-launch statuses. Never export dynamic errno or native stderr.
     */
    private static function classify_helper_exit(?int $exit, bool $signaled, bool $timed_out): string {
        if ($timed_out) {
            return 'timeout';
        }
        if ($signaled) {
            return 'signal';
        }
        if ($exit === null) {
            return 'exit_other';
        }
        switch ($exit) {
            case 20:
            case 21:
                return 'env_invalid';
            case 22:
                return 'addr_invalid';
            case 23:
                return 'socket_failed';
            case 24:
                return 'connect_failed';
            case 25:
            case 26:
            case 27:
                return 'auth_write_failed';
            case 28:
                return 'connect_refused';
            case 29:
                return 'connect_denied';
            case 30:
                return 'connect_unreachable';
            case 31:
                return 'connect_resource';
            case 32:
                return 'connect_addr_unavailable';
            case 33:
                return 'socket_denied';
            case 34:
                return 'socket_resource';
            case 126:
            case 127:
                return 'exec_failed';
            case 0:
                return 'no_accept';
            default:
                return 'exit_other';
        }
    }

    /**
     * Failure-only, host-only transport control. Prove the packaged static
     * helper can start, connect to loopback and attach the per-render secret.
     * The request is deliberately rejected by the existing static allowlist;
     * it cannot fetch the signed page or any WordPress content.
     *
     * Only fixed identifiers are returned. The helper environment secret,
     * HTTP response, stderr, process paths and host port never enter MCP.
     */
    private static function probe_helper_loopback(string $helper, QemuSameOriginRelay $relay): string {
        if (!is_file($helper) || !is_executable($helper)) {
            return 'unavailable';
        }
        try {
            // Previous guest listener has been closed by the QEMU finally.
            $socket_path = $relay->listen_unix();
        } catch (\Throwable $e) {
            return 'listen_failed';
        }
        $before = $relay->statistics();
        $env = array('PATH'=>'/usr/bin:/bin', 'HOME'=>'/tmp', 'LANG'=>'C',
            'QEMU_GUESTFWD_HOST_UNIX'=>$socket_path,
            'QEMU_GUESTFWD_AUTH'=>$relay->auth_token());
        $descriptors = array(0=>array('pipe','r'), 1=>array('pipe','w'), 2=>array('pipe','w'));
        $pipes = array();
        $proc = @proc_open(array($helper), $descriptors, $pipes, null, $env, array('bypass_shell'=>true));
        if (!is_resource($proc)) {
            $relay->close();
            return 'spawn_failed';
        }
        // The helper sees only a public, forbidden path, not the signed root.
        @fwrite($pipes[0], "GET /wp-admin/ HTTP/1.1\r\nHost: localhost\r\nConnection: close\r\n\r\n");
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $reply = '';
        $running = true;
        $helper_exit = null;
        $helper_signaled = false;
        $deadline = microtime(true) + 6;
        try {
            while (microtime(true) < $deadline) {
                $relay->poll();
                $chunk = @stream_get_contents($pipes[1]);
                if (is_string($chunk) && $chunk !== '') {
                    $reply = substr($reply . $chunk, 0, 512);
                }
                $status = proc_get_status($proc);
                if (!$status['running']) {
                    $running = false;
                    $helper_exit = isset($status['exitcode']) && is_int($status['exitcode'])
                        ? $status['exitcode'] : null;
                    $helper_signaled = !empty($status['signaled']);
                    break;
                }
                usleep(10000);
            }
            if ($running) {
                @proc_terminate($proc, 9);
            }
        } finally {
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
            $relay->close();
        }
        $after = $relay->statistics();
        if (($after['accepted'] ?? 0) <= ($before['accepted'] ?? 0)) {
            return self::classify_helper_exit($helper_exit, $helper_signaled, $running);
        }
        if (($after['authenticated'] ?? 0) <= ($before['authenticated'] ?? 0)) {
            return 'auth_failed';
        }
        if (($after['blocked'] ?? 0) <= ($before['blocked'] ?? 0) ||
            strpos($reply, 'HTTP/1.1 403 Forbidden') === false) {
            return 'http_failed';
        }
        return $running ? 'timeout' : 'pass';
    }

    /** Parse bounded base64 between unique guest-console sentinels. */
    private static function collect(
        string $chunk,
        string &$prefix,
        string &$encoded,
        bool &$started,
        bool &$finished
    ): void {
        if ($finished) {
            return;
        }
        if (!$started) {
            // Search the *entire* newly drained chunk before trimming.
            // A large DOM/image can fill >64KiB of QEMU serial output
            // between polls, placing the BEGIN marker before the tail.
            $candidate = $prefix . $chunk;
            $at = strpos($candidate, self::BEGIN);
            if ($at === false) {
                $prefix = substr($candidate, -65536);
                return;
            }
            $chunk = substr($candidate, $at + strlen(self::BEGIN));
            $prefix = substr($candidate, max(0, $at - 65536), min($at, 65536));
            $started = true;
        }
        $encoded .= $chunk;
        $at = strpos($encoded, self::END);
        if ($at !== false) {
            $encoded = substr($encoded, 0, $at);
            $finished = true;
        }
    }
}
