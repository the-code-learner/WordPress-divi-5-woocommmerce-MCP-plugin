<?php
// phpcs:disable -- Experimental QEMU probe; formatting tracked during the acceptance gate.
/**
 * Fixed, offline QEMU/Chromium acceptance probe on the actual WordPress host.
 *
 * The guest is generated and pinned by official GitHub CI, NOT at runtime.
 * It renders synthetic inert HTML; it does not fetch WordPress or external URLs.
 * This is a gate before implementing authenticated real-page relaying.
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class QemuBrowserProbe {
    /**
     * Read-only package status. Never launch QEMU or claim that a real Divi
     * screenshot renderer exists before the authorized relay is implemented.
     *
     * @return array<string, mixed>
     */
    public static function package_status(): array {
        $base = defined( 'DIVI5_WC_MCP_DIR' ) ? DIVI5_WC_MCP_DIR . 'browser/qemu-chromium159/' : '';
        $required = array(
            'qemu/run-qemu', 'qemu/bin/qemu-system-x86_64',
            'qemu/lib/ld-linux-x86-64.so.2', 'qemu/manifest.json',
            'guest-vmlinuz', 'guest-small.cpio.gz', 'guest-root.qcow2',
        );
        $ready = '' !== $base && PHP_OS_FAMILY === 'Linux'
            && in_array( php_uname( 'm' ), array( 'x86_64', 'amd64' ), true );
        foreach ( $required as $file ) {
            if ( ! $ready || ! is_file( $base . $file ) || is_link( $base . $file ) ) {
                $ready = false;
                break;
            }
        }
        return array(
            'backend' => 'qemu-microvm-chromium159',
            'local_only' => true,
            'qemu_package_present' => $ready,
            'native_chromium_bundled' => false,
            'fixture_probe_supported' => $ready,
            'real_page_screenshots_supported' => false,
            'reason' => $ready ? 'offline_fixture_only' : 'qemu_package_unavailable',
        );
    }

    public static function run(): array {
        $base = defined('DIVI5_WC_MCP_DIR') ? DIVI5_WC_MCP_DIR . 'browser/qemu-chromium159/' : '';
        $paths = array(
            'launcher' => $base . 'qemu/run-qemu',
            'binary' => $base . 'qemu/bin/qemu-system-x86_64',
            'loader' => $base . 'qemu/lib/ld-linux-x86-64.so.2',
            'manifest' => $base . 'qemu/manifest.json',
            'kernel' => $base . 'guest-vmlinuz',
            'initrd' => $base . 'guest-small.cpio.gz',
            'disk' => $base . 'guest-root.qcow2',
        );
        $result = array(
            'success' => false,
            'local_only' => true,
            'backend' => 'qemu-microvm-chromium159',
            'fixture_only' => true,
            'hostinger_test' => true,
            'browser_modified' => false,
            'network_enabled' => false,
            'version_probe' => 'not_run',
            'guest_probe' => 'not_run',
        );
        if (PHP_OS_FAMILY !== 'Linux' || !in_array(php_uname('m'), array('x86_64', 'amd64'), true)) {
            $result['error_code'] = 'qemu_platform_unsupported';
            return $result;
        }
        if (!function_exists('proc_open') || !function_exists('proc_get_status') || !function_exists('proc_terminate')) {
            $result['error_code'] = 'qemu_process_functions_unavailable';
            return $result;
        }
        foreach ($paths as $key => $path) {
            if (!is_file($path) || is_link($path)) {
                $result['error_code'] = 'qemu_package_missing_' . $key;
                return $result;
            }
        }
        // WordPress updates can drop executable permissions.
        foreach (array('launcher', 'binary', 'loader') as $key) {
            if (!is_executable($paths[$key]) && is_writable($paths[$key])) {
                @chmod($paths[$key], 0755);
            }
            if (!is_executable($paths[$key])) {
                $result['error_code'] = 'qemu_execution_permission_denied';
                return $result;
            }
        }
        if (filesize($paths['disk']) < 10485760 || filesize($paths['disk']) > 750000000) {
            $result['error_code'] = 'qemu_disk_size_invalid';
            return $result;
        }
        $env = array('PATH'=>'/usr/bin:/bin', 'HOME'=>'/tmp', 'LANG'=>'C', 'TMPDIR'=>sys_get_temp_dir());
        $version = self::spawn(array($paths['launcher'], '--version'), 12, $env);
        $result['version_probe'] = $version['exit_code'] === 0 && strpos($version['output'], 'QEMU emulator version') !== false ? 'passed' : 'failed';
        if ('passed' !== $result['version_probe']) {
            $result['error_code'] = $version['timed_out'] ? 'qemu_version_timeout' : 'qemu_version_failed';
            return $result;
        }
        $args = array(
            $paths['launcher'], '-machine', 'microvm', '-accel', 'tcg,thread=single,tb-size=128',
            '-cpu', 'max', '-smp', '1', '-m', '896M', '-nodefaults', '-nic', 'none',
            '-display', 'none', '-serial', 'stdio', '-monitor', 'none', '-no-reboot',
            '-snapshot',
            '-drive', 'if=none,id=rootdisk,format=qcow2,cache=writeback,file=' . $paths['disk'],
            '-device', 'virtio-blk-device,drive=rootdisk',
            '-kernel', $paths['kernel'], '-initrd', $paths['initrd'],
            '-append', 'console=ttyS0,115200 rdinit=/init loglevel=6 panic=5',
        );
        $guest = self::spawn($args, 110, $env);
        $out = $guest['output'];
        $result['guest_probe'] = 'failed';
        $result['guest_booted'] = strpos($out, 'GUEST_CHROME_BOOTED') !== false;
        $result['version_exit_zero'] = strpos($out, 'GUEST_CHROMIUM_VERSION_EXIT=0') !== false;
        $result['raster_exit_zero'] = strpos($out, 'GUEST_CHROMIUM_RASTER_EXIT=0') !== false;
        $result['png_valid'] = strpos($out, 'GUEST_CHROMIUM_VALID_PNG') !== false;
        $result['js_exit_zero'] = strpos($out, 'GUEST_CHROMIUM_JS_EXIT=0') !== false;
        $result['js_dom_updated'] = strpos($out, 'GUEST_CHROMIUM_JS_DOM_PASS') !== false;
        $result['guest_finished'] = strpos($out, 'GUEST_CHROMIUM_TESTS_DONE') !== false;
        $result['qemu_exit_zero'] = $guest['exit_code'] === 0;
        $result['success'] = $result['guest_booted'] && $result['version_exit_zero'] &&
            $result['raster_exit_zero'] && $result['png_valid'] && $result['js_exit_zero'] &&
            $result['js_dom_updated'] && $result['guest_finished'] && $result['qemu_exit_zero'];
        $result['guest_probe'] = $result['success'] ? 'passed' : 'failed';
        if (!$result['success']) {
            $result['error_code'] = $guest['timed_out'] ? 'qemu_guest_timeout' : 'qemu_guest_acceptance_failed';
        }
        return $result;
    }

    private static function spawn(array $command, int $timeout, array $env): array {
        $descriptors = array(0=>array('pipe','r'), 1=>array('pipe','w'), 2=>array('pipe','w'));
        $pipes = array();
        $process = @proc_open($command, $descriptors, $pipes, null, $env, array('bypass_shell'=>true));
        if (!is_resource($process)) {
            return array('exit_code'=>null, 'output'=>'', 'timed_out'=>false);
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = '';
        $deadline = microtime(true) + $timeout;
        $timed_out = false;
        $exit = null;
        while (true) {
            foreach (array(1,2) as $i) {
                $data = @stream_get_contents($pipes[$i]);
                if (is_string($data) && $data !== '') {
                    $output = substr($output . $data, -131072);
                }
            }
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exit = $status['exitcode'];
                break;
            }
            if (microtime(true) >= $deadline) {
                $timed_out = true;
                proc_terminate($process, 9);
                break;
            }
            usleep(100000);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        $close = proc_close($process);
        if ($exit === null || $exit < 0) {
            $exit = $close;
        }
        // Never expose QEMU console or stderr to MCP callers.
        return array('exit_code'=>$exit, 'output'=>$output, 'timed_out'=>$timed_out);
    }
}
