<?php
/**
 * Local browser preflight probe tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\LocalBrowserProbe;
use PHPUnit\Framework\TestCase;

final class LocalBrowserProbeTest extends TestCase {
	public function test_probe_has_no_user_controlled_arguments(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'run' );
		self::assertTrue( $probe->isPublic() );
		self::assertTrue( $probe->isStatic() );
		self::assertSame( 0, $probe->getNumberOfParameters() );
	}

	public function test_privacy_safe_stage_response_never_discloses_stderr_or_paths(): void {
		$formatter = new \ReflectionMethod( LocalBrowserProbe::class, 'public_result' );
		$formatter->setAccessible( true );
		$failure = $formatter->invoke(
			null,
			array(
				'success'        => false,
				'error_code'     => 'local_browser_sigtrap',
				'stderr_present' => true,
				'private_stderr' => 'https://example.test/?secret=never-expose /home/private/wp-config.php',
			)
		);
		self::assertSame(
			array(
				'status'         => 'failed',
				'error_code'     => 'local_browser_sigtrap',
				'stderr_present' => true,
			),
			$failure
		);
		self::assertArrayNotHasKey( 'private_stderr', $failure );
		self::assertArrayNotHasKey( 'url', $failure );
		self::assertArrayNotHasKey( 'path', $failure );

		$skipped = $formatter->invoke(
			null,
			array(
				'success'    => false,
				'error_code' => 'probe_not_run',
			)
		);
		self::assertSame( 'not_run', $skipped['status'] );
	}

	public function test_loader_trace_only_reports_a_fixed_milestone_enum(): void {
		$formatter = new \ReflectionMethod( LocalBrowserProbe::class, 'public_result' );
		$formatter->setAccessible( true );
		$public = $formatter->invoke(
			null,
			array(
				'success'        => false,
				'error_code'     => 'local_browser_sigtrap',
				'stderr_present' => true,
				'loader_stage'   => 'entrypoint_reached',
				'private_stderr' => 'https://private.example/?token=do-not-expose',
			)
		);
		self::assertSame( 'entrypoint_reached', $public['loader_stage'] );
		self::assertArrayNotHasKey( 'private_stderr', $public );
		self::assertStringNotContainsString( 'https://', (string) json_encode( $public ) );
		$unexpected = $formatter->invoke(
			null,
			array(
				'success'      => false,
				'error_code'   => 'local_browser_sigtrap',
				'loader_stage' => '/var/wp-content/uploads/private-url',
			)
		);
		self::assertSame( 'no_loader_milestone', $unexpected['loader_stage'] );
	}

	public function test_loader_library_name_is_bounded_and_other_trace_fields_are_whitelisted(): void {
		$method = new \ReflectionMethod( LocalBrowserProbe::class, 'public_result' );
		$method->setAccessible( true );
		$result = $method->invoke(
			null,
			array(
				'success'        => false,
				'error_code'     => 'local_browser_sigtrap',
				'loader_details' => array(
					'last_event'         => 'library_init',
					'last_library'       => '/home/private/wp-config.php?secret=1',
					'library_origin'     => 'some path',
					'library_integrity'  => 'undefined',
					'trace_tail_cropped' => true,
					'private_stderr'     => 'https://secret.example/?token=foo',
				),
			)
		);
		self::assertSame(
			array(
				'last_event'         => 'library_init',
				'last_library'       => 'unidentified',
				'library_origin'     => 'unknown',
				'library_integrity'  => 'not_checked',
				'trace_tail_cropped' => true,
			),
			$result['loader_details']
		);
		self::assertStringNotContainsString( '/home/', (string) json_encode( $result ) );
		self::assertStringNotContainsString( 'https://', (string) json_encode( $result ) );
	}

	public function test_kernel_indicators_are_only_safe_enums_and_not_raw_procfs_data(): void {
		$parser = new \ReflectionMethod( LocalBrowserProbe::class, 'parse_proc_status' );
		$parser->setAccessible( true );
		$parsed = $parser->invoke( null, "Name:\tphp-fpm\nNoNewPrivs:\t1\nSeccomp:\t2\nSecret:\tsecret-token\n" );
		self::assertSame(
			array(
				'seccomp'      => 2,
				'no_new_privs' => true,
			),
			$parsed
		);
		self::assertSame(
			array(
				'seccomp'      => null,
				'no_new_privs' => null,
			),
			$parser->invoke( null, "Seccomp:\t99\nNoNewPrivs:\tsecret-token\n" )
		);
		$indicators = LocalBrowserProbe::hosting_constraints();
		self::assertSame(
			array(
				'php_process_functions',
				'php_scratch_writable',
				'php_seccomp_mode',
				'php_no_new_privs',
				'kernel_userns_enabled',
				'interpretation',
			),
			array_keys( $indicators )
		);
		self::assertTrue( is_null( $indicators['php_seccomp_mode'] ) || in_array( $indicators['php_seccomp_mode'], array( 0, 1, 2 ), true ) );
		self::assertTrue( is_null( $indicators['php_no_new_privs'] ) || is_bool( $indicators['php_no_new_privs'] ) );
		self::assertTrue( is_null( $indicators['kernel_userns_enabled'] ) || is_bool( $indicators['kernel_userns_enabled'] ) );
		self::assertStringNotContainsString( '/proc/', json_encode( $indicators ) );
	}

	/**
	 * A modified diagnostic helper must never be executed or reveal paths.
	 */
	public function test_isolated_library_diagnostics_refuse_missing_or_tampered_helper(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'isolated_dlopen_probes' );
		$probe->setAccessible( true );
		$dir = sys_get_temp_dir() . '/mcp-loader-unit-' . bin2hex( random_bytes( 8 ) );
		self::assertTrue( mkdir( $dir, 0700 ) );
		$helper   = $dir . '/mcp-loader-dlopen-probe';
		$manifest = $dir . '/manifest.json';
		try {
			$missing = $probe->invoke( null, $dir, '/not-a-loader', $dir, array() );
			self::assertSame( 'not_available', $missing['helper_integrity'] );
			self::assertSame( 'not_run', $missing['gpg_error']['status'] );

			$bytes = str_repeat( 'x', 8192 );
			file_put_contents( $helper, $bytes );
			file_put_contents(
				$manifest,
				json_encode(
					array(
						'diagnostic_probe' => array(
							'name'   => 'mcp-loader-dlopen-probe',
							'bytes'  => strlen( $bytes ),
							'sha256' => str_repeat( '0', 64 ),
						),
						'libraries'        => array(),
					)
				)
			);
			$tampered = $probe->invoke( null, $dir, '/not-a-loader', $dir, array() );
			self::assertSame( 'mismatch', $tampered['helper_integrity'] );
			self::assertSame( 'not_run', $tampered['gpg_error']['status'] );
			self::assertSame( 'not_run', $tampered['gcrypt']['status'] );
			self::assertSame( 'not_run', $tampered['glib']['status'] );
			self::assertStringNotContainsString( $dir, (string) json_encode( $tampered ) );
		} finally {
			if ( is_file( $manifest ) ) {
				unlink( $manifest );
			}
			if ( is_file( $helper ) ) {
				unlink( $helper );
			}
			rmdir( $dir );
		}
	}

	/**
	 * Static linkage is an allowlisted build-time graph, never a stack trace.
	 */
	public function test_static_elf_linkage_is_bounded_and_never_leaks_paths(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'public_linkage' );
		$probe->setAccessible( true );
		$manifest = array(
			'libraries'          => array(
				'libgpg-error.so.0' => array(),
				'libgcrypt.so.20'   => array(),
				'libnss3.so'        => array(),
			),
			'diagnostic_linkage' => array(
				'format'                => 'elf-dt-needed-v1',
				'target'                => 'libgpg-error.so.0',
				'direct_requesters'     => array( 'libgcrypt.so.20', '/private/wp-config.php', 'https://token.example' ),
				'chromium_static_chain' => array( 'chrome-headless-shell', 'libgcrypt.so.20', 'libgpg-error.so.0' ),
			),
		);
		$result = $probe->invoke( null, $manifest );
		self::assertSame( 'elf_dt_needed', $result['source'] );
		self::assertSame( array( 'libgcrypt.so.20' ), $result['direct_requesters'] );
		self::assertSame(
			array( 'chrome-headless-shell', 'libgcrypt.so.20', 'libgpg-error.so.0' ),
			$result['chromium_static_chain']
		);
		self::assertStringNotContainsString( '/private/', (string) json_encode( $result ) );
		self::assertStringNotContainsString( 'https://', (string) json_encode( $result ) );

		$manifest['diagnostic_linkage']['chromium_static_chain'] = array( 'libnss3.so', 'libgpg-error.so.0' );
		$wrong = $probe->invoke( null, $manifest );
		self::assertSame( array(), $wrong['chromium_static_chain'] );
		$manifest['diagnostic_linkage']['target'] = 'another-library.so';
		$invalid = $probe->invoke( null, $manifest );
		self::assertSame( 'not_available', $invalid['source'] );
	}

	/**
	 * The tracer can expose only a trusted ELF file offset, no absolute RIP.
	 */
	public function test_sigtrap_offset_filters_host_paths_and_unverified_elf_images(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'public_sigtrap_offset' );
		$probe->setAccessible( true );
		$manifest = array(
			'libraries' => array(
				'libgpg-error.so.0' => array( 'sha256' => str_repeat( 'a', 64 ) ),
			),
		);
		$dir = '/not-a-real-verified-bundle';
		$denied = $probe->invoke( null, 'MCPTRAP1 ptrace_denied', $manifest, $dir );
		self::assertSame( 'ptrace_denied', $denied['status'] );

		$unknown = $probe->invoke( null, 'MCPTRAP1 trap unknown unknown 128 1', $manifest, $dir );
		self::assertSame( 'captured_unmapped', $unknown['status'] );
		self::assertSame( 128, $unknown['signal_code'] );
		self::assertTrue( $unknown['int3_adjusted'] );
		self::assertArrayNotHasKey( 'file_offset', $unknown );

		$browser = $probe->invoke( null, 'MCPTRAP1 trap chrome-headless-shell 112d 128 1', $manifest, $dir );
		self::assertSame( 'captured', $browser['status'] );
		self::assertSame( 'chrome-headless-shell', $browser['module'] );
		self::assertSame( '0x112d', $browser['file_offset'] );
		self::assertSame( 'runtime_binary', $browser['module_integrity'] );

		$unverified = $probe->invoke( null, 'MCPTRAP1 trap libgpg-error.so.0 123 128 0', $manifest, $dir );
		self::assertSame( 'captured_unmapped', $unverified['status'] );
		self::assertArrayNotHasKey( 'file_offset', $unverified );

		$private = $probe->invoke( null, 'MCPTRAP1 trap /home/private/wp-config.php 112d 128 1', $manifest, $dir );
		self::assertSame( 'invalid_output', $private['status'] );
		self::assertStringNotContainsString( '/home/', (string) json_encode( $private ) );
		$url = $probe->invoke( null, 'MCPTRAP1 trap https://secret.example 112d 128 1', $manifest, $dir );
		self::assertSame( 'invalid_output', $url['status'] );
		self::assertStringNotContainsString( 'https://', (string) json_encode( $url ) );
	}

	/**
	 * GNU ld.so audit output never leaks raw stderr, host paths or addresses.
	 */
	public function test_audit_sigtrap_emits_only_manifest_verified_elf_virtual_address(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'public_audit_trap' );
		$probe->setAccessible( true );
		$dir = sys_get_temp_dir() . '/mcp-audit-unit-' . bin2hex( random_bytes( 8 ) );
		self::assertTrue( mkdir( $dir, 0700 ) );
		$module = $dir . '/libgpg-error.so.0';
		try {
			$bytes = 'bounded-trusted-elf-test-file';
			file_put_contents( $module, $bytes );
			$manifest = array(
				'libraries' => array(
					'libgpg-error.so.0' => array( 'sha256' => hash( 'sha256', $bytes ) ),
				),
			);
			$private = "private path /home/secret/wp-config.php\nMCPAUDIT1 trap libgpg-error.so.0 10fe\n";
			$result = $probe->invoke( null, $private, $manifest, $dir );
			self::assertSame( 'captured', $result['status'] );
			self::assertSame( 'libgpg-error.so.0', $result['module'] );
			self::assertSame( '0x10fe', $result['posttrap_elf_vma'] );
			self::assertSame( 'verified', $result['module_integrity'] );
			self::assertStringNotContainsString( '/home/', (string) json_encode( $result ) );

			$outside = $probe->invoke( null, "MCPAUDIT1 trap /home/secret/wp-config.php 10fe\n", $manifest, $dir );
			self::assertSame( 'not_captured', $outside['status'] );
			$unknown = $probe->invoke( null, "MCPAUDIT1 trap libunknown.so.1 2000\n", $manifest, $dir );
			self::assertSame( 'captured_unmapped', $unknown['status'] );
			self::assertArrayNotHasKey( 'posttrap_elf_vma', $unknown );

			file_put_contents( $module, 'tampered-content' );
			$tampered = $probe->invoke( null, "MCPAUDIT1 trap libgpg-error.so.0 10fe\n", $manifest, $dir );
			self::assertSame( 'captured_unmapped', $tampered['status'] );
			self::assertSame( 'mismatch', $tampered['module_integrity'] );
		} finally {
			if ( is_file( $module ) ) {
				unlink( $module );
			}
			rmdir( $dir );
		}
	}

	/**
	 * Version 2 audit marker classifies a trap without leaking unverified RIP.
	 */
	public function test_audit_v2_reports_only_safe_signal_and_mapping_coverage(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'public_audit_trap' );
		$probe->setAccessible( true );
		$manifest = array(
			'libraries' => array(
				'libgpg-error.so.0' => array( 'sha256' => str_repeat( '0', 64 ) ),
			),
		);
		$dir = '/not-a-real-verified-bundle';
		$marker = "ignored /private/wp-config.php\nMCPAUDIT2 trap unknown 0 kernel 3 libgpg-error.so.0\n";
		$result = $probe->invoke( null, $marker, $manifest, $dir );
		self::assertSame( 'captured_unmapped', $result['status'] );
		self::assertSame( 'kernel', $result['signal_kind'] );
		self::assertSame( 3, $result['registered_elves'] );
		self::assertSame( 'no_tracked_elf_match', $result['capture_source'] );
		self::assertSame( 'libgpg-error.so.0', $result['last_registered_elf'] );
		self::assertArrayNotHasKey( 'module', $result );
		self::assertArrayNotHasKey( 'posttrap_elf_vma', $result );
		self::assertStringNotContainsString( '/private/', (string) json_encode( $result ) );

		$unverified = $probe->invoke(
			null,
			"MCPAUDIT2 trap libbad.so.1 12 breakpoint f libbad.so.1\n",
			$manifest,
			$dir
		);
		self::assertSame( 'mapped_unverified', $unverified['capture_source'] );
		self::assertSame( 'breakpoint', $unverified['signal_kind'] );
		self::assertSame( 15, $unverified['registered_elves'] );
		self::assertArrayNotHasKey( 'last_registered_elf', $unverified );
		self::assertArrayNotHasKey( 'posttrap_elf_vma', $unverified );
	}

	/**
	 * Version 4 captures all nearby milestones without exposing raw traces.
	 */
	public function test_audit_v4_timeline_and_signal_time_maps_are_bounded_and_private(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'public_audit_trap' );
		$probe->setAccessible( true );
		$timeline = new \ReflectionMethod( LocalBrowserProbe::class, 'public_audit_timeline' );
		$timeline->setAccessible( true );
		$manifest = array(
			'libraries' => array(
				'libgpg-error.so.0' => array( 'sha256' => str_repeat( 'a', 64 ) ),
				'ld-linux-x86-64.so.2' => array( 'sha256' => str_repeat( 'b', 64 ) ),
			),
		);
		$log = "private path /home/account/wp-config.php\n"
			. "MCPSTEP4 1 handler installed\n"
			. "MCPSTEP4 2 objopen libgpg-error.so.0\n"
			. "MCPSTEP4 3 objopen libprivate-secret.so.9\n"
			. "MCPSTEP4 4 activity consistent\n"
			. "MCPFAULT4 trap unknown 0 kernel 37 libgpg-error.so.0 loader ld-linux-x86-64.so.2 1ad before_preinit\n";

		$parsed = $probe->invoke( null, $log, $manifest, '/not-the-release-dir' );
		self::assertSame( 'captured_unmapped', $parsed['status'] );
		self::assertSame( 'kernel', $parsed['signal_kind'] );
		self::assertSame( 55, $parsed['registered_elves'] );
		self::assertSame( 'before_program_preinit', $parsed['loader_milestone'] );
		self::assertSame( 'loader', $parsed['fault_map_type'] );
		self::assertSame( 'not_verified', $parsed['fault_map_status'] );
		self::assertArrayNotHasKey( 'fault_map_file_offset', $parsed );
		self::assertArrayNotHasKey( 'module', $parsed );
		self::assertStringNotContainsString( '/home/', (string) json_encode( $parsed ) );

		$events = $timeline->invoke( null, $log, $manifest );
		self::assertCount( 4, $events['events'] );
		self::assertSame( 'libgpg-error.so.0', $events['events'][1]['image'] );
		self::assertSame( 'unverified', $events['events'][2]['image'] );
		self::assertSame( 4, $events['events'][3]['serial'] );
		self::assertFalse( $events['events_capped'] );
		self::assertStringNotContainsString( 'secret', (string) json_encode( $events ) );

		$many = '';
		for ( $i = 0; $i < 29; ++$i ) {
			$many .= sprintf( "MCPSTEP4 %x activity add\n", $i );
		}
		$capped = $timeline->invoke( null, $many, $manifest );
		self::assertCount( 24, $capped['events'] );
		self::assertTrue( $capped['events_capped'] );
		self::assertSame( 5, $capped['events'][0]['serial'] );

		$main = $probe->invoke(
			null,
			"MCPFAULT4 trap unknown 0 breakpoint 2 none file chrome-headless-shell 112 preinit\n",
			$manifest,
			'/not-the-release-dir'
		);
		self::assertSame( 'program_preinit_reached', $main['loader_milestone'] );
		self::assertSame( 'file', $main['fault_map_type'] );
		self::assertArrayNotHasKey( 'fault_map_module', $main );
	}


	/**
	 * Correlate the fixed audited main-PIE image with the actual browser
	 * basename in /proc maps. Bare names may never leak instruction offsets.
	 */
	public function test_audit_main_executable_requires_two_independent_mapping_indicators(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'public_audit_trap' );
		$probe->setAccessible( true );
		$timeline = new \ReflectionMethod( LocalBrowserProbe::class, 'public_audit_timeline' );
		$timeline->setAccessible( true );
		$manifest = array(
			'libraries' => array(
				'libgpg-error.so.0' => array( 'sha256' => str_repeat( 'a', 64 ) ),
			),
		);
		$good = "private /home/secret/wp-config.php\n"
			. "MCPSTEP4 1 objopen main-program\n"
			. "MCPFAULT4 trap main-program 45ab kernel 36 libgpg-error.so.0 browser chrome-headless-shell 2aae before_preinit\n";
		$found = $probe->invoke( null, $good, $manifest, '/no-runtime-bundle' );
		self::assertSame( 'captured_main_candidate', $found['status'] );
		self::assertSame( 'main_program_elf', $found['capture_source'] );
		self::assertSame( 'chrome-headless-shell', $found['module'] );
		self::assertSame( '0x45ab', $found['posttrap_elf_vma'] );
		self::assertSame( '0x2aae', $found['fault_map_file_offset'] );
		self::assertSame( 'loader_runtime_identity_not_hash', $found['module_integrity'] );
		self::assertSame( 'main_link_map_and_browser_map_agree', $found['fault_map_status'] );
		self::assertStringNotContainsString( '/home/', (string) json_encode( $found ) );
		$events = $timeline->invoke( null, $good, $manifest );
		self::assertSame( 'main-program', $events['events'][0]['image'] );

		// If /proc maps points anywhere else, no executable VMA is shared.
		$unexpected = $probe->invoke(
			null,
			"MCPFAULT4 trap main-program 45ab kernel 36 none file other-executable 2aae before_preinit\n",
			$manifest,
			'/no-runtime-bundle'
		);
		self::assertSame( 'captured_unmapped', $unexpected['status'] );
		self::assertSame( 'main_link_map_candidate', $unexpected['capture_source'] );
		self::assertArrayNotHasKey( 'posttrap_elf_vma', $unexpected );
		self::assertArrayNotHasKey( 'fault_map_file_offset', $unexpected );

		$bare = $probe->invoke(
			null,
			"MCPFAULT4 trap unknown 0 kernel 36 none browser chrome-headless-shell 2aae before_preinit\n",
			$manifest,
			'/no-runtime-bundle'
		);
		self::assertSame( 'browser_basename_only', $bare['fault_map_status'] );
		self::assertArrayNotHasKey( 'posttrap_elf_vma', $bare );
		self::assertArrayNotHasKey( 'fault_map_file_offset', $bare );
	}


	/**
	 * Address-space diagnostics must not reveal raw rlimits, paths or errno.
	 */
	public function test_address_space_probe_returns_only_allowlisted_limit_buckets_and_mmap_states(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'public_address_space_probe' );
		$probe->setAccessible( true );
		$good = $probe->invoke(
			null,
			'MCPMEM1 as 16g_to_32g data unlimited r32 enomem r16 ok r256 ok rhard unlimited'
		);
		self::assertSame( 'completed', $good['status'] );
		self::assertSame( '16g_to_32g', $good['rlimit_as_bucket'] );
		self::assertSame( 'unlimited', $good['rlimit_as_hard_bucket'] );
		self::assertSame( 'unlimited', $good['rlimit_data_bucket'] );
		self::assertSame( 'enomem', $good['reserve_32g'] );
		self::assertSame( 'ok', $good['reserve_16g'] );
		self::assertSame( 'ok', $good['reserve_256m'] );
		self::assertSame( 'mmap_prot_none_immediate_munmap', $good['method'] );
		// Fine-grained host virtual-address budgets distinguish 2/4/8GiB
		// without exposing the exact RLIMIT_AS value or the host's address.
		foreach ( array(
			'under_256m',
			'256m_to_512m',
			'512m_to_1g',
			'1g_to_2g',
			'2g_to_4g',
			'4g_to_8g',
			'8g_to_16g',
		) as $bucket ) {
			$synthetic = 'MCPMEM1 as ' . $bucket
				. ' data unlimited r32 enomem r16 enomem r256 ok rhard ' . $bucket;
			$parsed = $probe->invoke( null, $synthetic );
			self::assertSame( 'completed', $parsed['status'] );
			self::assertSame( $bucket, $parsed['rlimit_as_bucket'] );
			self::assertSame( $bucket, $parsed['rlimit_as_hard_bucket'] );
			self::assertArrayNotHasKey( 'raw_rlimit', $parsed );
		}
		// Backward compatibility with previously packaged beta107 helpers.
		$legacy = $probe->invoke(
			null,
			'MCPMEM1 as 256m_to_8g data unlimited r32 enomem r16 enomem r256 ok rhard 256m_to_8g'
		);
		self::assertSame( '256m_to_8g', $legacy['rlimit_as_bucket'] );

		self::assertArrayNotHasKey( 'stdout', $good );
		self::assertArrayNotHasKey( 'stderr', $good );

		foreach ( array(
			'MCPMEM1 as 4294967296 data unlimited r32 ok r16 ok r256 ok',
			'MCPMEM1 as unlimited data unlimited r32 ok r16 ok r256 ok /home/secret',
			'MCPMEM1 as unlimited data unlimited r32 ok r16 ok r256 0x7ffdfd',
			'MCPMEM1 as unlimited data unlimited r32 ok r16 ok r256 ok' . "\n" . 'LD_DEBUG=libs',
		) as $invalid ) {
			$parsed = $probe->invoke( null, $invalid );
			self::assertSame( array( 'status' => 'invalid_output' ), $parsed );
		}
	}

	public function test_probe_reports_missing_browser_without_exposing_private_details(): void {
		$result = LocalBrowserProbe::run();
		// In the unit-test checkout there is no binary release asset yet.
		// Running this test on a machine with a real bundled release is also
		// valid, so do not insist that local Chromium is absent.
		self::assertArrayHasKey( 'success', $result );
		self::assertTrue( $result['local_only'] );
		self::assertArrayHasKey( 'error_code', $result );
		self::assertIsArray( $result['version_probe'] ?? array() );
		if ( ! $result['success'] ) {
			self::assertIsString( $result['error_code'] );
			self::assertStringNotContainsString( 'https://', (string) $result['error_code'] );
			self::assertStringNotContainsString( '/home/', (string) $result['error_code'] );
		}
		self::assertArrayNotHasKey( 'stdout', $result );
		self::assertArrayNotHasKey( 'stderr', $result );
		self::assertArrayNotHasKey( 'url', $result );
		self::assertArrayNotHasKey( 'binary', $result );
	}

	/**
	 * Parsed mmap output must expose only bounded enum events, never stderr.
	 */
	public function test_mmap_interposition_parser_discloses_only_bounded_enums(): void {
		$parser = new \ReflectionMethod( LocalBrowserProbe::class, 'public_mmap_trace' );
		$parser->setAccessible( true );
		$raw = "MCPMMAP1 mmap64 exact32g enomem\nMCPMMAP1 ready\n"
			. "MCPMMAP1 mmap exact256m ok\n"
			. "MCPMMAP1 mmap /home/private/wp-config.php 0x1234\n";
		$out = $parser->invoke( null, $raw );
		self::assertSame( 'captured', $out['status'] );
		self::assertSame( 2, $out['intercepted_count'] );
		self::assertSame( 'mmap64', $out['events'][0]['call'] );
		self::assertSame( 'exact32g', $out['events'][0]['size'] );
		self::assertSame( 'enomem', $out['events'][0]['outcome'] );
		self::assertSame( 'exported_libc_symbols_only', $out['limitation'] );
		self::assertStringNotContainsString( '/home/', json_encode( $out ) );
		self::assertStringNotContainsString( '0x1234', json_encode( $out ) );
		self::assertSame( 'no_calls_observed', $parser->invoke( null, "MCPMMAP1 ready\n" )['status'] );
		self::assertSame( 'hook_not_loaded', $parser->invoke( null, "raw exception https://secrets.invalid\n" )['status'] );
	}

}
