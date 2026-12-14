<?php
// phpcs:disable -- Security-critical archive inspection; bounded ZIP grammar reviewed with unit tests.
/**
 * Read-only, digest-pinned validation before a future persistent QEMU install.
 *
 * No downloads, extraction, file creation, process execution or MCP ability
 * are exposed here. Never use a checksum taken from the ZIP itself as trust.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

require_once __DIR__ . '/QemuRuntimeStore.php';

final class QemuRuntimeArchive {
    private const PREFIX = 'mcp-bridge-for-divi-woocommerce/browser/qemu-chromium159/';
    private const MAX_ARCHIVE_BYTES = 250000000;
    private const MAX_MEMBERS = 20000;
    private const MAX_RUNTIME_FILES = 2000;
    private const MAX_FILE_BYTES = 750000000;
    private const MAX_RUNTIME_BYTES = 1500000000;

    /**
     * Inspect only the exact, immutable, official beta.142 full ZIP.
     * The caller must separately ensure its local path is private and fixed.
     *
     * @return array<string,mixed> Sanitized status or internal file inventory.
     */
    public static function inspect_official(string $path): array {
        return self::inspect_with_digest($path, QemuRuntimeStore::pinned_archive_sha256());
    }

    /**
     * Private digest parameter makes synthetic tests possible without
     * exposing an API accepting caller-provided hashes as trusted ones.
     */
    private static function inspect_with_digest(string $path, string $expected_sha256): array {
        if (!class_exists('ZipArchive')) {
            return self::fail('zip_unavailable');
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $expected_sha256)) {
            return self::fail('invalid_trusted_digest');
        }
        if (!is_file($path) || is_link($path)) {
            return self::fail('archive_unavailable');
        }
        $bytes = @filesize($path);
        if (!is_int($bytes) || $bytes <= 0 || $bytes > self::MAX_ARCHIVE_BYTES) {
            return self::fail('archive_size_invalid');
        }
        $sha = @hash_file('sha256', $path);
        if (!is_string($sha) || !hash_equals($expected_sha256, $sha)) {
            return self::fail('archive_digest_mismatch');
        }

        $zip = new \ZipArchive();
        if (true !== $zip->open($path, \ZipArchive::RDONLY)) {
            return self::fail('archive_format_invalid');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_MEMBERS) {
                return self::fail('archive_members_invalid');
            }
            $seen = array();
            $runtime = array();
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat) || !isset($stat['name'], $stat['size']) ||
                    !is_string($stat['name']) || !is_int($stat['size'])) {
                    return self::fail('archive_member_invalid');
                }
                $name = $stat['name'];
                $is_directory = substr($name, -1) === '/';
                $parts = explode('/', $name);
                $end = count($parts) - ($is_directory ? 1 : 0);
                if (strlen($name) > 400 ||
                    strpos($name, '\\') !== false ||
                    strpos($name, 'mcp-bridge-for-divi-woocommerce/') !== 0 ||
                    isset($seen[$name]) ||
                    $name === 'mcp-bridge-for-divi-woocommerce/' && !$is_directory) {
                    return self::fail('archive_path_invalid');
                }
                for ($j = 0; $j < $end; $j++) {
                    if ($parts[$j] === '' || $parts[$j] === '.' || $parts[$j] === '..') {
                        return self::fail('archive_path_invalid');
                    }
                }
                $seen[$name] = true;
                if ($stat['size'] < 0 || ($is_directory && $stat['size'] !== 0)) {
                    return self::fail('archive_member_invalid');
                }
                // Refuse links/special entries, including ones unrelated to
                // the runtime. Never pass a source ZIP to extractTo().
                $opsys = null;
                $attributes = null;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attributes)) {
                    $mode = (($attributes >> 16) & 0170000);
                    if ($mode !== 0 && $mode !== ($is_directory ? 0040000 : 0100000)) {
                        return self::fail('archive_special_file');
                    }
                }
                if (strpos($name, self::PREFIX) !== 0 || $is_directory) {
                    continue;
                }
                $relative = substr($name, strlen(self::PREFIX));
                if (!preg_match('#^[a-zA-Z0-9._/-]{1,200}$#D', $relative)) {
                    return self::fail('runtime_path_invalid');
                }
                $size = $stat['size'];
                if ($size < 1 || $size > self::MAX_FILE_BYTES ||
                    count($runtime) >= self::MAX_RUNTIME_FILES) {
                    return self::fail('runtime_file_limits');
                }
                $total += $size;
                if ($total > self::MAX_RUNTIME_BYTES) {
                    return self::fail('runtime_size_limit');
                }
                if (!isset($stat['crc']) || !is_int($stat['crc'])) {
                    return self::fail('runtime_crc_unavailable');
                }
                $runtime[$relative] = array(
                    'archive_member' => $name,
                    'bytes' => $size,
                    // Member CRC is authenticated by the pinned *entire ZIP* SHA-256.
                    // Check after writing, before signing any installed binary.
                    'crc32' => sprintf('%08x', $stat['crc']),
                );
            }
            foreach (QemuRuntimeStore::required_files() as $required) {
                if (!isset($runtime[$required])) {
                    return self::fail('runtime_required_file_missing');
                }
            }
            ksort($runtime, SORT_STRING);
            return array(
                'success' => true,
                'error_code' => null,
                'archive_sha256' => $sha,
                'guest_abi' => QemuRuntimeStore::guest_abi(),
                'archive_bytes' => $bytes,
                'runtime_bytes' => $total,
                'runtime_files' => $runtime,
                'installer_ready' => false,
                'extracted' => false,
            );
        } finally {
            $zip->close();
        }
    }

    private static function fail(string $code): array {
        return array(
            'success' => false,
            'error_code' => $code,
            'installer_ready' => false,
            'extracted' => false,
        );
    }

    private function __construct() {
    }
}
