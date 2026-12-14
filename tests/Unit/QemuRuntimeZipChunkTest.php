<?php
// phpcs:disable -- Pure ZIP streaming regression tests for Chromium guest disk extraction.
/**
 * Test resumability, bounded writes and authenticated ZIP member CRC.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeZipChunk;
use PHPUnit\Framework\TestCase;

final class QemuRuntimeZipChunkTest extends TestCase {
    private $paths = array();

    protected function setUp(): void {
        parent::setUp();
        if (!class_exists('ZipArchive')) {
            self::markTestSkipped('PHP ZipArchive extension unavailable.');
        }
    }

    protected function tearDown(): void {
        foreach ($this->paths as $path) {
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function fixture(string $payload): array {
        $prefix = sys_get_temp_dir() . '/divi-runtime-chunk-' . bin2hex(random_bytes(6));
        $zip_path = $prefix . '.zip';
        $partial = $prefix . '.partial';
        $this->paths[] = $zip_path;
        $this->paths[] = $partial;
        $member = 'mcp-bridge-for-divi-woocommerce/browser/qemu-chromium159/guest-root.qcow2';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zip_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        self::assertTrue($zip->addFromString($member, $payload));
        self::assertTrue($zip->setCompressionName($member, \ZipArchive::CM_DEFLATE, 6));
        self::assertTrue($zip->close());
        return array($zip_path, $member, $partial, hash('crc32b', $payload));
    }

    public function test_large_compressed_member_is_extracted_incrementally_and_resumes(): void {
        $payload = str_repeat('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', 24000);
        list($zip, $member, $partial, $crc) = $this->fixture($payload);
        $bytes = 0;
        $steps = 0;
        do {
            $r = QemuRuntimeZipChunk::extract($zip, $member, $partial, strlen($payload), $crc, 30000);
            self::assertTrue($r['success'], (string) $r['error_code']);
            self::assertLessThanOrEqual(30000, $r['bytes'] - $bytes);
            $bytes = $r['bytes'];
            $steps++;
            self::assertLessThan(35, $steps);
        } while (!$r['complete']);
        self::assertGreaterThan(1, $steps);
        self::assertSame(strlen($payload), $bytes);
        self::assertSame($payload, file_get_contents($partial));
        self::assertSame($crc, hash_file('crc32b', $partial));
        $again = QemuRuntimeZipChunk::extract($zip, $member, $partial, strlen($payload), $crc, 30000);
        self::assertTrue($again['success']);
        self::assertTrue($again['complete']);
    }

    public function test_tampering_with_downloaded_partial_is_rejected_before_completion(): void {
        $payload = str_repeat('trusted-vm-disk-', 12);
        list($zip, $member, $partial, $crc) = $this->fixture($payload);
        $r = QemuRuntimeZipChunk::extract($zip, $member, $partial, strlen($payload), $crc, 17);
        self::assertTrue($r['success']);
        self::assertFalse($r['complete']);
        file_put_contents($partial, str_repeat('X', 17));
        for ($i = 0; $i < 25; $i++) {
            $r = QemuRuntimeZipChunk::extract($zip, $member, $partial, strlen($payload), $crc, 17);
            if (!$r['success']) {
                break;
            }
        }
        self::assertFalse($r['success']);
        self::assertSame('extracted_crc_mismatch', $r['error_code']);
    }

    public function test_wrong_crc_or_file_size_and_path_are_refused(): void {
        list($zip, $member, $partial, $crc) = $this->fixture('some expected bytes');
        $wrong = QemuRuntimeZipChunk::extract($zip, $member, $partial, 19, '00000000');
        self::assertFalse($wrong['success']);
        self::assertSame('zip_member_changed', $wrong['error_code']);

        $wrong = QemuRuntimeZipChunk::extract($zip, $member, $partial, 5, $crc);
        self::assertFalse($wrong['success']);
        self::assertSame('zip_member_changed', $wrong['error_code']);

        $wrong = QemuRuntimeZipChunk::extract($zip, '../bad', $partial, 19, $crc);
        self::assertSame('invalid_extraction_parameters', $wrong['error_code']);

        $link = $partial . '.link';
        $this->paths[] = $link;
        symlink($zip, $link);
        $wrong = QemuRuntimeZipChunk::extract($zip, $member, $link, 19, $crc);
        self::assertSame('invalid_extraction_parameters', $wrong['error_code']);
    }
    public function test_runtime_only_zip_entries_are_valid_stream_inputs(): void {
        $payload = str_repeat('sidecar-content-', 42);
        $path = sys_get_temp_dir() . '/divi-runtime-sidecar-part-' . bin2hex(random_bytes(6)) . '.zip';
        $partial = $path . '.partial';
        $this->paths[] = $path;
        $this->paths[] = $partial;
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        self::assertTrue($zip->addFromString('guest-root.qcow2', $payload));
        self::assertTrue($zip->close());
        do {
            $r = QemuRuntimeZipChunk::extract(
                $path, 'guest-root.qcow2', $partial,
                strlen($payload), hash('crc32b', $payload), 67
            );
            self::assertTrue($r['success'], (string) $r['error_code']);
        } while (!$r['complete']);
        self::assertSame($payload, file_get_contents($partial));
    }

}
