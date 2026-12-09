<?php
/**
 * Pure-PHP structural wireframe PNG renderer tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\PhpWireframePreview;
use CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotRenderer;
use PHPUnit\Framework\TestCase;

final class PhpWireframePreviewTest extends TestCase {
	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function fixture(): array {
		return array(
			array(
				'blockName'   => 'divi/section',
				'innerHTML'   => '',
				'innerBlocks' => array(
					array(
						'blockName'   => 'divi/row',
						'innerHTML'   => '',
						'innerBlocks' => array(
							array(
								'blockName'   => 'divi/column',
								'innerHTML'   => '',
								'innerBlocks' => array(
									array(
										'blockName'   => 'divi/text',
										'innerHTML'   => '<div>Native Divi example</div>',
										'innerBlocks' => array(),
									),
								),
							),
						),
					),
				),
			),
		);
	}

	public function test_produces_valid_png_pixels_without_browser_dom_gd_imagick_or_pdf(): void {
		if ( ! function_exists( 'gzcompress' ) || ! function_exists( 'gzuncompress' ) ) {
			self::markTestSkipped( 'PHP zlib extension not installed.' );
		}
		$result = PhpWireframePreview::diagram( $this->fixture(), 390, 600, 'My private draft' );
		self::assertTrue( $result['success'] );
		self::assertSame( 'image', $result['type'] );
		self::assertSame( 'image/png', $result['mimeType'] );
		self::assertSame( 'structural_wireframe', $result['preview_kind'] );
		self::assertSame( 'schematic_only', $result['visual_fidelity'] );
		self::assertFalse( $result['is_browser_screenshot'] );
		self::assertFalse( $result['css_applied'] );
		self::assertFalse( $result['javascript_executed'] );
		self::assertSame( 0, $result['network_requests'] );
		self::assertSame( 4, $result['node_count_shown'] );
		self::assertSame( 4, $result['node_count_total'] );
		self::assertStringContainsString( 'does NOT reproduce Divi layout', $result['warning'] );

		$png = $result['results'];
		self::assertSame( "\x89PNG\r\n\x1a\n", substr( $png, 0, 8 ) );
		$dimensions = unpack( 'Nwidth/Nheight', substr( $png, 16, 8 ) );
		self::assertSame( 390, $dimensions['width'] );
		self::assertSame( 600, $dimensions['height'] );
		self::assertLessThan( 4194304, strlen( $png ) );

		$pointer    = 8;
		$compressed = '';
		while ( $pointer < strlen( $png ) ) {
			$length  = unpack( 'N', substr( $png, $pointer, 4 ) )[1];
			$type    = substr( $png, $pointer + 4, 4 );
			$payload = substr( $png, $pointer + 8, $length );
			$crc     = substr( $png, $pointer + 8 + $length, 4 );
			self::assertSame( pack( 'H*', hash( 'crc32b', $type . $payload ) ), $crc );
			if ( 'IDAT' === $type ) {
				$compressed .= $payload;
			}
			$pointer += 12 + $length;
		}
		self::assertSame( strlen( $png ), $pointer );
		$raw = gzuncompress( $compressed );
		self::assertIsString( $raw );
		self::assertSame( 600 * ( 1 + 390 * 3 ), strlen( $raw ) );
		self::assertSame( "\x00\x19\x34\x53", substr( $raw, 0, 4 ) );
	}

	public function test_rejects_oversized_canvas_and_bounds_untrusted_block_depth(): void {
		self::assertSame( 'invalid_wireframe_dimensions', PhpWireframePreview::diagram( array(), 4096, 800 )['error_code'] );
		self::assertSame( 'invalid_wireframe_dimensions', PhpWireframePreview::diagram( array(), 390, 9000 )['error_code'] );

		if ( ! function_exists( 'gzcompress' ) ) {
			self::markTestSkipped( 'PHP zlib extension not installed.' );
		}
		$nodes = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$nodes[] = array(
				'blockName'   => 'divi/text',
				'innerHTML'   => str_repeat( 'secret payload', 120 ),
				'innerBlocks' => array(),
			);
		}
		$result = PhpWireframePreview::diagram( $nodes, 240, 320, 'Test' );
		self::assertTrue( $result['success'] );
		self::assertSame( 64, $result['node_count_total'] );
		self::assertLessThan( 10, $result['node_count_shown'] );
	}

	public function test_generic_mcp_wrapper_encodes_png_as_json_safe_base64(): void {
		if ( ! function_exists( 'gzcompress' ) ) {
			self::markTestSkipped( 'PHP zlib extension not installed.' );
		}

		$raw = PhpWireframePreview::diagram( $this->fixture(), 390, 600, 'Native-only test' );
		self::assertTrue( $raw['success'] );

		$transport = PhpWireframePreview::as_json_transport( $raw );
		self::assertSame( 'structural-wireframe', $transport['type'] );
		self::assertSame( 'structural_wireframe', $transport['preview_kind'] );
		self::assertSame( 'base64', $transport['encoding'] );
		self::assertSame( 'base64', $transport['_meta']['encoding'] );
		self::assertSame( 'image/png', $transport['mimeType'] );
		self::assertFalse( $transport['is_browser_screenshot'] );
		self::assertArrayNotHasKey( 'results', $transport );
		self::assertSame( strlen( $raw['results'] ), $transport['image_byte_size'] );
		self::assertSame( $raw['results'], base64_decode( $transport['image_base64'], true ) );

		// Exact shape that the official MCP adapter wraps under its data
		// output: it must survive a strict JSON round-trip without bad UTF-8.
		$wrapped = array(
			'success' => true,
			'data'    => $transport,
		);
		$json = json_encode( $wrapped, JSON_THROW_ON_ERROR );
		self::assertIsString( $json );
		$decoded = json_decode( $json, true );
		self::assertSame( $transport, $decoded['data'] );
	}

	public function test_generic_mcp_wrapper_preserves_failure_without_binary_payload(): void {
		$error = array(
			'success'    => false,
			'error_code' => 'php_zlib_unavailable',
		);
		self::assertSame( $error, PhpWireframePreview::as_json_transport( $error ) );
	}

	public function test_php_diagram_never_implements_the_real_screenshot_contract(): void {
		self::assertFalse( is_subclass_of( PhpWireframePreview::class, \CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotEngineInterface::class ) );
		$screenshot = new \ReflectionClass( ScreenshotRenderer::class );
		// ScreenshotRenderer never calls or silently substitutes the wireframe.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads local trusted PHP for isolation regression only.
		$source = file_get_contents( $screenshot->getFileName() );
		self::assertStringNotContainsString( 'PhpWireframePreview', $source );
	}
}
