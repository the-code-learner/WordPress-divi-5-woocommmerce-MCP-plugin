<?php
// phpcs:disable -- Restricted, immutable external QEMU runtime reader (reviewed separately).
/**
 * Locate an immutable, authenticated Chromium/QEMU runtime outside WordPress.
 *
 * Phase one is read-only. It never downloads, migrates or deletes executable
 * files in a web request. Existing bundled installations remain supported.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class QemuRuntimeStore {
    private const FORMAT = 1;
    private const ABI = 'chromium159-cdp-fullpage-v1';
    // SHA-256 of the REPRODUCIBLE, published Chromium/QEMU sidecar derived
    // from the exact official beta.142 ZIP, not any WordPress plugin ZIP.
    // Guest ABI and pinned digest both gate all persistent runtime installs.
    private const ARCHIVE_SHA256 = 'f6a878021ba976e32e36eef0238d7a4a16095cb4a1514f4b67a536f4b18f8e69';
    private const PRIVATE_DIR = '.divi5-mcp-runtime';
    private const REQUIRED = array(
        'qemu/run-qemu',
        'qemu/bin/qemu-system-x86_64',
        'qemu/lib/ld-linux-x86-64.so.2',
        'qemu/manifest.json',
        'qemu/modules/accel-tcg-x86_64.so',
        'qemu/firmware/bios-microvm.bin',
        'guest-vmlinuz',
        'guest-small.cpio.gz',
        'guest-root.qcow2',
        'host-capabilities',
        'host-loopback-relay',
    );
    private static $selected = null;
    private static $selected_source = 'bundled';
    private static $selected_count = 0;

    /**
     * Resolve only an independently verified external bundle or the legacy
     * in-plugin bundle. No arbitrary path is accepted from a screenshot request.
     */
    public static function package_root(): string {
        if (null !== self::$selected) {
            return self::$selected;
        }

        $legacy = defined('DIVI5_WC_MCP_DIR')
            ? DIVI5_WC_MCP_DIR . 'browser/qemu-chromium159/' : '';
        self::$selected = $legacy;
        self::$selected_source = 'bundled';

        if (!defined('ABSPATH') || !function_exists('wp_salt')) {
            return self::$selected;
        }
        $candidate = self::private_bundle_root((string) ABSPATH);
        if ('' === $candidate) {
            return self::$selected;
        }
        $secret = wp_salt('auth');
        $count = 0;
        if (is_string($secret) && strlen($secret) >= 32
            && self::verify_bundle($candidate, $secret, $count)) {
            self::$selected = $candidate . '/';
            self::$selected_source = 'persistent_verified';
            self::$selected_count = $count;
        }
        return self::$selected;
    }

    /** Fixed status enum; neither private path nor WordPress salt is exposed. */
    public static function source(): string {
        self::package_root();
        return self::$selected_source;
    }

    /** Count every authenticated member, not only the mandatory subset. */
    public static function verified_file_count(): int {
        self::package_root();
        return self::$selected_count;
    }

    /**
     * Derive a location beside, never inside, the canonical WordPress root.
     * Creating the directory and proving host web-server isolation is a
     * separate, explicit administrator installer responsibility.
     */
    public static function private_bundle_root(string $wordpress_root): string {
        $document = realpath($wordpress_root);
        if (!is_string($document) || '' === $document) {
            return '';
        }
        $document = rtrim($document, DIRECTORY_SEPARATOR);
        $parent = dirname($document);
        if ('' === $parent || DIRECTORY_SEPARATOR === $parent || $parent === $document) {
            return '';
        }
        return $parent . '/' . self::PRIVATE_DIR . '/bundles/' . self::ARCHIVE_SHA256;
    }

    /** The fixed runtime source identity accepted by the phase-one locator. */
    public static function pinned_archive_sha256(): string {
        return self::ARCHIVE_SHA256;
    }

    /** The guest capture protocol, which may change without Chromium changing. */
    public static function guest_abi(): string {
        return self::ABI;
    }

    /** Every execution-critical file must be in the signed manifest. */
    public static function required_files(): array {
        return self::REQUIRED;
    }

    /**
     * Validate a candidate installed by a future, independently authenticated
     * installer. A self-described manifest without its site-specific HMAC is
     * NEVER trusted. All file bytes are rehashed before use.
     */
    public static function verify_bundle(string $root, string $secret, ?int &$verified_file_count = null): bool {
        $verified_file_count = 0;
        if (strlen($secret) < 32 || !is_dir($root) || is_link($root)) {
            return false;
        }
        if (!self::safe_directory_chain($root)) {
            return false;
        }
        $manifest_path = $root . '/runtime-manifest.json';
        if (!is_file($manifest_path) || is_link($manifest_path)
            || filesize($manifest_path) < 100 || filesize($manifest_path) > 262144) {
            return false;
        }
        $raw = @file_get_contents($manifest_path);
        if (!is_string($raw)) {
            return false;
        }
        $manifest = json_decode($raw, true);
        if (!is_array($manifest)
            || array_keys($manifest) !== array('format', 'archive_sha256', 'guest_abi', 'files', 'hmac')
            || $manifest['format'] !== self::FORMAT
            || $manifest['archive_sha256'] !== self::ARCHIVE_SHA256
            || $manifest['guest_abi'] !== self::ABI
            || !is_array($manifest['files']) || !is_string($manifest['hmac'])
            || !preg_match('/^[a-f0-9]{64}$/D', $manifest['hmac'])) {
            return false;
        }
        $unsigned = $manifest;
        unset($unsigned['hmac']);
        $encoded = json_encode($unsigned, JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)
            || !hash_equals(hash_hmac('sha256', $encoded, $secret), $manifest['hmac'])) {
            return false;
        }
        $files = $manifest['files'];
        foreach (self::REQUIRED as $required) {
            if (!array_key_exists($required, $files)) {
                return false;
            }
        }
        // Reject unlisted files (including executable libraries and overlays).
        $seen = array();
        try {
            $walker = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($walker as $entry) {
                if ($entry->isLink()) {
                    return false;
                }
                if (!$entry->isFile()) {
                    continue;
                }
                $relative = substr($entry->getPathname(), strlen($root) + 1);
                if ('runtime-manifest.json' === $relative) {
                    continue;
                }
                if (!array_key_exists($relative, $files)) {
                    return false;
                }
                $seen[$relative] = true;
            }
        } catch (\Throwable $e) {
            return false;
        }
        if (count($seen) !== count($files)) {
            return false;
        }
        foreach ($files as $relative => $metadata) {
            if (!is_string($relative)
                || !preg_match('#^[a-zA-Z0-9._/-]{1,200}$#D', $relative)
                || '/' === $relative[0]
                || false !== strpos('/' . $relative . '/', '/../')
                || false !== strpos('/' . $relative . '/', '/./')
                || !is_array($metadata)
                || array_keys($metadata) !== array('bytes', 'sha256')
                || !is_int($metadata['bytes']) || $metadata['bytes'] < 1
                || $metadata['bytes'] > 750000000
                || !is_string($metadata['sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D', $metadata['sha256'])) {
                return false;
            }
            $file = $root . '/' . $relative;
            if (!is_file($file) || is_link($file)
                || filesize($file) !== $metadata['bytes']) {
                return false;
            }
            $digest = @hash_file('sha256', $file);
            if (!is_string($digest) || !hash_equals($metadata['sha256'], $digest)) {
                return false;
            }
        }
        $verified_file_count = count($files);
        return true;
    }

    private static function safe_directory_chain(string $root): bool {
        // Only this exact dirname/marker layout can be considered persistent.
        if (basename(dirname($root)) !== 'bundles'
            || basename(dirname(dirname($root))) !== self::PRIVATE_DIR
            || basename($root) !== self::ARCHIVE_SHA256) {
            return false;
        }
        foreach (array($root, dirname($root), dirname(dirname($root))) as $dir) {
            if (!is_dir($dir) || is_link($dir)) {
                return false;
            }
        }
        return true;
    }

    private function __construct() {
    }
}
