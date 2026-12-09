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

	/**
	 * Native Divi blocks contain responsive attributes, not CSS strings.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function native_layout_fixture(): array {
		return array(
			array(
				'blockName'   => 'divi/placeholder',
				'innerBlocks' => array(
					array(
						'blockName'   => 'divi/section',
						'attrs'       => array(
							'module' => array(
								'decoration' => array(
									'background' => array( 'desktop' => array( 'value' => array( 'color' => '#D30000' ) ) ),
								),
							),
						),
						'innerBlocks' => array(
							array(
								'blockName' => 'divi/row',
								'attrs' => array(
									'module' => array(
										'decoration' => array(
											'sizing' => array( 'desktop' => array( 'value' => array( 'width' => '88%' ) ) ),
										),
									),
								),
								'innerBlocks' => array(
									array(
										'blockName' => 'divi/column',
										'innerBlocks' => array(
											array(
												'blockName' => 'divi/text',
												'attrs' => array(
													'module' => array(
														'meta' => array( 'adminLabel' => array( 'desktop' => array( 'value' => 'Hero headline' ) ) ),
													),
													'content' => array(
														'innerContent' => array( 'desktop' => array( 'value' => 'BRANDS THAT KISS' ) ),
														'decoration' => array(
															'bodyFont' => array(
																'body' => array(
																	'font' => array(
																		'desktop' => array( 'value' => array( 'color' => '#FFFFFF', 'size' => '48px' ) ),
																		'phone' => array( 'value' => array( 'size' => '28px' ) ),
																	),
																),
															),
														),
													),
												),
												'innerBlocks' => array(),
											),
										),
									),
									array(
										'blockName' => 'divi/column',
										'innerBlocks' => array(
											array(
												'blockName' => 'divi/button',
												'attrs' => array(
													'module' => array(
														'meta' => array( 'adminLabel' => array( 'desktop' => array( 'value' => 'Contact action' ) ) ),
													),
													'button' => array(
														'innerContent' => array(
															'desktop' => array( 'value' => array( 'text' => 'EXPLORE WORK', 'linkUrl' => 'https://example.test/never-fetch' ) ),
														),
														'decoration' => array(
															'background' => array( 'desktop' => array( 'value' => array( 'color' => '#000000' ) ) ),
														),
													),
												),
												'innerBlocks' => array(),
											),
										),
									),
								),
							),
						),
					),
				),
			),
		);
	}

	public function test_real_divi_root_attribute_groups_produce_headline_and_button_copy(): void {
		$fixture = $this->native_layout_fixture();
		$text = $fixture[0]['innerBlocks'][0]['innerBlocks'][0]['innerBlocks'][0]['innerBlocks'][0];
		$button = $fixture[0]['innerBlocks'][0]['innerBlocks'][0]['innerBlocks'][1]['innerBlocks'][0];
		self::assertArrayHasKey( 'content', $text['attrs'] );
		self::assertArrayHasKey( 'button', $button['attrs'] );
		self::assertArrayNotHasKey( 'content', $text['attrs']['module'] );
		self::assertArrayNotHasKey( 'button', $button['attrs']['module'] );

		$read_text = new \ReflectionMethod( PhpWireframePreview::class, 'module_text' );
		$read_text->setAccessible( true );
		self::assertSame( 'BRANDS THAT KISS', $read_text->invoke( null, $text, 'desktop' ) );
		self::assertSame( 'BRANDS THAT KISS', $read_text->invoke( null, $text, 'phone' ) );
		self::assertSame( 'EXPLORE WORK', $read_text->invoke( null, $button, 'desktop' ) );

		$read_attribute = new \ReflectionMethod( PhpWireframePreview::class, 'module_value' );
		$read_attribute->setAccessible( true );
		$font = $read_attribute->invoke( null, $text, array( 'content', 'decoration', 'bodyFont', 'body', 'font' ), 'desktop' );
		self::assertSame( array( 'color' => '#FFFFFF', 'size' => '48px' ), $font );
		self::assertSame(
			array( 'size' => '28px' ),
			$read_attribute->invoke( null, $text, array( 'content', 'decoration', 'bodyFont', 'body', 'font' ), 'phone' )
		);
	}

	public function test_layout_approximation_uses_real_native_colors_and_responsive_columns(): void {
		if ( ! function_exists( 'gzcompress' ) ) {
			self::markTestSkipped( 'PHP zlib extension not installed.' );
		}
		$fixture = $this->native_layout_fixture();
		foreach ( array( 390 => 'phone', 767 => 'phone', 768 => 'tablet', 980 => 'tablet', 981 => 'desktop', 1440 => 'desktop' ) as $width => $device ) {
			$result = PhpWireframePreview::layout_diagram( $fixture, $width, 800, 'Kiss test' );
			self::assertTrue( $result['success'] );
			self::assertSame( 'layout_approximation', $result['preview_kind'] );
			self::assertSame( 'approximate_only', $result['visual_fidelity'] );
			self::assertSame( $device, $result['device_hint'] );
			self::assertSame( 'divi5_defaults_only', $result['breakpoint_source'] );
			self::assertFalse( $result['custom_breakpoints_resolved'] );
			self::assertFalse( $result['is_browser_screenshot'] );
			self::assertFalse( $result['css_applied'] );
			self::assertFalse( $result['javascript_executed'] );
			self::assertSame( 0, $result['network_requests'] );
			self::assertSame( 1, $result['sections_found'] );
			self::assertSame( 1, $result['sections_shown'] );
			self::assertSame( 2, $result['columns_processed'] );
			self::assertSame( 2, $result['modules_processed'] );
			self::assertSame( "\x89PNG\r\n\x1a\n", substr( $result['results'], 0, 8 ) );
			self::assertSame( $width, unpack( 'N', substr( $result['results'], 16, 4 ) )[1] );
			$transport = PhpWireframePreview::as_json_transport( $result );
			self::assertSame( 'layout-approximation', $transport['type'] );
			self::assertSame( 'base64', $transport['encoding'] );
			self::assertArrayNotHasKey( 'results', $transport );
			self::assertSame( $result['results'], base64_decode( $transport['image_base64'], true ) );
			self::assertIsString( json_encode( array( 'success' => true, 'data' => $transport ), JSON_THROW_ON_ERROR ) );
		}
	}

	public function test_approximation_wraps_long_native_headlines_without_column_overflow(): void {
		$wrap = new \ReflectionMethod( PhpWireframePreview::class, 'wrap_column_text' );
		$wrap->setAccessible( true );

		// In the actual Hostinger beta94 mobile 390px PNG, this headline
		// previously overpainted the neighboring column/right viewport.
		$result = $wrap->invoke( null, 'WE MAKE BRANDS IMPOSSIBLE TO IGNORE.', 21, 2 );
		self::assertSame( array( 'WE MAKE BRANDS', 'IMPOSSIBLE TO IGNORE.' ), $result['lines'] );
		self::assertFalse( $result['truncated'] );
		foreach ( $result['lines'] as $line ) {
			self::assertLessThanOrEqual( 21, strlen( $line ) );
		}

		// Single-line buttons must be clipped and never draw untrusted long
		// labels past their actual column/card boundaries.
		$button = $wrap->invoke( null, 'EXTREMELY LONG CALL TO ACTION LABEL', 10, 1 );
		self::assertCount( 1, $button['lines'] );
		self::assertLessThanOrEqual( 10, strlen( $button['lines'][0] ) );
		self::assertTrue( $button['truncated'] );

		// Overlong tokens without whitespace must also be bounded.
		$token = $wrap->invoke( null, str_repeat( 'A', 180 ), 18, 2 );
		self::assertSame( array( str_repeat( 'A', 18 ), str_repeat( 'A', 18 ) ), $token['lines'] );
		self::assertTrue( $token['truncated'] );
		self::assertSame( array( 'lines' => array(), 'truncated' => false ), $wrap->invoke( null, '', 8, 2 ) );
	}


	public function test_default_responsive_value_inheritance_uses_tablet_before_desktop(): void {
		$read = new \\ReflectionMethod( PhpWireframePreview::class, 'module_value' );
		$read->setAccessible( true );
		$block = array(
			'attrs' => array(
				'content' => array(
					'innerContent' => array(
						'desktop' => array( 'value' => 'DESKTOP' ),
						'tablet'  => array( 'value' => 'TABLET' ),
						'phone'   => array( 'value' => 'PHONE' ),
					),
				),
			),
		);
		$path = array( 'content', 'innerContent' );
		self::assertSame( 'DESKTOP', $read->invoke( null, $block, $path, 'desktop' ) );
		self::assertSame( 'TABLET', $read->invoke( null, $block, $path, 'tablet' ) );
		self::assertSame( 'PHONE', $read->invoke( null, $block, $path, 'phone' ) );

		unset( $block['attrs']['content']['innerContent']['phone'] );
		self::assertSame( 'TABLET', $read->invoke( null, $block, $path, 'phone' ) );
		unset( $block['attrs']['content']['innerContent']['tablet'] );
		self::assertSame( 'DESKTOP', $read->invoke( null, $block, $path, 'phone' ) );
		self::assertSame( 'DESKTOP', $read->invoke( null, $block, $path, 'tablet' ) );
	}

	public function test_layout_rejects_bad_dimensions_and_never_uses_untrusted_css_or_media(): void {
		self::assertSame( 'invalid_wireframe_dimensions', PhpWireframePreview::layout_diagram( array(), 3000, 800 )['error_code'] );
		if ( ! function_exists( 'gzcompress' ) ) {
			self::markTestSkipped( 'PHP zlib extension not installed.' );
		}
		$fixture = $this->native_layout_fixture();
		$fixture[0]['innerBlocks'][0]['attrs']['module']['decoration']['background']['desktop']['value']['color'] = 'url(https://secret.test/never-fetch)';
		$result = PhpWireframePreview::layout_diagram( $fixture, 390, 600, 'No network' );
		self::assertTrue( $result['success'] );
		self::assertSame( 0, $result['network_requests'] );
		self::assertLessThan( 4194304, strlen( $result['results'] ) );
		self::assertStringNotContainsString( 'https://secret.test/', $result['results'] );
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
