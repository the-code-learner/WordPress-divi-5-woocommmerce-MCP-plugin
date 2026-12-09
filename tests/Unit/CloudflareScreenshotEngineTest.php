<?php
/**
 * Optional Cloudflare browser rendering backend tests.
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
	if ( ! function_exists( 'wp_json_encode' ) ) {
		function wp_json_encode( $value ) {
			return json_encode( $value );
		}
	}
}

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit {
	use CodeLearner\Divi5WooCommerceMCP\Divi\CloudflareScreenshotEngine;
	use CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotEngineInterface;
	use PHPUnit\Framework\TestCase;

	final class CloudflareScreenshotEngineTest extends TestCase {
		private function configured( ?callable $transport = null ): CloudflareScreenshotEngine {
			return new CloudflareScreenshotEngine(
				str_repeat( 'a', 32 ),
				str_repeat( 't', 40 ),
				$transport
			);
		}

		public function test_unconfigured_renderer_is_not_reported_as_available(): void {
			self::assertFalse( ( new CloudflareScreenshotEngine( '', '' ) )->is_available() );
			self::assertNull( CloudflareScreenshotEngine::register( null ) );
		}

		public function test_existing_host_renderer_is_never_overridden(): void {
			$existing = new class implements ScreenshotEngineInterface {
				public function id(): string {
					return 'custom';
				}
				public function is_available(): bool {
					return true;
				}
				public function render( array $request ): array {
					return array( 'success' => false );
				}
			};
			self::assertSame( $existing, CloudflareScreenshotEngine::register( $existing ) );
		}

		public function test_external_or_http_preview_urls_are_rejected_without_transport(): void {
			$engine = $this->configured(
				static function () {
					throw new \RuntimeException( 'HTTP must not be called for a rejected URL.' );
				}
			);
			foreach ( array( 'https://evil.example/x', 'http://example.test/x', 'https://user:pass@example.test/x', 'https://example.test/x#fragment' ) as $url ) {
				$result = $engine->render(
					array(
						'url' => $url,
						'width' => 1280,
						'height' => 720,
						'format' => 'png',
					)
				);
				self::assertSame( 'invalid_internal_page_url', $result['error_code'], $url );
			}
		}

		public function test_renders_same_site_signed_preview_with_binary_png_and_no_cache(): void {
			$captured = array();
			$transport = static function ( string $url, array $args ) use ( &$captured ): array {
				$captured = array( 'url' => $url, 'args' => $args );
				return array(
					'response' => array( 'code' => 200 ),
					'body' => "\x89PNG\r\n\x1a\nPNG-TEST",
				);
			};
			$engine = $this->configured( $transport );
			$result = $engine->render(
				array(
					'url' => 'https://example.test/?page_id=221&preview=true&_divi_mcp_ss_sig=opaque',
					'width' => 1280,
					'height' => 720,
					'full_page' => false,
					'format' => 'png',
					'max_bytes' => 1024,
				)
			);

			self::assertTrue( $result['success'] );
			self::assertSame( 'cloudflare-browser-rendering', $result['render_method'] );
			self::assertStringContainsString( 'cacheTTL=0', $captured['url'] );
			self::assertStringContainsString( '/browser-rendering/screenshot', $captured['url'] );
			$data = json_decode( $captured['args']['body'], true );
			self::assertSame( 1280, $data['viewport']['width'] );
			self::assertSame( 720, $data['viewport']['height'] );
			self::assertFalse( $data['screenshotOptions']['fullPage'] );
			self::assertSame( 'binary', $data['screenshotOptions']['encoding'] );
			self::assertSame( 0, $captured['args']['redirection'] );
			self::assertSame( 1025, $captured['args']['limit_response_size'] );
		}

		public function test_provider_rate_limits_do_not_leak_response_body_or_credentials(): void {
			$engine = $this->configured(
				static function (): array {
					return array( 'response' => array( 'code' => 429 ), 'body' => 'possibly sensitive provider response' );
				}
			);
			$result = $engine->render(
				array( 'url' => 'https://example.test/page/', 'width' => 640, 'height' => 360, 'format' => 'jpeg' )
			);
			self::assertFalse( $result['success'] );
			self::assertSame( 'render_provider_rate_limited', $result['error_code'] );
			self::assertStringNotContainsString( 'possibly sensitive', $result['error_message'] );
		}
	}
}
