<?php
/**
 * QEMU host preflight privacy and classification tests.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuBrowserProbe;
use PHPUnit\Framework\TestCase;

final class QemuBrowserProbeTest extends TestCase {
    public function test_preflight_has_no_user_parameters(): void {
        $method = new \ReflectionMethod( QemuBrowserProbe::class, 'preflight' );
        self::assertTrue( $method->isStatic() );
        self::assertTrue( $method->isPublic() );
        self::assertSame( 0, $method->getNumberOfParameters() );
    }

    public function test_termination_signal_is_a_fixed_enum(): void {
        $method = new \ReflectionMethod( QemuBrowserProbe::class, 'safe_signal' );
        $method->setAccessible( true );
        self::assertSame( 'sigsys', $method->invoke( null, 31 ) );
        self::assertSame( 'sigtrap', $method->invoke( null, 5 ) );
        self::assertSame( 'sigabrt', $method->invoke( null, 6 ) );
        self::assertNull( $method->invoke( null, 999 ) );
    }

    public function test_safe_failure_tags_only_return_fixed_non_secret_vocabulary(): void {
        $raw = 'GLib assertion qemu_thread_create pthread_create Resource temporarily unavailable ' .
            '/home/customer/private/wp-config.php?token=SECRET';
        $actual = QemuBrowserProbe::safe_failure_tags( $raw );
        self::assertContains( 'glib_assert', $actual );
        self::assertContains( 'qemu_thread', $actual );
        self::assertContains( 'pthread', $actual );
        self::assertContains( 'thread_resource', $actual );
        $serialized = json_encode( $actual );
        self::assertStringNotContainsString( 'SECRET', $serialized );
        self::assertStringNotContainsString( '/home/', $serialized );
        self::assertSame( array(), QemuBrowserProbe::safe_failure_tags(
            'https://private.example/?key=something-sensitive'
        ) );
    }

    public function test_redacted_error_classifier_never_exposes_paths_or_tokens(): void {
        $cases = array(
            array( 'qemu-system-x86_64: Cannot allocate memory /home/private/wp-config.php?token=SECRET', 'address_space_or_memory' ),
            array( 'qemu: Permission denied /home/private/password.txt', 'host_permission_or_seccomp' ),
            array( 'qemu: qemu_thread_create: Resource temporarily unavailable', 'host_thread_creation_unavailable' ),
            array( 'Could not create temporary file /tmp/private-token', 'snapshot_temporary_file_failure' ),
            array( 'No space left on device /home/secret', 'temporary_storage_exhausted' ),
            array( 'qemu-system-x86_64: unknown fatal state /home/secret', 'qemu_other_error' ),
            array( 'qemu-system-x86_64: microvm requires a kernel', 'microvm_kernel_required' ),
            array( '', 'no_output' ),
        );
        foreach ( $cases as $case ) {
            $actual = QemuBrowserProbe::classify_runtime_output( $case[0] );
            self::assertSame( $case[1], $actual );
            self::assertStringNotContainsString( 'SECRET', $actual );
            self::assertStringNotContainsString( '/home/', $actual );
            self::assertStringNotContainsString( '/tmp/', $actual );
        }
        self::assertSame( 'unclassified_output', QemuBrowserProbe::classify_runtime_output( 'https://private.example/?key=secret' ) );
    }
}
