<?php
/**
 * Verify fixed overlay manifest, wrong ABI, tamper, missing files and symlink refusal.
 *
 * @package Divi5WooCommerceMCP
 */
// phpcs:disable -- Private temporary fixture, no real runtime or user data.
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuCaptureOverlay;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore;
use PHPUnit\Framework\TestCase;

final class QemuCaptureOverlayTest extends TestCase {
    public function test_overlay_verification_is_bound_to_runtime_and_bytes(): void {
        $dir = sys_get_temp_dir() . '/overlay-fixture-' . bin2hex(random_bytes(6));
        mkdir($dir, 0700);
        $base = $dir . '/base.gz';
        $overlay = $dir . '/guest-capture.cpio.gz';
        $manifest = $dir . '/manifest.json';
        $method = new \ReflectionMethod(QemuCaptureOverlay::class, 'verify');
        $method->setAccessible(true);
        try {
            file_put_contents($base, 'base');
            file_put_contents($overlay, 'base+overlay');
            $watchdog = $dir . '/watchdog';
            file_put_contents($watchdog,'watchdog');
            $m = array('format'=>2,'watchdog_sha256'=>hash_file('sha256',$watchdog),'watchdog_bytes'=>filesize($watchdog),'runtime_archive_sha256'=>QemuRuntimeStore::pinned_archive_sha256(),
                'guest_abi'=>QemuRuntimeStore::guest_abi(),'profile'=>QemuCaptureOverlay::PROFILE,
                'base_initrd_sha256'=>hash_file('sha256',$base),'overlay_sha256'=>hash_file('sha256',$overlay),
                'overlay_bytes'=>filesize($overlay));
            file_put_contents($manifest,json_encode($m));
            self::assertSame($overlay,$method->invoke(null,$dir,$base));
            file_put_contents($watchdog,'tampered');
            clearstatcache();
            self::assertNull($method->invoke(null,$dir,$base));
            file_put_contents($watchdog,'watchdog');
            clearstatcache();
            file_put_contents($overlay,'base+tamper!');
            clearstatcache();
            self::assertNull($method->invoke(null,$dir,$base));
            file_put_contents($overlay,'base+overlay');
            file_put_contents($base,'evil');
            clearstatcache();
            self::assertNull($method->invoke(null,$dir,$base));
            file_put_contents($base,'base');
            $wrong=$m; $wrong['guest_abi']='wrong';
            file_put_contents($manifest,json_encode($wrong));
            clearstatcache();
            self::assertNull($method->invoke(null,$dir,$base));
            file_put_contents($manifest,json_encode($m));
            unlink($overlay);
            symlink($base,$overlay);
            self::assertNull($method->invoke(null,$dir,$base));
        } finally {
            @unlink($dir . '/watchdog'); @unlink($overlay); @unlink($manifest); @unlink($base); @rmdir($dir);
        }
    }
}
