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

    public function test_executable_memory_statuses_are_privacy_safe_fixed_enums(): void {
        $reflect = new \ReflectionMethod( QemuBrowserProbe::class, 'parse_host_capabilities' );
        $reflect->setAccessible( true );
        $payload = "pthread=ok\n"
            . "mmap_rx4k=ok\n"
            . "mprotect_rx4k=eperm\n"
            . "mprotect_rwx4k=untrusted:/home/private/token=SECRET\n"
            . "memfd_rx4k=enosys\n"
            . "membarrier=ok\n";
        $actual = $reflect->invoke( null, $payload, true, null );
        self::assertTrue( $actual['available'] );
        self::assertSame( 'ok', $actual['mmap_rx4k'] );
        self::assertSame( 'eperm', $actual['mprotect_rx4k'] );
        self::assertSame( 'unknown', $actual['mprotect_rwx4k'] );
        self::assertSame( 'enosys', $actual['memfd_rx4k'] );
        self::assertSame( 'ok', $actual['membarrier'] );
        self::assertStringNotContainsString( 'SECRET', json_encode( $actual ) );
        self::assertStringNotContainsString( '/home/', json_encode( $actual ) );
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

    public function test_assertion_context_is_a_fixed_privacy_safe_enum(): void {
        $reflect = new \ReflectionMethod( QemuBrowserProbe::class, 'classify_assertion_context' );
        $reflect->setAccessible( true );
        $cases = array(
            array( 'GLib-ERROR **: ../glib/gthread-posix.c:142: assertion failed /home/secret/token=SECRET',
                'glib_error', 'glib_thread' ),
            array( 'qemu: ../util/qemu-thread-posix.c:92: assertion mutex->initialized failed',
                'qemu_assertion', 'qemu_thread' ),
            array( 'GLib-CRITICAL **: gmain.c:999 /home/private/wp-config.php',
                'glib_critical', 'glib_main' ),
            array( 'qemu: ../util/sys_membarrier.c:45: assertion failed /tmp/SECRET',
                'qemu_assertion', 'qemu_membarrier' ),
            array( 'untrusted /home/private/password?token=SECRET',
                'unknown', 'unknown' ),
        );
        foreach ( $cases as $case ) {
            $actual = $reflect->invoke( null, $case[0] );
            self::assertSame( $case[1], $actual['domain'] );
            self::assertSame( $case[2], $actual['source_component'] );
            self::assertContains( $actual['source_tree'], array(
                'unknown', 'util', 'softmmu', 'system', 'hw', 'qom', 'io',
                'block', 'accel', 'tcg', 'target', 'chardev', 'monitor',
                'net', 'migration', 'crypto', 'qapi', 'glib', 'slirp',
            ) );
            self::assertContains( $actual['assertion_kind'], array(
                'unknown', 'unreachable', 'failed_invariant', 'glib_fatal',
            ) );
            self::assertStringNotContainsString( 'SECRET', json_encode( $actual ) );
            self::assertStringNotContainsString( '/home/', json_encode( $actual ) );
            self::assertStringNotContainsString( '/tmp/', json_encode( $actual ) );
        }
    }

    public function test_fatal_assertion_tree_and_kind_use_only_fixed_categories(): void {
        $reflect = new \ReflectionMethod( QemuBrowserProbe::class, 'classify_assertion_context' );
        $reflect->setAccessible( true );
        $cases = array(
            array(
                "Bail out!\nERROR:../softmmu/vl.c:23:qemu_init: assertion failed: (SECRET) /home/secret",
                'glib_bail_out', 'softmmu', 'failed_invariant'
            ),
            array(
                "Bail out!\n** ERROR:../qom/object.c:77:object_new: code should not be reached /tmp/SECRET",
                'glib_bail_out', 'qom', 'unreachable'
            ),
            array(
                "GLib-ERROR **: ../glib/gmessages.c:43: fatal diagnostic",
                'glib_error', 'glib', 'glib_fatal'
            ),
            array(
                "Bail out! ERROR:/home/secret/user-data.html:77: SECRET",
                'glib_bail_out', 'unknown', 'unknown'
            ),
        );
        foreach ( $cases as $case ) {
            $actual = $reflect->invoke( null, $case[0] );
            self::assertSame( $case[1], $actual['domain'] );
            self::assertSame( $case[2], $actual['source_tree'] );
            self::assertSame( $case[3], $actual['assertion_kind'] );
            self::assertStringNotContainsString( 'SECRET', json_encode( $actual ) );
            self::assertStringNotContainsString( '/home/', json_encode( $actual ) );
            self::assertStringNotContainsString( '/tmp/', json_encode( $actual ) );
        }
    }

    public function test_accel_assertion_identity_is_allowlisted_and_private(): void {
        $reflect = new \ReflectionMethod( QemuBrowserProbe::class, 'classify_assertion_context' );
        $reflect->setAccessible( true );
        $cases = array(
            array(
                "Bail out!\nERROR:../accel/accel-softmmu.c:82:accel_init_ops_interfaces: assertion failed: (ops != NULL) /home/private/SECRET",
                'accel_softmmu', 'ops_class_missing'
            ),
            array(
                "Bail out!\nERROR:../accel/accel-common.c:84:accel_init_cpu_interfaces: assertion failed: (ac_name != NULL) /tmp/SECRET",
                'accel_common', 'accel_class_name_missing'
            ),
            array(
                "Bail out!\nERROR:../accel/tcg/tcg-accel-ops.c:79:tcg_handle_interrupt: assertion failed: (qemu_mutex_iothread_locked())",
                'tcg_accel_ops', 'iothread_lock_missing'
            ),
            array(
                "Bail out!\nERROR:../accel/tcg/tcg-accel-ops-rr.c:278:rr_cpu_thread_fn: assertion failed: (tcg_enabled())",
                'tcg_accel_ops_rr', 'tcg_state_missing'
            ),
            array(
                "Bail out!\nERROR:/home/private/accel/fake.c:123: SECRET",
                'unknown', 'unknown'
            ),
            array(
                "Bail out!\nERROR:../accel/tcg/another-source.c:10:assertion failed: (SECRET)",
                'unknown', 'unknown'
            ),
        );
        foreach ( $cases as $case ) {
            $actual = $reflect->invoke( null, $case[0] );
            self::assertSame( $case[1], $actual['accel_file'] );
            self::assertSame( $case[2], $actual['accel_invariant'] );
            self::assertStringNotContainsString( 'SECRET', json_encode( $actual ) );
            self::assertStringNotContainsString( '/home/', json_encode( $actual ) );
            self::assertStringNotContainsString( '/tmp/', json_encode( $actual ) );
        }
    }

    public function test_startup_trace_reduces_verbose_qemu_log_to_safe_ordered_groups(): void {
        $reflect = new \ReflectionMethod( QemuBrowserProbe::class, 'classify_startup_trace' );
        $reflect->setAccessible( true );
        $raw = "234@1608130130.441188:memory_region_ops_read cpu 0 token=SECRET /home/private\n"
            . "234@1608130130.441190:tcg_tb_alloc address 0xabcdef\n"
            . "234@1608130130.441195:tcg_tb_alloc address 0xabcdef\n"
            . "234@1608130130.441200:qemu_mutex_lock ptr 0xabcdef\n"
            . "Bail out!\nERROR:../accel/accel-softmmu.c:82: assertion failed: (ops != NULL) SECRET\n";
        $actual = $reflect->invoke( null, $raw, true );
        self::assertSame( 4, $actual['trace_records_captured'] );
        self::assertSame( array( 'memory', 'accel_tcg', 'thread_sync' ), $actual['trace_family_transitions'] );
        self::assertSame( 'thread_sync', $actual['last_trace_family'] );
        self::assertSame( array( 'qemu_trace_events', 'glib_fatal_or_abort', 'assertion_reported' ), $actual['observed_markers'] );
        self::assertTrue( $actual['output_truncated'] );
        self::assertFalse( $actual['trace_option_error'] );
        foreach ( array( 'SECRET', '/home/', '1608130', 'abcdef', 'tcg_tb_alloc' ) as $private ) {
            self::assertStringNotContainsString( $private, json_encode( $actual ) );
        }
        $no_timestamp = $reflect->invoke( null, "memory_region_update size SECRET /tmp/config\n"
            . "qdev_init done SECRET\n"
            . "ordinary stderr line with SECRET", false );
        self::assertSame( 2, $no_timestamp['trace_records_captured'] );
        self::assertSame( array( 'memory', 'machine_cpu' ), $no_timestamp['trace_family_transitions'] );
        self::assertStringNotContainsString( 'SECRET', json_encode( $no_timestamp ) );
        $empty = $reflect->invoke( null, 'Bail out! no tracepoint', false );
        self::assertSame( 0, $empty['trace_records_captured'] );
        self::assertSame( 'none', $empty['last_trace_family'] );
        self::assertSame( array( 'glib_fatal_or_abort' ), $empty['observed_markers'] );
    }


    public function test_qemu_early_exit_signatures_redact_paths_and_tokens(): void {
        $reflect = new \ReflectionMethod( QemuBrowserProbe::class, 'classify_startup_error_signature' );
        $reflect->setAccessible( true );
        $cases = array(
            array( 'qemu-system-x86_64: could not load PC BIOS \'bios-microvm.bin\' /home/SECRET', 'bios_firmware', 'could_not' ),
            array( 'qemu-system-x86_64: failed to load module /home/private/SECRET.so', 'module_loader', 'failed' ),
            array( 'qemu-system-x86_64: Could not create TCG accelerator /tmp/SECRET', 'accelerator', 'could_not' ),
            array( 'qemu-system-x86_64: Unable to initialize CPU /home/private/SECRET', 'cpu', 'unable' ),
            array( 'qemu-system-x86_64: Cannot set up guest memory /tmp/SECRET', 'guest_memory', 'cannot' ),
            array( 'qemu-system-x86_64: failed to load kernel /home/private/SECRET', 'kernel', 'failed' ),
            array( 'qemu-system-x86_64: Invalid machine type /tmp/SECRET', 'machine', 'invalid' ),
            array( 'qemu-system-x86_64: failed to open qcow2 /tmp/SECRET', 'disk', 'failed' ),
        );
        foreach ($cases as $case) {
            $actual = $reflect->invoke( null, $case[0] );
            self::assertSame( 'qemu_prefixed', $actual['format'] );
            self::assertSame( $case[1], $actual['component'] );
            self::assertSame( $case[2], $actual['action'] );
            self::assertSame( 1, $actual['error_records'] );
            self::assertStringNotContainsString( 'SECRET', json_encode( $actual ) );
            self::assertStringNotContainsString( '/home/', json_encode( $actual ) );
            self::assertStringNotContainsString( '/tmp/', json_encode( $actual ) );
        }
        $unknown = $reflect->invoke( null, 'arbitrary private URL https://secret.example/SECRET' );
        self::assertSame( 'other_output', $unknown['format'] );
        self::assertSame( 'unknown', $unknown['component'] );
        self::assertSame( 'unknown', $unknown['action'] );
        self::assertSame( 0, $unknown['error_records'] );
        self::assertStringNotContainsString( 'SECRET', json_encode( $unknown ) );
        $empty = $reflect->invoke( null, '' );
        self::assertSame( 'none', $empty['format'] );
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
