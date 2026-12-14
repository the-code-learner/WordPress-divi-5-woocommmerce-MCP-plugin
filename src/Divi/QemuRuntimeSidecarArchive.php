<?php
// phpcs:disable -- SHA-pinned ZIP security boundary tested separately.
/**
 * Validate the verified, canonical Chromium159 sidecar ZIP before execution.
 *
 * The sidecar was deterministically derived from the exact published beta.142
 * full ZIP by CI. It has *relative* entry names, unlike the old full plugin
 * ZIP. The digest below comes from two independent reproducibility builds.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

require_once __DIR__ . '/QemuRuntimeStore.php';

final class QemuRuntimeSidecarArchive {
    public const SOURCE_SHA256 = 'f6a878021ba976e32e36eef0238d7a4a16095cb4a1514f4b67a536f4b18f8e69';
    public const SOURCE_BYTES = 175172105;
    public const SOURCE_RELEASE = 'v1.4.0-beta.142';
    public const SOURCE_ASSET = 'mcp-qemu-chromium159-runtime-v1.zip';
    private const MAX_RUNTIME_FILES = 2000;
    private const MAX_RUNTIME_BYTES = 1500000000;
    private const MAX_FILE_BYTES = 750000000;

    /**
     * Only a digest hardcoded from independent trusted release CI is accepted
     * by production code. No user-supplied digest or URL is trusted.
     *
     * @return array<string,mixed>
     */
    public static function inspect_pinned(string $path): array {
        return self::inspect_with_digest($path, self::SOURCE_SHA256, self::SOURCE_BYTES);
    }

    /**
     * Private synthetic-fixture seam; never expose digest arguments via MCP.
     */
    private static function inspect_with_digest(string $path, string $trusted, int $bytes): array {
        if (!class_exists('ZipArchive')) {
            return self::fail('zip_unavailable');
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $trusted) || $bytes <= 0 ||
            $bytes > 250000000 || !is_file($path) || is_link($path)) {
            return self::fail('archive_unavailable');
        }
        $actual_bytes = @filesize($path);
        if (!is_int($actual_bytes) || $actual_bytes !== $bytes) {
            return self::fail('archive_size_mismatch');
        }
        $digest = @hash_file('sha256', $path);
        if (!is_string($digest) || !hash_equals($trusted, $digest)) {
            return self::fail('archive_digest_mismatch');
        }
        $zip = new \ZipArchive();
        if (true !== $zip->open($path, \ZipArchive::RDONLY)) {
            return self::fail('archive_format_invalid');
        }
        try {
            if ($zip->numFiles < count(QemuRuntimeStore::required_files())
                || $zip->numFiles > self::MAX_RUNTIME_FILES) {
                return self::fail('runtime_file_limits');
            }
            $files = array();
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)
                    || !isset($stat['name'], $stat['size'], $stat['crc'])
                    || !is_string($stat['name'])
                    || !is_int($stat['size']) || !is_int($stat['crc'])) {
                    return self::fail('archive_member_invalid');
                }
                $name = $stat['name'];
                if (isset($files[$name]) || strlen($name) > 200
                    || !preg_match('#^[a-zA-Z0-9._/-]+$#D', $name)
                    || '/' === substr($name, -1)) {
                    return self::fail('archive_path_invalid');
                }
                foreach (explode('/', $name) as $component) {
                    if ($component === '' || $component === '.' || $component === '..') {
                        return self::fail('archive_path_invalid');
                    }
                }
                $os = null;
                $attrs = null;
                if (!$zip->getExternalAttributesIndex($i, $os, $attrs)
                    || (($attrs >> 16) & 0170000) !== 0100000) {
                    // This specific derived ZIP has UNIX regular files only.
                    // It may not contain symlinks, directories, or devices.
                    return self::fail('archive_special_file');
                }
                if ($stat['size'] < 1 || $stat['size'] > self::MAX_FILE_BYTES) {
                    return self::fail('runtime_file_size_invalid');
                }
                $total += $stat['size'];
                if ($total > self::MAX_RUNTIME_BYTES) {
                    return self::fail('runtime_total_size_invalid');
                }
                $files[$name] = array(
                    'archive_member' => $name,
                    'bytes' => $stat['size'],
                    'crc32' => sprintf('%08x', $stat['crc']),
                );
            }
            foreach (QemuRuntimeStore::required_files() as $required) {
                if (!isset($files[$required])) {
                    return self::fail('runtime_required_file_missing');
                }
            }
            ksort($files, SORT_STRING);
            return array(
                'success' => true,
                'error_code' => null,
                'archive_sha256' => $digest,
                'guest_abi' => QemuRuntimeStore::guest_abi(),
                'archive_bytes' => $actual_bytes,
                'runtime_bytes' => $total,
                'runtime_files' => $files,
                'installer_ready' => true,
                'extracted' => false,
            );
        } finally {
            $zip->close();
        }
    }

    private static function fail(string $error_code): array {
        return array('success' => false, 'error_code' => $error_code,
            'installer_ready' => false, 'extracted' => false);
    }

    private function __construct() {
    }
}
