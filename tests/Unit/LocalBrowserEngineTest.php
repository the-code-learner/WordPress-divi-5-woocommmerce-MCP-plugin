<?php
/**
 * Local, bundled Chromium screenshot engine unit tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace {
	if ( ! function_exists( 'home_url' ) ) {
		function home_url( string $path = '/' ): string {
			return 'https://example.test' . $path;
		}
	}
	if ( ! function_exists( 'wp_parse_url' ) ) {
		function wp_parse_url( string $url ) {
			return parse_url( $url );
		}
	}
}

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit {
	use CodeLearner\Divi5WooCommerceMCP\Divi\LocalBrowserEngine;
	use CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotEngineInterface;
	use PHPUnit\Framework\TestCase;

	final class LocalBrowserEngineTest extends TestCase {
		public function test_never_claims_an_uninstalled_browser_is_available(): void {
			$engine = new LocalBrowserEngine( '/missing/chromium-headless-shell' );
			self::assertFalse( $engine->is_available() );
			self::assertSame( 'wordpress-bundled-chromium', $engine->id() );
			$result = $engine->render( array() );
			self::assertFalse( $result['success'] );
			self::assertSame( 'render_engine_unavailable', $result['error_code'] );
		}

		public function test_respects_existing_on_host_engine(): void {
			$custom = new class implements ScreenshotEngineInterface {
				public function id(): string {
					return 'custom-on-host';
				}
				public function is_available(): bool {
					return true;
				}
				public function render( array $request ): array {
					return array( 'success' => false );
				}
			};
			self::assertSame( $custom, LocalBrowserEngine::register( $custom ) );
		}

		public function test_refuses_untrusted_urls_and_unsupported_modes_without_starting_process(): void {
			if ( ! function_exists( 'proc_open' ) || ! is_executable( PHP_BINARY ) ) {
				self::markTestSkipped( 'Local process launch unavailable on this PHPUnit host.' );
			}
			$engine = new LocalBrowserEngine( PHP_BINARY );
			foreach (
				array(
					'https://evil.example/preview',
					'http://example.test/preview',
					'https://example.test.evil.invalid/',
					'https://username@example.test/',
					'https://example.test:8443/',
					'https://example.test/preview#frag',
					'file:///etc/passwd',
				) as $url
			) {
				$out = $engine->render(
					array(
						'url'       => $url,
						'width'     => 390,
						'height'    => 720,
						'full_page' => false,
						'format'    => 'png',
					)
				);
				self::assertSame( 'invalid_internal_page_url', $out['error_code'], $url );
			}
			$full = $engine->render(
				array(
					'url'       => 'https://example.test/',
					'width'     => 390,
					'height'    => 720,
					'full_page' => true,
					'format'    => 'png',
				)
			);
			self::assertSame( 'full_page_not_supported', $full['error_code'] );

			$jpeg = $engine->render(
				array(
					'url'       => 'https://example.test/',
					'width'     => 390,
					'height'    => 720,
					'full_page' => false,
					'format'    => 'jpeg',
				)
			);
			self::assertSame( 'image_format_not_supported', $jpeg['error_code'] );
		}

		public function test_classifies_local_browser_failures_without_raw_stderr_leaks(): void {
			$cases = array(
				array( '[ERROR:sandbox_linux.cc(377)] No usable sandbox!', 'local_sandbox_blocked' ),
				array( 'Failed to move to new namespace: Operation not permitted', 'local_sandbox_blocked' ),
				array( '/tmp/chrome: error while loading shared libraries: libnss3.so: cannot open shared object file', 'local_shared_library_missing' ),
				array( '/lib/libc.so.6: version GLIBC_2.38 not found', 'local_libc_incompatible' ),
				array( 'cannot execute binary file: Exec format error', 'local_binary_incompatible' ),
				array( 'chrome-headless-shell: Permission denied', 'local_execution_denied' ),
				array( 'chrome_crashpad_handler: --database is required', 'local_crashpad_failed' ),
				array( 'pthread_create: Resource temporarily unavailable', 'local_process_limit' ),
			);
			foreach ( $cases as $case ) {
				$output = LocalBrowserEngine::classify_startup_failure( $case[0] );
				self::assertSame( $case[1], $output['code'], $case[0] );
				self::assertStringNotContainsString( $case[0], $output['message'] );
			}
		}

		public function test_local_process_signals_are_classified_with_no_private_data_leaks(): void {
			$expected = array(
				4  => 'local_browser_sigill',
				5  => 'local_browser_sigtrap',
				6  => 'local_browser_sigabrt',
				7  => 'local_browser_sigbus',
				9  => 'local_browser_sigkill',
				11 => 'local_browser_sigsegv',
				31 => 'local_seccomp_blocked',
				15 => 'local_browser_signaled',
			);
			foreach ( $expected as $signal => $code ) {
				$output = LocalBrowserEngine::classify_startup_failure(
					'signed preview https://example.test/?_divi_mcp_ss_sig=secret /home/private/wp-config.php',
					-1,
					$signal
				);
				self::assertSame( $code, $output['code'], 'signal ' . $signal );
				self::assertStringNotContainsString( 'secret', $output['message'] );
				self::assertStringNotContainsString( '/home/private/', $output['message'] );
			}
			self::assertSame( 'local_browser_sigtrap', LocalBrowserEngine::classify_startup_failure( '', 133 )['code'] );
			self::assertSame( 'local_seccomp_blocked', LocalBrowserEngine::classify_startup_failure( '', 159 )['code'] );
			self::assertSame( 'local_browser_failed', LocalBrowserEngine::classify_startup_failure( '', 200, 999 )['code'] );
		}

		public function test_unrecognized_stderr_reports_only_presence_and_safe_exit_code(): void {
			$sensitive = 'Some unknown failure: https://example.test/?_divi_mcp_ss_sig=top-secret /private/wp-config.php';
			$with_data = LocalBrowserEngine::classify_startup_failure( $sensitive, 127 );
			self::assertSame( 'local_browser_failed', $with_data['code'] );
			self::assertStringContainsString( 'exit status 127', $with_data['message'] );
			self::assertStringContainsString( 'stderr: present', $with_data['message'] );
			self::assertStringNotContainsString( 'top-secret', $with_data['message'] );
			self::assertStringNotContainsString( '/private/', $with_data['message'] );

			$empty = LocalBrowserEngine::classify_startup_failure( "\n", null );
			self::assertSame( 'local_browser_failed', $empty['code'] );
			self::assertStringContainsString( 'stderr: empty', $empty['message'] );
			self::assertStringContainsString( 'exit status unavailable', $empty['message'] );
		}

		public function test_specific_linux_errors_override_unknown_exit_status(): void {
			$cases = array(
				array( 'Invalid file descriptor to ICU data received', 'local_icu_initialization_failed' ),
				array( 'BAD SYSTEM CALL', 'local_seccomp_blocked' ),
				array( 'seccomp denied access', 'local_seccomp_blocked' ),
				array( 'Running as root without --no-sandbox is not supported.', 'local_sandbox_blocked' ),
				array( 'FATAL:base/threading error check failed:', 'local_browser_assertion_failed' ),
			);
			foreach ( $cases as $case ) {
				self::assertSame( $case[1], LocalBrowserEngine::classify_startup_failure( $case[0], -1 )['code'] );
			}
		}

		public function test_safe_loader_soname_is_extracted_without_any_signed_preview_data(): void {
			$message = LocalBrowserEngine::missing_library_message(
				'/home/private/chrome-headless-shell: error while loading shared libraries: libnss3.so: cannot open shared object file: No such file or directory'
			);
			self::assertStringContainsString( 'libnss3.so', $message );
			self::assertStringNotContainsString( '/home/private/', $message );
			self::assertStringNotContainsString( 'chrome-headless-shell:', $message );
			self::assertSame(
				'The local Chromium browser could not load a required Linux shared library; bundled dependency compatibility needs inspection.',
				LocalBrowserEngine::missing_library_message(
					'error while loading shared libraries: ../../wp-config.php: cannot open shared object file'
				)
			);
			$token = 'https://example.test/?_divi_mcp_ss_sig=private-token';
			self::assertStringNotContainsString(
				'private-token',
				LocalBrowserEngine::missing_library_message( $token . ' error while loading shared libraries: libgbm.so.1: missing' )
			);
			self::assertStringContainsString(
				'libgbm.so.1',
				LocalBrowserEngine::missing_library_message( 'error while loading shared libraries: libgbm.so.1: missing' )
			);
		}

		public function test_diagnostics_redact_signed_preview_url_and_private_filesystem_path(): void {
			$sensitive = 'https://example.test/?preview=true&_divi_mcp_ss_sig=private-token & /home/customer/wordpress/wp-config.php';
			$output = LocalBrowserEngine::classify_startup_failure( 'Unexpected error ' . $sensitive, 127 );
			self::assertSame( 'local_browser_failed', $output['code'] );
			self::assertStringNotContainsString( '_divi_mcp_ss_sig', $output['message'] );
			self::assertStringNotContainsString( '/home/customer/', $output['message'] );
			self::assertStringContainsString( '127', $output['message'] );
			$unknown = LocalBrowserEngine::classify_startup_failure( 'unknown', -1 );
			self::assertStringNotContainsString( '-1', $unknown['message'] );
		}

		public function test_gnu_loader_trace_classification_is_path_and_secret_free(): void {
			$secret = '/home/hosting/private/wp-config.php?preview_sig=never-leak';
			$events = array(
				"\tcalling init: {$secret}\n"                 => 'shared_library_initialization',
				"\tinitialize program: {$secret}\n"          => 'program_initialization',
				"\ttransferring control: {$secret}\n"         => 'entrypoint_reached',
				"\tunknown local trace line {$secret}\n"     => 'no_loader_milestone',
			);
			foreach ( $events as $trace => $expected ) {
				$result = LocalBrowserEngine::classify_loader_trace( $trace );
				self::assertSame( $expected, $result );
				self::assertStringNotContainsString( 'wp-config', $result );
				self::assertStringNotContainsString( 'preview_sig', $result );
			}
		}

		public function test_private_loader_trace_never_returns_untrusted_library_paths_or_names(): void {
			$private = "  101: calling init: /home/private/wp-config.php?token=keep-hidden\n";
			$details = LocalBrowserEngine::inspect_trusted_loader_trace( $private, true );
			self::assertSame( 'library_init', $details['last_event'] );
			self::assertSame( 'unidentified', $details['last_library'] );
			self::assertSame( 'unknown', $details['library_origin'] );
			self::assertSame( 'not_checked', $details['library_integrity'] );
			self::assertTrue( $details['trace_tail_cropped'] );
			self::assertStringNotContainsString( 'wp-config', (string) json_encode( $details ) );
			self::assertStringNotContainsString( 'token=', (string) json_encode( $details ) );
			$several = LocalBrowserEngine::inspect_trusted_loader_trace(
				"  1: calling init: /wrong/first.so\n  1: calling init: /wrong/second.so\n  1: transferring control: /untrusted/chrome\n",
				false
			);
			self::assertSame( 'handoff', $several['last_event'] );
			self::assertSame( 'unidentified', $several['last_library'] );
			self::assertFalse( $several['trace_tail_cropped'] );
		}

		public function test_diagnostics_do_not_reveal_local_paths_or_credentials(): void {
			$diagnostics = LocalBrowserEngine::diagnostics();
			self::assertTrue( $diagnostics['local_only'] );
			self::assertIsString( $diagnostics['reason'] );
			self::assertContains( $diagnostics['reason'], array( 'php_process_disabled', 'bundled_binary_missing', 'executable_permission_denied', 'ready_for_render_test' ) );
			self::assertArrayHasKey( 'process_allowed', $diagnostics );
			self::assertArrayHasKey( 'binary_bundled', $diagnostics );
			self::assertArrayHasKey( 'binary_runnable', $diagnostics );
			self::assertArrayHasKey( 'portable_libraries', $diagnostics );
			self::assertArrayHasKey( 'private_glibc', $diagnostics );
			self::assertArrayHasKey( 'private_loader', $diagnostics );
			self::assertArrayHasKey( 'loader_runnable', $diagnostics );
			self::assertArrayHasKey( 'interpreter_bound', $diagnostics );
			self::assertArrayNotHasKey( 'browser_path', $diagnostics );
			self::assertArrayNotHasKey( 'api_token', $diagnostics );
			self::assertFalse( $diagnostics['supports_full_page'] );
		}
	}
}
