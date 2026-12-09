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

		public function test_diagnostics_do_not_reveal_local_paths_or_credentials(): void {
			$diagnostics = LocalBrowserEngine::diagnostics();
			self::assertTrue( $diagnostics['local_only'] );
			self::assertIsString( $diagnostics['reason'] );
			self::assertContains( $diagnostics['reason'], array( 'php_process_disabled', 'bundled_binary_missing', 'executable_permission_denied', 'ready_for_render_test' ) );
			self::assertArrayHasKey( 'process_allowed', $diagnostics );
			self::assertArrayHasKey( 'binary_bundled', $diagnostics );
			self::assertArrayHasKey( 'binary_runnable', $diagnostics );
			self::assertArrayNotHasKey( 'browser_path', $diagnostics );
			self::assertArrayNotHasKey( 'api_token', $diagnostics );
			self::assertFalse( $diagnostics['supports_full_page'] );
		}
	}
}
