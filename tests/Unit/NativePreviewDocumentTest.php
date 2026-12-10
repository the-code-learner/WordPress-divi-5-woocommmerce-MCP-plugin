<?php
/**
 * Browserless native-attribute HTML and engine isolation regressions.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\NativePreviewDocument;
use CodeLearner\Divi5WooCommerceMCP\Divi\PhpCssRenderer;
use CodeLearner\Divi5WooCommerceMCP\Divi\GoCssRenderer;
use PHPUnit\Framework\TestCase;

final class NativePreviewDocumentTest extends TestCase {
	private static function test_blocks(): array {
		return array(
			array(
				'blockName' => 'divi/placeholder',
				'innerBlocks' => array(
					array(
						'blockName' => 'divi/section',
						'attrs' => array(
							'module' => array(
								'decoration' => array(
									'background' => array( 'desktop' => array( 'value' => array( 'color' => '#D30000' ) ) ),
									'sizing' => array( 'desktop' => array( 'value' => array( 'minHeight' => '92vh' ) ) ),
									'spacing' => array(
										'desktop' => array( 'value' => array( 'padding' => array( 'top' => '54px' ) ) ),
										'phone' => array( 'value' => array( 'padding' => array( 'top' => '36px' ) ) ),
									),
								),
							),
						),
						'innerBlocks' => array(
							array(
								'blockName' => 'divi/row',
								'innerBlocks' => array(
									array(
										'blockName' => 'divi/column',
										'innerBlocks' => array(
											array(
												'blockName' => 'divi/text',
												'attrs' => array(
													'content' => array(
														'innerContent' => array( 'desktop' => array( 'value' => 'BRANDS THAT KISS.' ) ),
														'decoration' => array(
															'bodyFont' => array(
																'body' => array(
																	'font' => array(
																		'desktop' => array( 'value' => array(
																			'size' => '126px',
																			'family' => 'Georgia',
																			'color' => '#FFFFFF',
																		) ),
																		'phone' => array( 'value' => array( 'size' => '54px' ) ),
																	),
																),
															),
														),
													),
												),
												'innerBlocks' => array(),
											),
											array(
												'blockName' => 'divi/button',
												'attrs' => array(
													'button' => array(
														'innerContent' => array(
															'desktop' => array( 'value' => array(
																'text' => 'GET IN TOUCH',
																'linkUrl' => 'https://forbidden-external.example/foo',
															) ),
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

	public function test_css_projection_uses_native_font_and_responsive_styles(): void {
		$desktop = NativePreviewDocument::from_blocks( self::test_blocks(), 1440, 800 );
		$mobile  = NativePreviewDocument::from_blocks( self::test_blocks(), 390, 800 );
		self::assertStringContainsString( 'BRANDS THAT KISS.', $desktop );
		self::assertStringContainsString( 'background-color:#D30000', $desktop );
		self::assertStringContainsString( 'min-height:736px', $desktop );
		self::assertStringContainsString( 'padding-top:54px', $desktop );
		self::assertStringContainsString( 'font-size:126px', $desktop );
		self::assertStringContainsString( 'font-family:Georgia,&quot;Times New Roman&quot;,serif', $desktop );
		self::assertStringContainsString( 'font-family:Arial,Helvetica,sans-serif', $desktop );
		self::assertStringContainsString( 'font-size:54px', $mobile );
		self::assertStringContainsString( 'padding-top:36px', $mobile );
		self::assertStringNotContainsString( 'forbidden-external.example', $desktop );
		self::assertStringNotContainsString( '<script', $desktop );
	}

	public function test_untrusted_css_and_html_are_never_carried_into_offline_document(): void {
		$blocks = self::test_blocks();
		$text   =& $blocks[0]['innerBlocks'][0]['innerBlocks'][0]['innerBlocks'][0]['innerBlocks'][0];
		$text['attrs']['content']['innerContent']['desktop']['value'] = '</style><script>alert(1)</script><img src="file:///etc/passwd">';
		$text['attrs']['content']['decoration']['bodyFont']['body']['font']['desktop']['value']['size'] = '40px;url(https://attacker.example/css)';
		$html = NativePreviewDocument::from_blocks( $blocks, 390, 800 );
		self::assertStringNotContainsString( '<script', $html );
		self::assertStringNotContainsString( '<img', $html );
		self::assertStringNotContainsString( 'file:///etc/passwd', $html );
		self::assertStringNotContainsString( 'attacker.example', $html );
		self::assertStringNotContainsString( 'alert(1)', $html );
	}

	public function test_enforces_viewport_and_block_count_limits(): void {
		self::assertSame( '', NativePreviewDocument::from_blocks( self::test_blocks(), 100, 800 ) );
		self::assertSame( '', NativePreviewDocument::from_blocks( self::test_blocks(), 390, 5000 ) );
		$nodes = array_fill( 0, 202, array( 'blockName' => 'divi/section', 'innerBlocks' => array() ) );
		self::assertSame( '', NativePreviewDocument::from_blocks( $nodes, 390, 800 ) );
	}

	public function test_explicit_css_engine_never_reports_browser_screenshot_for_denied_post(): void {
		$php = PhpCssRenderer::render( 0 );
		$go  = GoCssRenderer::render( 0 );
		self::assertFalse( $php['success'] );
		self::assertFalse( $go['success'] );
		self::assertFalse( $php['is_browser_screenshot'] );
		self::assertFalse( $go['is_browser_screenshot'] );
		self::assertSame( 'permission_denied', $php['error_code'] );
		self::assertSame( 'permission_denied', $go['error_code'] );
	}
}
