<?php
/**
 * Browser preview studio security and viewport tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace {
	if ( ! function_exists( 'wp_parse_url' ) ) {
		function wp_parse_url( string $url ) {
			return parse_url( $url );
		}
	}
}

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit {
	use CodeLearner\Divi5WooCommerceMCP\Admin\PreviewStudio;
	use PHPUnit\Framework\TestCase;

	final class PreviewStudioTest extends TestCase {
		public function test_selectable_viewports_are_bounded_device_presets(): void {
			self::assertSame(
				array( 1440, 768, 390 ),
				array_column( PreviewStudio::viewports(), 'width' )
			);
		}

		public function test_only_same_site_scheme_host_and_port_can_be_framed(): void {
			$home = 'https://example.test/';
			self::assertTrue( PreviewStudio::is_same_origin_preview( 'https://example.test/?page_id=231&preview=true', $home ) );
			self::assertTrue( PreviewStudio::is_same_origin_preview( 'https://EXAMPLE.test:443/post/?preview=true', $home ) );

			foreach (
				array(
					'https://evil.example/x',
					'http://example.test/?preview=true',
					'https://example.test.evil.invalid/',
					'https://user@example.test/',
					'https://user:pass@example.test/',
					'https://example.test:8443/',
					'https://example.test/#hidden',
					'javascript:alert(1)',
					'not a URL',
					'//example.test/preview',
				) as $unsafe
			) {
				self::assertFalse( PreviewStudio::is_same_origin_preview( $unsafe, $home ), $unsafe );
			}
		}

		public function test_failed_browser_capture_never_auto_substitutes_a_php_diagram(): void {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a trusted repository JS fixture.
			$script = file_get_contents( dirname( __DIR__, 2 ) . '/assets/preview-studio.js' );
			self::assertIsString( $script );
			self::assertStringContainsString( "let lastMode = 'browser';", $script );
			self::assertStringContainsString( "if (browserButton) {", $script );
			self::assertStringContainsString( 'McpPreviewStudio.unavailableHint', $script );
			self::assertStringNotContainsString( "await requestPng('layout',", $script );
			self::assertStringNotContainsString( "captureMode(lastMode);\n\twindow.addEventListener", $script );
		}

		public function test_default_port_is_the_only_implicit_port(): void {
			self::assertTrue( PreviewStudio::is_same_origin_preview( 'http://example.test:80/?preview=true', 'http://example.test/' ) );
			self::assertFalse( PreviewStudio::is_same_origin_preview( 'https://example.test/?preview=true', 'http://example.test/' ) );
		}
	}
}
