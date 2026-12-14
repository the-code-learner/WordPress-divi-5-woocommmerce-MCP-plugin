<?php
// phpcs:disable -- Validates SHA-pinned QEMU module archive entry rules.
/**
 * Offline sidecar verification: only relative, regular, bounded files.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeSidecarArchive;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore;
use PHPUnit\Framework\TestCase;

final class QemuRuntimeSidecarArchiveTest extends TestCase {
    private $temporary = array();

    protected function setUp(): void {
        parent::setUp();
        if (!class_exists('ZipArchive')) {
            self::markTestSkipped('ZipArchive is unavailable.');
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

    private function fixture(?string $missing = null, ?string $extra = null,
        bool $special = false): string {
        $path = sys_get_temp_dir() . '/divi-sidecar-' . bin2hex(random_bytes(6)) . '.zip';
        $this->temporary[] = $path;
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        foreach (QemuRuntimeStore::required_files() as $relative) {
            if ($relative === $missing) {
                continue;
            }
            $zip->addFromString($relative, 'expected-bytes:' . $relative);
            $zip->setExternalAttributesName($relative, 3, 0100600 << 16);
        }
        if ($extra !== null) {
            $zip->addFromString($extra, 'unsafe');
            $zip->setExternalAttributesName($extra, 3,
                ($special ? 0120777 : 0100600) << 16);
        }
        self::assertTrue($zip->close());
        return $path;
    }

    private function inspect_fixture(string $path, ?string $digest = null): array {
        $method = new \ReflectionMethod(QemuRuntimeSidecarArchive::class, 'inspect_with_digest');
        $method->setAccessible(true);
        return $method->invoke(null, $path, $digest ?? hash_file('sha256', $path), filesize($path));
    }

    public function test_expected_relative_members_pass_without_extracting(): void {
        $path = $this->fixture();
        $result = $this->inspect_fixture($path);
        self::assertTrue($result['success'], (string) $result['error_code']);
        self::assertSame(QemuRuntimeStore::guest_abi(), $result['guest_abi']);
        self::assertCount(count(QemuRuntimeStore::required_files()), $result['runtime_files']);
        self::assertSame('guest-root.qcow2',
            $result['runtime_files']['guest-root.qcow2']['archive_member']);
        self::assertSame(hash('crc32b', 'expected-bytes:guest-root.qcow2'),
            $result['runtime_files']['guest-root.qcow2']['crc32']);
        self::assertTrue($result['installer_ready']);
        self::assertFalse($result['extracted']);
    }

    public function test_production_entrypoint_rejects_all_unpublished_zip_bytes(): void {
        $path = $this->fixture();
        $result = QemuRuntimeSidecarArchive::inspect_pinned($path);
        self::assertFalse($result['success']);
        self::assertSame('archive_size_mismatch', $result['error_code']);
        self::assertSame(175172105, QemuRuntimeSidecarArchive::SOURCE_BYTES);
        self::assertSame(
            'f6a878021ba976e32e36eef0238d7a4a16095cb4a1514f4b67a536f4b18f8e69',
            QemuRuntimeSidecarArchive::SOURCE_SHA256
        );
    }

    public function test_missing_required_binary_is_rejected(): void {
        $path = $this->fixture('host-loopback-relay');
        self::assertSame('runtime_file_limits', $this->inspect_fixture($path)['error_code']);
        $path = $this->fixture('host-loopback-relay', 'unrelated-file');
        self::assertSame('runtime_required_file_missing', $this->inspect_fixture($path)['error_code']);
    }

    public function test_path_traversal_and_special_members_are_rejected(): void {
        foreach (array('../evil', 'qemu/../escape', '/absolute/file', 'qemu/./bad',
            'another\\folder', 'unexpected/file/') as $extra) {
            $path = $this->fixture(null, $extra);
            self::assertSame('archive_path_invalid', $this->inspect_fixture($path)['error_code']);
        }
        $path = $this->fixture(null, 'qemu/symlink', true);
        self::assertSame('archive_special_file', $this->inspect_fixture($path)['error_code']);
    }

    public function test_modified_bytes_and_symlinked_archive_path_fail(): void {
        $path = $this->fixture();
        self::assertSame('archive_digest_mismatch',
            $this->inspect_fixture($path, str_repeat('0', 64))['error_code']);
        $link = $path . '.link';
        $this->temporary[] = $link;
        symlink($path, $link);
        self::assertSame('archive_unavailable', $this->inspect_fixture($link)['error_code']);
    }
}
