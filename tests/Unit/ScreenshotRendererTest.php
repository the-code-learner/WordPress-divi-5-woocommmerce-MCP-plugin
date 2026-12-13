<?php
/**
 * Screenshot renderer unit tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace {
	if ( ! function_exists( 'wp_parse_url' ) ) {
		/**
		 * Minimal WordPress URL parser stub for isolated unit tests.
		 *
		 * @return array<string, mixed>|false
		 */
		function wp_parse_url( string $url ) {
			return parse_url( $url );
		}
	}
}

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit {
	use CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotRenderer;
	use PHPUnit\Framework\TestCase;
	use ReflectionMethod;

	final class ScreenshotRendererTest extends TestCase {
		public function test_reads_png_dimensions_without_rendering_or_reconstructing_layout(): void {
			$png = "\x89PNG\r\n\x1a\n"
				. pack( 'N', 13 )
				. 'IHDR'
				. pack( 'N', 390 )
				. pack( 'N', 4872 )
				. "\x08\x06\x00\x00\x00";

			$method = new ReflectionMethod( ScreenshotRenderer::class, 'image_info' );
			$method->setAccessible( true );
			$result = $method->invoke( null, $png );

			self::assertIsArray( $result );
			self::assertSame( 'png', $result['format'] );
			self::assertSame( 'image/png', $result['mime_type'] );
			self::assertSame( 390, $result['width'] );
			self::assertSame( 4872, $result['height'] );
		}

		public function test_real_png_image_payload_is_json_safe_and_roundtrips_exact_bytes(): void {
			// These deliberately non-UTF-8 bytes made the previous raw-MCP
			// screenshot response impossible to encode using wp_json_encode().
			$png = "\x89PNG\r\n\x1a\n" . "\xff\xfe\x00\x80" . str_repeat( "\xab", 64 );
			$metadata = array(
				'success' => true,
				'post_id' => 231,
				'width' => 390,
				'height' => 360,
				'error_code' => null,
				'error_message' => null,
			);
			$method = new ReflectionMethod( ScreenshotRenderer::class, 'mcp_image_payload' );
			$method->setAccessible( true );
			$result = $method->invoke( null, $png, 'image/png', $metadata );

			self::assertSame( true, $result['success'] );
			self::assertSame( 'image', $result['type'] );
			self::assertSame( 'base64', $result['encoding'] );
			self::assertSame( 'image/png', $result['mimeType'] );
			self::assertSame( strlen( $png ), $result['image_byte_size'] );
			self::assertSame( $png, base64_decode( $result['image_base64'], true ) );
			self::assertArrayNotHasKey( 'results', $result );
			self::assertArrayNotHasKey( 'image_data', $result );
			$json = json_encode( $result, JSON_THROW_ON_ERROR );
			self::assertIsString( $json );
			self::assertStringContainsString( '"image_base64":', $json );
			self::assertSame( 'image', json_decode( $json, true, 512, JSON_THROW_ON_ERROR )['type'] );
		}

		public function test_rejects_non_image_renderer_output(): void {
			$method = new ReflectionMethod( ScreenshotRenderer::class, 'image_info' );
			$method->setAccessible( true );

			self::assertNull( $method->invoke( null, '<html>not an image</html>' ) );
		}

		public function test_signed_preview_target_excludes_authentication_parameters(): void {
			$method = new ReflectionMethod( ScreenshotRenderer::class, 'canonical_target' );
			$method->setAccessible( true );
			$target = $method->invoke(
				null,
				'https://example.test/page/?preview=true&foo=bar&_divi_mcp_ss_sig=abc&_divi_mcp_ss_exp=123&_divi_mcp_ss_target=def&_divi_mcp_ss_user=7&_divi_mcp_ss_post=85&_divi_mcp_screenshot=1'
			);

			self::assertSame( '/page/?foo=bar&preview=true', $target );
		}
	}
}
