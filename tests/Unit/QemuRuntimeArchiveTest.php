<?php
// phpcs:disable -- Security boundary tests for immutable QEMU ZIP provenance.
/**
 * Test the read-only verified archive inspection stage.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeArchive;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore;
use PHPUnit\Framework\TestCase;

final class QemuRuntimeArchiveTest extends TestCase {
    private const PREFIX = 'mcp-bridge-for-divi-woocommerce/browser/qemu-chromium159/';
    private $temporary = array();

    protected function setUp(): void {
        parent::setUp();
        if (!class_exists('ZipArchive')) {
            self::markTestSkipped('PHP ZipArchive extension unavailable.');
        }
    }

    protected function tearDown(): void {
        foreach ($this->temporary as $path) {
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function fixture(?string $missing = null, ?string $extra = null): string {
        $path = sys_get_temp_dir() . '/divi-runtime-archive-' . bin2hex(random_bytes(10)) . '.zip';
        $this->temporary[] = $path;
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('mcp-bridge-for-divi-woocommerce/src/Version.php', '<?php');
        foreach (QemuRuntimeStore::required_files() as $relative) {
            if ($relative !== $missing) {
                $zip->addFromString(self::PREFIX . $relative, 'expected-content:' . $relative);
            }
        }
        if ($extra !== null) {
            $zip->addFromString($extra, 'untrusted-content');
        }
        self::assertTrue($zip->close());
        return $path;
    }

    /** Test-only reflection: production API accepts only a pinned official SHA. */
    private function inspect_fixture(string $path, ?string $digest = null): array {
        $method = new \ReflectionMethod(QemuRuntimeArchive::class, 'inspect_with_digest');
        $method->setAccessible(true);
        return $method->invoke(null, $path, $digest ?? hash_file('sha256', $path));
    }

    public function test_complete_archive_produces_a_bounded_runtime_inventory_without_extraction(): void {
        $path = $this->fixture();
        $result = $this->inspect_fixture($path);
        self::assertTrue($result['success']);
        self::assertNull($result['error_code']);
        self::assertSame(QemuRuntimeStore::guest_abi(), $result['guest_abi']);
        self::assertSame(hash_file('sha256', $path), $result['archive_sha256']);
        self::assertCount(count(QemuRuntimeStore::required_files()), $result['runtime_files']);
        self::assertArrayHasKey('guest-root.qcow2', $result['runtime_files']);
        self::assertFalse($result['installer_ready']);
        self::assertFalse($result['extracted']);
    }

    public function test_official_entry_point_does_not_trust_a_self_described_archive(): void {
        $path = $this->fixture();
        $result = QemuRuntimeArchive::inspect_official($path);
        self::assertFalse($result['success']);
        self::assertSame('archive_digest_mismatch', $result['error_code']);
    }

    public function test_wrong_archive_sha_and_changed_archive_bytes_fail_closed(): void {
        $path = $this->fixture();
        $sha = hash_file('sha256', $path);
        self::assertSame('archive_digest_mismatch',
            $this->inspect_fixture($path, str_repeat('0', 64))['error_code']);
        file_put_contents($path, 'tampered', FILE_APPEND);
        self::assertSame('archive_digest_mismatch',
            $this->inspect_fixture($path, $sha)['error_code']);
    }

    public function test_missing_executable_component_is_rejected(): void {
        $path = $this->fixture('qemu/bin/qemu-system-x86_64');
        self::assertSame('runtime_required_file_missing',
            $this->inspect_fixture($path)['error_code']);
    }

    public function test_zip_slip_and_foreign_top_level_paths_are_rejected(): void {
        foreach (array(
            self::PREFIX . '../outside',
            'another-plugin/browser/qemu-chromium159/guest-root.qcow2',
            self::PREFIX . './guest-rogue',
        ) as $entry) {
            $path = $this->fixture(null, $entry);
            self::assertSame('archive_path_invalid', $this->inspect_fixture($path)['error_code']);
        }
    }

    public function test_zip_symlink_payload_is_rejected(): void {
        $path = $this->fixture();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $name = self::PREFIX . 'host-symlink';
        $zip->addFromString($name, '../../etc/passwd');
        self::assertTrue($zip->setExternalAttributesName($name, 3, 0120777 << 16));
        self::assertTrue($zip->close());
        self::assertSame('archive_special_file', $this->inspect_fixture($path)['error_code']);
    }

    public function test_symlinked_archive_path_is_rejected_before_hashing(): void {
        $path = $this->fixture();
        $link = $path . '.link';
        $this->temporary[] = $link;
        self::assertTrue(symlink($path, $link));
        self::assertSame('archive_unavailable', $this->inspect_fixture($link)['error_code']);
    }
}
