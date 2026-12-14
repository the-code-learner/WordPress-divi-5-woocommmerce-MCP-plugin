<?php
// phpcs:disable -- Pure, bounded ZIP stream extractor reviewed for large Chromium disks.
/**
 * Extract one bounded chunk from one pinned, previously inspected ZIP member.
 *
 * Pure file I/O: never picks URLs, paths or executable arguments. The caller
 * validates the ZIP's whole-file SHA-256, path, member identity, target parent
 * directory and locking. The ZIP member CRC is part of that pinned archive.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class QemuRuntimeZipChunk {
    /**
     * @return array{success:bool, complete:bool, bytes:int, error_code:?string}
     */
    public static function extract(
        string $zip_path,
        string $member_name,
        string $partial_path,
        int $expected_bytes,
        string $expected_crc32,
        int $chunk_bytes = 16777216
    ): array {
        if (!class_exists('ZipArchive') || !is_file($zip_path) || is_link($zip_path)
            || $expected_bytes < 1 || $expected_bytes > 750000000
            || $chunk_bytes < 1 || $chunk_bytes > 33554432
            || !preg_match('/^[a-f0-9]{8}$/D', $expected_crc32)
            || !preg_match('#^mcp-bridge-for-divi-woocommerce/browser/qemu-chromium159/[a-zA-Z0-9._/-]{1,200}$#D', $member_name)
            || strpos('/' . $member_name . '/', '/../') !== false
            || strpos('/' . $member_name . '/', '/./') !== false
            || is_link($partial_path)
            || (file_exists($partial_path) && !is_file($partial_path))) {
            return self::fail('invalid_extraction_parameters');
        }
        $offset = is_file($partial_path) ? @filesize($partial_path) : 0;
        if (!is_int($offset) || $offset < 0 || $offset > $expected_bytes) {
            return self::fail('invalid_partial_size');
        }
        $zip = new \ZipArchive();
        if (true !== $zip->open($zip_path, \ZipArchive::RDONLY)) {
            return self::fail('zip_unavailable');
        }
        try {
            $stat = $zip->statName($member_name);
            if (!is_array($stat) || !isset($stat['size'], $stat['crc'])
                || !is_int($stat['size']) || !is_int($stat['crc'])
                || $stat['size'] !== $expected_bytes
                || sprintf('%08x', $stat['crc']) !== $expected_crc32) {
                return self::fail('zip_member_changed');
            }

            // fopen('c+b') never truncates an interrupted partial file.
            $target = @fopen($partial_path, 'c+b');
            if (!$target) {
                return self::fail('partial_unwritable');
            }
            try {
                if (fseek($target, 0, SEEK_END) !== 0 || ftell($target) !== $offset) {
                    return self::fail('partial_position_changed');
                }
                if ($offset < $expected_bytes) {
                    $source = $zip->getStream($member_name);
                    if (!is_resource($source)) {
                        return self::fail('member_stream_unavailable');
                    }
                    try {
                        // PHP's compressed ZIP stream is not seekable.
                        // Discard the verified prefix without using RAM or
                        // re-extracting the whole disk into the web request.
                        if ($offset > 0) {
                            $discard = @fopen('/dev/null', 'wb');
                            if (!$discard) {
                                return self::fail('discard_stream_unavailable');
                            }
                            try {
                                $skipped = @stream_copy_to_stream($source, $discard, $offset);
                            } finally {
                                fclose($discard);
                            }
                            if ($skipped !== $offset) {
                                return self::fail('partial_prefix_unavailable');
                            }
                        }
                        $remaining = $expected_bytes - $offset;
                        $amount = min($chunk_bytes, $remaining);
                        $copied = @stream_copy_to_stream($source, $target, $amount);
                        if ($copied !== $amount || !fflush($target)) {
                            @ftruncate($target, $offset);
                            return self::fail('chunk_write_failed');
                        }
                        $offset += $amount;
                    } finally {
                        fclose($source);
                    }
                }
            } finally {
                fclose($target);
            }
            clearstatcache(true, $partial_path);
            if (filesize($partial_path) !== $offset) {
                return self::fail('partial_length_mismatch');
            }
            if ($offset === $expected_bytes) {
                // Critically, a crash between cron steps must not allow a
                // corrupted/tampered partial disk to be HMAC-signed.
                $written_crc32 = @hash_file('crc32b', $partial_path);
                if (!is_string($written_crc32)
                    || !hash_equals($expected_crc32, $written_crc32)) {
                    return self::fail('extracted_crc_mismatch');
                }
            }
            return array('success' => true, 'complete' => $offset === $expected_bytes,
                'bytes' => $offset, 'error_code' => null);
        } finally {
            $zip->close();
        }
    }

    private static function fail(string $error_code): array {
        return array('success' => false, 'complete' => false,
            'bytes' => 0, 'error_code' => $error_code);
    }

    private function __construct() {
    }
}
