<?php
// phpcs:disable -- Restricted immutable QEMU installer; reviewed and tested separately.
/**
 * Self-healing, unattended Chromium/QEMU runtime install outside document root.
 *
 * The plugin package is code only. WordPress cron advances one bounded step
 * at a time: HTTPS Range download, digest verification, one ZIP member,
 * atomic activation with a site-specific manifest HMAC. No web request waits
 * for the whole download or a guest process. Only official pinned bytes run.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

require_once __DIR__ . '/QemuRuntimeStore.php';
require_once __DIR__ . '/QemuRuntimeSidecarArchive.php';
require_once __DIR__ . '/QemuRuntimeZipChunk.php';

final class QemuRuntimeAutoInstaller {
    private const HOOK = 'divi5_wc_mcp_runtime_install_tick';
    private const OPTION = 'divi5_wc_mcp_runtime_install_state';
    private const SOURCE = 'https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/download/v1.4.0-beta.142/mcp-qemu-chromium159-runtime-v1.zip';
    // Size and SHA-256 are pinned to the official 175MB sidecar asset.
    private const ARCHIVE_BYTES = 175172105;
    private const CHUNK_BYTES = 4194304;
    private const RETRY_SECONDS = 1800;
    private const EXTRACT_BATCH_FILES = 8;
    private const EXTRACT_BATCH_BYTES = 16777216;
    private const EXTRACT_BATCH_SECONDS = 5;

    public static function hooks(): void {
        add_action(self::HOOK, array(self::class, 'tick'));
        add_action('init', array(self::class, 'maybe_schedule'), 30);
    }

    /** Return a fixed, sanitized status. Never return private paths or URLs. */
    public static function status(): array {
        $state = get_option(self::OPTION, array());
        if (!is_array($state)) {
            $state = array();
        }
        $verified = QemuRuntimeStore::source() === 'persistent_verified';
        return array(
            'phase' => isset($state['phase']) && is_string($state['phase']) ? $state['phase'] : 'uninitialized',
            'error_code' => isset($state['error_code']) && is_string($state['error_code']) ? $state['error_code'] : null,
            'downloaded_bytes' => isset($state['downloaded_bytes']) ? (int) $state['downloaded_bytes'] : 0,
            'download_total_bytes' => self::ARCHIVE_BYTES,
            'files_installed' => $verified ? QemuRuntimeStore::verified_file_count() : (int) ($state['files_installed'] ?? 0),
            'last_progress_at' => (int) ($state['last_progress_at'] ?? 0),
            'current_file_bytes' => isset($state['current_file_bytes']) ? (int) $state['current_file_bytes'] : 0,
            'runtime_abi' => QemuRuntimeStore::guest_abi(),
            'installed_verified' => $verified,
            'automatic' => true,
        );
    }

    /**
     * Called on ordinary requests, but merely schedules a cron event.
     * Screenshot requests never download, unzip or run unverified binaries.
     */
    public static function maybe_schedule(): void {
        if (!defined('ABSPATH') || PHP_OS_FAMILY !== 'Linux'
            || !in_array(php_uname('m'), array('x86_64', 'amd64'), true)) {
            return;
        }
        $root = QemuRuntimeStore::private_bundle_root((string) ABSPATH);
        if ($root === '') {
            return;
        }
        $state = get_option(self::OPTION, array());
        if (!is_array($state)) {
            $state = array();
        }
        if (($state['phase'] ?? '') === 'ready'
            && is_file($root . '/runtime-manifest.json')
            && (int) ($state['verified_at'] ?? 0) > time() - DAY_IN_SECONDS) {
            // Fast lstat-only health check on normal WordPress requests.
            // A missing executable must trigger the repair immediately,
            // not wait for the next daily complete SHA-256 verification.
            $present = !is_link($root);
            foreach (QemuRuntimeStore::required_files() as $relative) {
                if (!is_file($root . '/' . $relative) || is_link($root . '/' . $relative)) {
                    $present = false;
                    break;
                }
            }
            if ($present) {
                return;
            }
        }
        if ((int) ($state['retry_at'] ?? 0) > time()) {
            return;
        }
        self::enqueue(5);
    }

    /**
     * Locked, idempotent and strictly bounded cron worker. The lock is in
     * the private runtime directory and does not depend on PHP session state.
     */
    public static function tick(): void {
        if (!defined('ABSPATH') || !function_exists('wp_salt')) {
            return;
        }
        $root = QemuRuntimeStore::private_bundle_root((string) ABSPATH);
        if ($root === '') {
            self::failure('private_root_unavailable');
            return;
        }
        $base = dirname(dirname($root));
        if (!self::prepare_directories($base, dirname($root))) {
            self::failure('private_storage_unavailable');
            return;
        }
        $lock_path = $base . '/runtime-installer.lock';
        if (is_link($lock_path)) {
            self::failure('unsafe_storage_path');
            return;
        }
        $lock = @fopen($lock_path, 'c');
        if (!$lock) {
            self::failure('lock_unavailable');
            return;
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            self::enqueue(60);
            return;
        }
        try {
            self::work($base, $root);
        } catch (\Throwable $e) {
            // Do not leak paths or responses through any public error.
            self::failure('installer_exception');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function work(string $base, string $root): void {
        $secret = wp_salt('auth');
        if (!is_string($secret) || strlen($secret) < 32) {
            self::failure('site_secret_unavailable');
            return;
        }
        if (is_link($root)) {
            self::failure('unsafe_storage_path');
            return;
        }
        if (is_dir($root)) {
            $count = 0;
            if (QemuRuntimeStore::verify_bundle($root, $secret, $count)) {
                self::save(array('phase' => 'ready', 'verified_at' => time(),
                    'downloaded_bytes' => self::ARCHIVE_BYTES,
                    'files_installed' => $count));
            } else {
                // Quarantine once: never execute or overwrite an invalid bundle.
                // Keep its evidence for inspection without blocking a clean
                // automatic download into the fixed expected digest path.
                $quarantine = $base . '/quarantine-' . QemuRuntimeStore::pinned_archive_sha256();
                if (file_exists($quarantine) || is_link($quarantine)
                    || !@rename($root, $quarantine)) {
                    self::failure('existing_bundle_quarantine_failed');
                    return;
                }
                self::save(array('phase' => 'reinstalling'));
                self::enqueue(5);
            }
            return;
        }

        $zip_path = $base . '/chromium159-runtime-v1.zip';
        $part_path = $base . '/chromium159-runtime-v1.zip.part';
        $chunk_path = $base . '/chromium159-runtime-v1.chunk';
        foreach (array($zip_path, $part_path, $chunk_path) as $path) {
            if (is_link($path)) {
                self::failure('unsafe_storage_path');
                return;
            }
        }
        if (!is_file($zip_path)) {
            self::download_step($zip_path, $part_path, $chunk_path);
            return;
        }

        // Re-hash the official archive on each extraction tick. A source
        // change between cron invocations can never be signed as trusted.
        $inventory = QemuRuntimeSidecarArchive::inspect_pinned($zip_path);
        if (empty($inventory['success'])) {
            $reason = (string) ($inventory['error_code'] ?? 'invalid_archive');
            // A corrupted transfer must be downloaded afresh; preserving the
            // bad ZIP forever would make automatic recovery impossible.
            if (in_array($reason, array(
                'archive_digest_mismatch', 'archive_size_invalid', 'archive_size_mismatch', 'archive_format_invalid',
            ), true)) {
                @unlink($zip_path);
            }
            self::failure('official_' . $reason);
            return;
        }
        $stage = $base . '/staging-' . QemuRuntimeStore::pinned_archive_sha256();
        if (is_link($stage) || (file_exists($stage) && !is_dir($stage))) {
            self::failure('unsafe_staging_path');
            return;
        }
        if (!is_dir($stage) && !@mkdir($stage, 0700)) {
            self::failure('staging_not_writable');
            return;
        }
        $free = @disk_free_space($base);
        if (is_numeric($free) && $free < 67108864) {
            self::failure('insufficient_disk_space');
            return;
        }
        self::extract_step($zip_path, $base, $stage, $root, $inventory, $secret);
    }

    private static function download_step(string $zip, string $part, string $chunk): void {
        $offset = is_file($part) ? filesize($part) : 0;
        if (!is_int($offset) || $offset < 0 || $offset > self::ARCHIVE_BYTES) {
            self::failure('partial_download_invalid');
            return;
        }
        if ($offset === self::ARCHIVE_BYTES) {
            if (!@rename($part, $zip)) {
                self::failure('archive_activation_failed');
                return;
            }
            self::save(array('phase' => 'verifying', 'downloaded_bytes' => $offset));
            self::enqueue(5);
            return;
        }
        $free = @disk_free_space(dirname($part));
        if (is_numeric($free) && $free < self::CHUNK_BYTES + 67108864) {
            self::failure('insufficient_disk_space');
            return;
        }
        $end = min(self::ARCHIVE_BYTES - 1, $offset + self::CHUNK_BYTES - 1);
        $expected = $end - $offset + 1;
        if (is_file($chunk) && !@unlink($chunk)) {
            self::failure('chunk_cleanup_failed');
            return;
        }
        $response = wp_safe_remote_get(self::SOURCE, array(
            'timeout' => 20,
            'redirection' => 5,
            'sslverify' => true,
            'stream' => true,
            'filename' => $chunk,
            'limit_response_size' => self::CHUNK_BYTES + 1,
            'headers' => array(
                'Range' => 'bytes=' . $offset . '-' . $end,
                'Accept' => 'application/octet-stream',
            ),
        ));
        $http_code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        $content_range = is_wp_error($response) ? '' : (string) wp_remote_retrieve_header($response, 'content-range');
        $valid = $http_code === 206
            && self::valid_content_range($content_range, $offset, $end, self::ARCHIVE_BYTES)
            && is_file($chunk) && !is_link($chunk) && filesize($chunk) === $expected;
        if (!$valid) {
            if (is_file($chunk) && !is_link($chunk)) {
                @unlink($chunk);
            }
            self::failure($http_code === 200 ? 'server_range_unsupported' : 'range_transfer_failed');
            return;
        }
        $source = @fopen($chunk, 'rb');
        $target = @fopen($part, 'c+b');
        if (!$source || !$target) {
            if ($source) { fclose($source); }
            if ($target) { fclose($target); }
            self::failure('download_storage_failed');
            return;
        }
        $ok = fseek($target, 0, SEEK_END) === 0 && ftell($target) === $offset
            && stream_copy_to_stream($source, $target, $expected) === $expected
            && fflush($target);
        if (!$ok) {
            @ftruncate($target, $offset);
        }
        fclose($source);
        fclose($target);
        @unlink($chunk);
        if (!$ok) {
            self::failure('download_append_failed');
            return;
        }
        self::save(array('phase' => 'downloading', 'downloaded_bytes' => $end + 1));
        self::enqueue(5);
    }

    /** Reject servers that ignore byte ranges or switch the source asset. */
    public static function valid_content_range(string $range, int $start, int $end, int $total): bool {
        if (!preg_match('/^bytes ([0-9]+)-([0-9]+)\/([0-9]+)$/D', trim($range), $m)) {
            return false;
        }
        return (int) $m[1] === $start && (int) $m[2] === $end
            && (int) $m[3] === $total && $end >= $start && $total > $end;
    }

    private static function extract_step(
        string $zip_path, string $base, string $stage, string $root,
        array $inventory, string $secret
    ): void {
        $state = get_option(self::OPTION, array());
        if (!is_array($state)) { $state = array(); }
        $files = isset($state['files']) && is_array($state['files']) ? $state['files'] : array();
        $expected = $inventory['runtime_files'];
        foreach ($files as $rel => $info) {
            if (!isset($expected[$rel]) || !is_array($info)
                || !is_file($stage . '/' . $rel) || is_link($stage . '/' . $rel)
                || !isset($info['bytes'], $info['sha256'])
                || filesize($stage . '/' . $rel) !== $info['bytes']
                || $info['bytes'] !== $expected[$rel]['bytes']
                || !hash_equals((string) $info['sha256'], (string) hash_file('sha256', $stage . '/' . $rel))
                || !hash_equals((string) $expected[$rel]['crc32'], (string) hash_file('crc32b', $stage . '/' . $rel))) {
                self::failure('staged_file_tampered');
                return;
            }
        }
        // Authenticate the archive and existing stage once per bounded batch.
        // Never skip the final SHA/HMAC verification or execute staged files.
        $remaining = self::EXTRACT_BATCH_BYTES;
        $completed = 0;
        $deadline = microtime(true) + self::EXTRACT_BATCH_SECONDS;
        foreach ($expected as $relative => $member) {
            if (isset($files[$relative])) {
                continue;
            }
            if (!self::batch_can_continue($completed, $remaining, $deadline, microtime(true))) {
                self::enqueue(5);
                return;
            }
            $target = $stage . '/' . $relative;
            $parent = dirname($target);
            if (is_link($target) || is_link($target . '.partial')
                || (!is_dir($parent) && !@mkdir($parent, 0700, true))
                || !self::safe_child_directory($stage, $parent)) {
                self::failure('runtime_directory_failed');
                return;
            }
            // A batch writes at most 16 MiB and completes at most eight
            // members. Large compressed members remain resumable.
            $result = QemuRuntimeZipChunk::extract(
                $zip_path, (string) $member['archive_member'], $target . '.partial',
                (int) $member['bytes'], (string) $member['crc32'], $remaining
            );
            if (empty($result['success'])) {
                $reason = (string) ($result['error_code'] ?? 'extraction_failed');
                // A CRC mismatch can reflect a previously interrupted or
                // corrupted private partial. Discard it so the next tick
                // can reconstruct the file from the authentic archive.
                if (in_array($reason, array('extracted_crc_mismatch', 'invalid_partial_size'), true)) {
                    @unlink($target . '.partial');
                }
                self::failure('runtime_' . $reason);
                return;
            }
            if (empty($result['complete'])) {
                self::save(array('phase' => 'extracting', 'downloaded_bytes' => self::ARCHIVE_BYTES,
                    'files_installed' => count($files), 'current_file_bytes' => (int) $result['bytes'],
                    'files' => $files));
                self::enqueue(5);
                return;
            }
            if (!@rename($target . '.partial', $target)) {
                self::failure('runtime_file_install_failed');
                return;
            }
            $executable = in_array($relative, array(
                'qemu/run-qemu', 'qemu/bin/qemu-system-x86_64',
                'qemu/lib/ld-linux-x86-64.so.2',
                'host-capabilities', 'host-loopback-relay',
            ), true);
            if (!@chmod($target, $executable ? 0700 : 0600)) {
                self::failure('runtime_permissions_failed');
                return;
            }
            $digest = @hash_file('sha256', $target);
            if (!is_string($digest)) {
                self::failure('runtime_hash_failed');
                return;
            }
            $files[$relative] = array('bytes' => (int) $member['bytes'], 'sha256' => $digest);
            self::save(array('phase' => 'extracting', 'downloaded_bytes' => self::ARCHIVE_BYTES,
                'files_installed' => count($files), 'files' => $files));
            // Charge the entire member (conservative for a resumed partial).
            $remaining -= min($remaining, (int) $member['bytes']);
            ++$completed;
        }
        // Refuse to seal if unlisted files appeared in the staging tree.
        $unsigned = array(
            'format' => 1,
            'archive_sha256' => QemuRuntimeStore::pinned_archive_sha256(),
            'guest_abi' => QemuRuntimeStore::guest_abi(),
            'files' => $files,
        );
        $unsigned['hmac'] = hash_hmac('sha256',
            (string) json_encode($unsigned, JSON_UNESCAPED_SLASHES), $secret);
        $manifest = $stage . '/runtime-manifest.json';
        if (is_link($manifest)
            || false === @file_put_contents($manifest, (string) json_encode($unsigned, JSON_UNESCAPED_SLASHES), LOCK_EX)
            || !@chmod($manifest, 0600)) {
            self::failure('runtime_manifest_failed');
            return;
        }
        // Atomic directory commit. On any failure, the pre-existing bundled
        // browser remains the read-only fallback.
        if (file_exists($root) || !@rename($stage, $root)
            || !QemuRuntimeStore::verify_bundle($root, $secret)) {
            self::failure('runtime_commit_verification_failed');
            return;
        }
        self::save(array('phase' => 'ready', 'verified_at' => time(),
            'downloaded_bytes' => self::ARCHIVE_BYTES, 'files_installed' => count($files)));
        // Save disk immediately; the trusted installed manifest is sufficient.
        @unlink($zip_path);
    }

    private static function batch_can_continue(int $completed, int $remaining, float $deadline, float $now): bool {
        return $completed < self::EXTRACT_BATCH_FILES && $remaining > 0 && $now < $deadline;
    }

    private static function safe_child_directory(string $root, string $directory): bool {
        while ($directory !== $root) {
            if (!is_dir($directory) || is_link($directory)) { return false; }
            $up = dirname($directory);
            if ($up === $directory) { return false; }
            $directory = $up;
        }
        return is_dir($root) && !is_link($root);
    }

    private static function prepare_directories(string $base, string $bundles): bool {
        $parent = dirname($base);
        if (!is_dir($parent) || is_link($parent)) { return false; }
        foreach (array($base, $bundles) as $dir) {
            if (is_link($dir) || (file_exists($dir) && !is_dir($dir))) {
                return false;
            }
            if (!is_dir($dir) && !@mkdir($dir, 0700)) {
                return false;
            }
            @chmod($dir, 0700);
        }
        return true;
    }

    private static function save(array $state): void {
        $previous=get_option(self::OPTION,array());
        $state['last_progress_at'] = time();
        if (update_option(self::OPTION, $state, false)
            && class_exists(\CodeLearner\Divi5WooCommerceMCP\Telemetry\RuntimeDiagnostic::class)) {
            \CodeLearner\Divi5WooCommerceMCP\Telemetry\RuntimeDiagnostic::record(is_array($previous)?$previous:array(),$state);
        }
    }

    private static function failure(string $code): void {
        $previous = get_option(self::OPTION, array());
        if (!is_array($previous)) { $previous = array(); }
        self::save(array(
            'phase' => 'retry_pending', 'error_code' => $code,
            'retry_at' => time() + self::RETRY_SECONDS,
            'downloaded_bytes' => (int) ($previous['downloaded_bytes'] ?? 0),
            'files_installed' => (int) ($previous['files_installed'] ?? 0),
            'files' => $previous['files'] ?? array(),
        ));
        self::enqueue(self::RETRY_SECONDS);
    }

    private static function enqueue(int $seconds): void {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_single_event(time() + $seconds, self::HOOK);
        }
    }

    private function __construct() {}
}
