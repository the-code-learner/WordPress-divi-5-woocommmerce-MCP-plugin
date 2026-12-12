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

    public function test_rcu_assertion_indicators_are_only_safe_booleans(): void {
        $reflect = new \ReflectionMethod( QemuBrowserProbe::class, 'classify_runtime_indicators' );
        $reflect->setAccessible( true );
        $raw = 'qemu: qemu_mutex_lock_impl: assertion mutex->initialized failed; ' .
            'rcu_init smp_mb_global_init membarrier monitor_cur /home/secret/token=SECRET';
        $actual = $reflect->invoke( null, $raw );
        self::assertTrue( $actual['assertion'] );
        self::assertTrue( $actual['membarrier'] );
        self::assertTrue( $actual['rcu'] );
        self::assertTrue( $actual['mutex_uninitialized'] );
        self::assertTrue( $actual['early_monitor'] );
        self::assertStringNotContainsString( 'SECRET', json_encode( $actual ) );
        self::assertStringNotContainsString( '/home/', json_encode( $actual ) );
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
            array( 'GLib-ERROR **: assertion failed', 'glib_or_qemu_assertion' ),
            array( 'qemu-system-x86_64: eventfd failed', 'host_event_loop_syscall_failure' ),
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
