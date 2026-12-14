<?php
// phpcs:disable -- Security boundary tests for background QEMU module lifecycle.
/**
 * Test the automatic Chromium/QEMU installer without HTTP or WordPress I/O.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeAutoInstaller;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore;
use PHPUnit\Framework\TestCase;

final class QemuRuntimeAutoInstallerTest extends TestCase {
    public function test_content_range_must_match_every_byte_of_requested_release_asset(): void {
        self::assertTrue(QemuRuntimeAutoInstaller::valid_content_range(
            'bytes 0-4194303/175172105', 0, 4194303, 175172105
        ));
        self::assertTrue(QemuRuntimeAutoInstaller::valid_content_range(
            'bytes 171966464-175172104/175172105', 171966464, 175172104, 175172105
        ));
        foreach (array(
            'bytes 0-4194303/195546650',
            'bytes 1-4194303/175172105',
            'bytes 0-4194304/175172105',
            'bytes 0-4194303/*',
            'bytes */175172105',
            'bytes 0-4194303/175172105' . "\n" . 'X:evil',
            '0-4194303/175172105',
        ) as $bad) {
            self::assertFalse(
                QemuRuntimeAutoInstaller::valid_content_range($bad, 0, 4194303, 175172105),
                $bad
            );
        }
        self::assertFalse(QemuRuntimeAutoInstaller::valid_content_range('bytes 3-2/9', 3, 2, 9));
    }

    public function test_source_is_immutable_official_https_release_and_guest_abi_is_fixed(): void {
        $reflect = new \ReflectionClass(QemuRuntimeAutoInstaller::class);
        $source = $reflect->getConstant('SOURCE');
        self::assertSame(
            'https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/download/v1.4.0-beta.142/mcp-qemu-chromium159-runtime-v1.zip',
            $source
        );
        self::assertSame(175172105, $reflect->getConstant('ARCHIVE_BYTES'));
        self::assertSame(4194304, $reflect->getConstant('CHUNK_BYTES'));
        self::assertSame('chromium159-cdp-fullpage-v1', QemuRuntimeStore::guest_abi());
        self::assertSame(64, strlen(QemuRuntimeStore::pinned_archive_sha256()));
    }

    public function test_extraction_batch_has_file_byte_and_time_limits(): void {
        $method = new \ReflectionMethod(QemuRuntimeAutoInstaller::class, 'batch_can_continue');
        $method->setAccessible(true);
        self::assertTrue($method->invoke(null, 0, 16777216, 105.0, 100.0));
        self::assertTrue($method->invoke(null, 7, 1, 105.0, 104.9));
        self::assertFalse($method->invoke(null, 8, 1, 105.0, 104.9));
        self::assertFalse($method->invoke(null, 1, 0, 105.0, 104.9));
        self::assertFalse($method->invoke(null, 1, 1, 105.0, 105.0));
    }

    public function test_directory_chain_refuses_symlinks_and_escape_from_stage(): void {
        $root = sys_get_temp_dir() . '/divi-module-install-' . bin2hex(random_bytes(6));
        mkdir($root, 0700);
        mkdir($root . '/inside', 0700);
        $method = new \ReflectionMethod(QemuRuntimeAutoInstaller::class, 'safe_child_directory');
        $method->setAccessible(true);
        try {
            self::assertTrue($method->invoke(null, $root, $root . '/inside'));
            self::assertFalse($method->invoke(null, $root, $root . '/missing'));
            self::assertFalse($method->invoke(null, $root, sys_get_temp_dir()));
            symlink(sys_get_temp_dir(), $root . '/linked');
            self::assertFalse($method->invoke(null, $root, $root . '/linked'));
        } finally {
            unlink($root . '/linked');
            rmdir($root . '/inside');
            rmdir($root);
        }
    }
}
