<?php
/**
 * Verify persistent QEMU runtime provenance and safe fallback invariants.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore;
use PHPUnit\Framework\TestCase;

final class QemuRuntimeStoreTest extends TestCase {
    private $temporary_directories = array();

    protected function tearDown(): void {
        foreach ($this->temporary_directories as $directory) {
            $this->remove_directory($directory);
        }
        parent::tearDown();
    }

    private function fixture(): array {
        $base = sys_get_temp_dir() . '/divi5-runtime-test-' . bin2hex(random_bytes(6));
        $this->temporary_directories[] = $base;
        $wp = $base . '/public_html';
        mkdir($wp, 0700, true);
        $root = QemuRuntimeStore::private_bundle_root($wp);
        mkdir($root, 0700, true);
        $files = array();
        foreach (QemuRuntimeStore::required_files() as $relative) {
            $file = $root . '/' . $relative;
            $parent = dirname($file);
            if (!is_dir($parent)) {
                mkdir($parent, 0700, true);
            }
            $data = 'trusted-bundle-test:' . $relative;
            file_put_contents($file, $data);
            $files[$relative] = array(
                'bytes' => strlen($data),
                'sha256' => hash('sha256', $data),
            );
        }
        $payload = array(
            'format' => 1,
            'archive_sha256' => QemuRuntimeStore::pinned_archive_sha256(),
            'guest_abi' => QemuRuntimeStore::guest_abi(),
            'files' => $files,
        );
        $this->seal($root, $payload);
        return array($root, $payload, $base);
    }

    private function seal(string $root, array $unsigned): void {
        $manifest = $unsigned;
        $encoded = json_encode($unsigned, JSON_UNESCAPED_SLASHES);
        $manifest['hmac'] = hash_hmac('sha256', $encoded, str_repeat('secret', 8));
        file_put_contents($root . '/runtime-manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES));
    }

    private function remove_directory(string $dir): void {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($dir);
    }

    public function test_private_path_is_sibling_of_document_root_and_not_a_public_upload(): void {
        list($root, $payload, $base) = $this->fixture();
        self::assertSame(
            $base . '/.divi5-mcp-runtime/bundles/' . QemuRuntimeStore::pinned_archive_sha256(),
            $root
        );
        self::assertStringNotContainsString('/public_html/', $root);
        self::assertSame('', QemuRuntimeStore::private_bundle_root('/does-not-exist-' . bin2hex(random_bytes(4))));
        self::assertSame('chromium159-cdp-fullpage-v1', QemuRuntimeStore::guest_abi());
    }

    public function test_authenticated_complete_bundle_passes_and_wrong_secret_fails(): void {
        list($root) = $this->fixture();
        self::assertTrue(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('wrong!', 8)));
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, 'short'));
    }

    public function test_verified_count_includes_extra_authenticated_members_and_resets_on_failure(): void {
        list($root, $payload) = $this->fixture();
        $extra = 'qemu/lib/extra-test-library.so';
        $data = 'extra authenticated member';
        file_put_contents($root . '/' . $extra, $data);
        $payload['files'][$extra] = array('bytes' => strlen($data), 'sha256' => hash('sha256', $data));
        $this->seal($root, $payload);
        $count = 0;
        self::assertTrue(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8), $count));
        self::assertSame(count(QemuRuntimeStore::required_files()) + 1, $count);
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('wrong!', 8), $count));
        self::assertSame(0, $count);
    }

    public function test_tampering_with_binary_is_detected_even_when_size_stays_identical(): void {
        list($root) = $this->fixture();
        $path = $root . '/guest-root.qcow2';
        $original = file_get_contents($path);
        file_put_contents($path, str_repeat('Z', strlen($original)));
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
    }

    public function test_missing_file_or_unlisted_file_is_rejected(): void {
        list($root) = $this->fixture();
        unlink($root . '/host-loopback-relay');
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
        list($root) = $this->fixture();
        file_put_contents($root . '/unverified-executable', 'untrusted');
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
    }

    public function test_untrusted_archive_digest_or_guest_abi_is_rejected(): void {
        list($root, $payload) = $this->fixture();
        $payload['archive_sha256'] = str_repeat('0', 64);
        $this->seal($root, $payload);
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
        $payload['archive_sha256'] = QemuRuntimeStore::pinned_archive_sha256();
        $payload['guest_abi'] = 'chromium159-cdp-viewport-old';
        $this->seal($root, $payload);
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
    }

    public function test_manifest_cannot_use_traversal_or_symlink_for_executable_files(): void {
        list($root, $payload) = $this->fixture();
        $original = $root . '/guest-vmlinuz';
        unlink($original);
        symlink($root . '/guest-root.qcow2', $original);
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
        list($root, $payload) = $this->fixture();
        $payload['files']['../outside'] = array('bytes' => 1, 'sha256' => str_repeat('0', 64));
        $this->seal($root, $payload);
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
    }

    public function test_unsealed_manifest_and_symlinked_runtime_parent_fail_closed(): void {
        list($root, $payload) = $this->fixture();
        $unsigned = json_encode($payload, JSON_UNESCAPED_SLASHES);
        file_put_contents($root . '/runtime-manifest.json', $unsigned);
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
        list($root, $payload, $base) = $this->fixture();
        $bundles = dirname($root);
        rename($bundles, $base . '/real-bundles');
        symlink($base . '/real-bundles', $bundles);
        self::assertFalse(QemuRuntimeStore::verify_bundle($root, str_repeat('secret', 8)));
    }
}
