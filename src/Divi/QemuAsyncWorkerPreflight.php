<?php
// phpcs:disable -- Bounded diagnostics consistent with existing QEMU host preflight; style review follows acceptance.
/**
 * Read-only, admin-only probe: does a detached local process survive an MCP response?
 *
 * This does NOT render a site, launch QEMU or persist page content. Its only
 * purpose is to validate the essential hosting prerequisite for async capture.
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class QemuAsyncWorkerPreflight {
    private const PREFIX = 'mcp_async_worker_probe_';
    private const LOCK_PREFIX = 'mcp_async_worker_lock_';
    private const TTL = 30;

    private static function result(bool $success, string $state, ?string $code = null): array {
        return array(
            'success' => $success,
            'state' => $state,
            'error_code' => $code,
            'error_message' => null,
            'probe_only' => true,
            'screenshot_created' => false,
        );
    }

    private static function cleanup(array $job): void {
        $dir = isset($job['dir']) && is_string($job['dir']) ? $job['dir'] : '';
        $id = isset($job['job_id']) && is_string($job['job_id']) ? $job['job_id'] : '';
        if (preg_match('/^[a-f0-9]{32}$/D', $id) &&
            $dir === rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'mcp-async-' . $id) {
            @unlink($dir . DIRECTORY_SEPARATOR . 'ready');
            @rmdir($dir);
        }
        if ($id !== '') {
            delete_transient(self::PREFIX . $id);
        }
        if (isset($job['user_id'])) {
            delete_transient(self::LOCK_PREFIX . (int) $job['user_id']);
        }
    }

    public static function start(): array {
        // WordPress Ability permission_callback is the first gate, but never
        // rely on it alone when an implementation is called directly.
        if (!function_exists('current_user_can') || !current_user_can('manage_options') ||
            !function_exists('get_current_user_id') || !function_exists('set_transient') ||
            !function_exists('get_transient') || !function_exists('delete_transient')) {
            return self::result(false, 'unavailable', 'permission_denied');
        }
        $user = (int) get_current_user_id();
        if ($user <= 0) {
            return self::result(false, 'unavailable', 'permission_denied');
        }
        if (get_transient(self::LOCK_PREFIX . $user) !== false) {
            return self::result(false, 'unavailable', 'probe_already_running');
        }
        if (PHP_OS_FAMILY !== 'Linux' || !function_exists('proc_open') ||
            !is_executable('/bin/sh') || !is_executable('/bin/sleep')) {
            return self::result(false, 'unavailable', 'detached_worker_unsupported');
        }
        try {
            $id = bin2hex(random_bytes(16));
        } catch (\Throwable $e) {
            return self::result(false, 'unavailable', 'secure_random_unavailable');
        }
        $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'mcp-async-' . $id;
        $marker = $dir . DIRECTORY_SEPARATOR . 'ready';
        if (!@mkdir($dir, 0700) || is_link($dir) || !@chmod($dir, 0700)) {
            return self::result(false, 'unavailable', 'private_directory_unavailable');
        }

        // All command bytes except a cryptographically random, shell-escaped
        // private marker path are constant. Child inherits no PHP/MCP pipes,
        // URLs, credentials or user input. Output is always /dev/null.
        $script = '( umask 077; /bin/sleep 3; printf ready > ' .
            escapeshellarg($marker) . ' ) </dev/null >/dev/null 2>&1 &';
        $descriptors = array(
            0 => array('file', '/dev/null', 'r'),
            1 => array('file', '/dev/null', 'w'),
            2 => array('file', '/dev/null', 'w'),
        );
        $proc = @proc_open(
            array('/bin/sh', '-c', $script), $descriptors, $pipes, null,
            array('PATH' => '/usr/bin:/bin', 'LANG' => 'C'),
            array('bypass_shell' => true)
        );
        $exit = is_resource($proc) ? @proc_close($proc) : -1;
        if ($exit !== 0) {
            self::cleanup(array('dir' => $dir, 'job_id' => $id, 'user_id' => $user));
            return self::result(false, 'unavailable', 'detached_worker_launch_failed');
        }

        $job = array('job_id' => $id, 'user_id' => $user, 'dir' => $dir, 'started' => time());
        if (!set_transient(self::PREFIX . $id, $job, self::TTL)) {
            self::cleanup($job);
            return self::result(false, 'unavailable', 'probe_storage_unavailable');
        }
        set_transient(self::LOCK_PREFIX . $user, $id, self::TTL);
        return array_merge(self::result(true, 'pending'), array('job_id' => $id));
    }

    public static function status(string $id): array {
        if (!function_exists('current_user_can') || !current_user_can('manage_options') ||
            !function_exists('get_current_user_id') || !function_exists('get_transient') ||
            !function_exists('delete_transient') || !preg_match('/^[a-f0-9]{32}$/D', $id)) {
            return self::result(false, 'unavailable', 'invalid_or_unauthorized_job');
        }
        $job = get_transient(self::PREFIX . $id);
        if (!is_array($job) || !isset($job['user_id'], $job['job_id'], $job['dir'], $job['started']) ||
            $job['job_id'] !== $id || (int) $job['user_id'] !== (int) get_current_user_id()) {
            return self::result(false, 'unavailable', 'invalid_or_unauthorized_job');
        }
        $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'mcp-async-' . $id;
        if (!hash_equals($dir, (string) $job['dir'])) {
            return self::result(false, 'unavailable', 'invalid_or_unauthorized_job');
        }
        $marker = @file_get_contents($dir . DIRECTORY_SEPARATOR . 'ready', false, null, 0, 8);
        if ($marker === 'ready') {
            self::cleanup($job);
            return self::result(true, 'completed');
        }
        if (time() - (int) $job['started'] >= 20) {
            self::cleanup($job);
            return self::result(false, 'failed', 'detached_worker_not_persistent');
        }
        return self::result(true, 'pending');
    }
}
