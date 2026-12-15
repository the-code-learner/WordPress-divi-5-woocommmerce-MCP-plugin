<?php
// phpcs:disable -- Fixed, verified release assets; no caller-supplied paths.
/**
 * Select the small release-owned initramfs for the exact persistent runtime.
 * The plugin ZIP is the trust boundary for the overlay manifest, just as
 * for PHP source code. The underlying runtime independently verifies HMAC
 * and SHA-256 for all its files before selecting the persistent root.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

require_once __DIR__ . '/QemuRuntimeStore.php';

final class QemuCaptureOverlay {
    public const PROFILE = 'cdp-bounded-boot-recovery-shm64-proxy-v8';
    private const MAX_BYTES = 8388608;

    public static function watchdog(): ?string {
        $overlay = self::resolve();
        return $overlay === null ? null : dirname($overlay) . '/watchdog';
    }

    public static function resolve(): ?string {
        if (!defined('DIVI5_WC_MCP_DIR')
            || QemuRuntimeStore::source() !== 'persistent_verified') {
            return null;
        }
        return self::verify(DIVI5_WC_MCP_DIR . 'browser/qemu-capture-overlay',
            QemuRuntimeStore::package_root() . 'guest-small.cpio.gz');
    }

    /** Internal verification seam; never an ability input. */
    private static function verify(string $dir, string $base): ?string {
        $manifest = $dir . '/manifest.json';
        $image = $dir . '/guest-capture.cpio.gz';
        if (is_link($dir) || !is_dir($dir)) { return null; }
        $watchdog = $dir . '/watchdog';
        foreach (array($manifest, $image, $base, $watchdog) as $path) {
            if (is_link($path) || !is_file($path)) { return null; }
        }
        $size = @filesize($manifest);
        if (!is_int($size) || $size < 100 || $size > 2048) { return null; }
        $raw = @file_get_contents($manifest);
        $m = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($m) || count($m) !== 9
            || ($m['format'] ?? null) !== 2
            || ($m['runtime_archive_sha256'] ?? '') !== QemuRuntimeStore::pinned_archive_sha256()
            || ($m['guest_abi'] ?? '') !== QemuRuntimeStore::guest_abi()
            || ($m['profile'] ?? '') !== self::PROFILE
            || !is_int($m['overlay_bytes'] ?? null)
            || $m['overlay_bytes'] < 1 || $m['overlay_bytes'] > self::MAX_BYTES
            || @filesize($image) !== $m['overlay_bytes']
            || !is_int($m['watchdog_bytes'] ?? null) || $m['watchdog_bytes'] < 1
            || $m['watchdog_bytes'] > 4194304 || @filesize($watchdog) !== $m['watchdog_bytes']) { return null; }
        $base_bytes = @filesize($base);
        if (!is_int($base_bytes) || $base_bytes < 1 || $base_bytes >= $m['overlay_bytes']) { return null; }
        foreach (array('base_initrd_sha256'=>$base, 'overlay_sha256'=>$image, 'watchdog_sha256'=>$watchdog) as $key=>$path) {
            $expected = $m[$key] ?? null;
            $actual = @hash_file('sha256', $path);
            if (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D', $expected)
                || !is_string($actual) || !hash_equals($expected, $actual)) { return null; }
        }
        return $image;
    }
}
