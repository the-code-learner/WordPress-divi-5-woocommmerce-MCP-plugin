<?php
/**
 * PHP-only CSS subset PNG fallback using Dompdf's GD canvas.
 *
 * No subprocess, remote URLs, browser or JavaScript is used. It is not a
 * faithful Divi/browser screenshot. All source HTML is produced locally from
 * a bounded allowlist of native Divi attributes.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

use Throwable;

final class PhpCssRenderer {
	public static function capability(): array {
		if ( ! extension_loaded( 'gd' ) || ! function_exists( 'imagepng' ) ) {
			return array(
				'available'  => false,
				'error_code' => 'php_gd_unavailable',
			);
		}
		if ( ! extension_loaded( 'dom' ) ) {
			return array(
				'available'  => false,
				'error_code' => 'php_dom_unavailable',
			);
		}
		if ( ! class_exists( '\Dompdf\Dompdf' ) || ! class_exists( '\Dompdf\Options' ) ) {
			return array(
				'available'  => false,
				'error_code' => 'php_css_dependency_unavailable',
			);
		}
		return array(
			'available'               => true,
			'engine'                  => 'dompdf-gd-php',
			'requires_native_process' => false,
		);
	}

	/**
	 * Render an authorized editable WordPress post into a PNG CSS2 subset.
	 *
	 * When supplied by the history Ability, historic native post content is
	 * rendered without modifying or substituting the current saved post.
	 *
	 * @return array<string,mixed>
	 */
	public static function render( int $post_id, int $width = 390, int $height = 800, ?string $historic_content = null ): array {
		if ( $post_id < 1 || ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return self::failure( 'permission_denied' );
		}
		if ( $width < 240 || $width > 1600 || $height < 320 || $height > 1200
			|| ( $width * $height ) > 1920000 ) {
			return self::failure( 'invalid_preview_dimensions' );
		}
		$capability = self::capability();
		if ( ! $capability['available'] ) {
			return self::failure( (string) $capability['error_code'] );
		}
		if ( ! function_exists( 'get_post' ) || ! function_exists( 'parse_blocks' ) ) {
			return self::failure( 'wordpress_block_parser_unavailable' );
		}
		$post = get_post( $post_id );
		if ( ! is_object( $post ) || ! isset( $post->post_content ) ) {
			return self::failure( 'post_not_found' );
		}
		$content = null === $historic_content ? (string) $post->post_content : $historic_content;
		if ( strlen( $content ) > 1048576 ) {
			return self::failure( 'post_content_too_large' );
		}
		$blocks = parse_blocks( $content );
		if ( ! is_array( $blocks ) ) {
			return self::failure( 'wordpress_block_parser_failed' );
		}
		$html = NativePreviewDocument::from_blocks( $blocks, $width, $height );
		if ( '' === $html ) {
			return self::failure( 'invalid_or_oversized_css_document' );
		}
		try {
			$options = new \Dompdf\Options();
			$options->setPdfBackend( 'GD' );
			$options->setDpi( 96 );
			$options->setIsRemoteEnabled( false );
			$options->setIsPhpEnabled( false );
			$options->setIsJavascriptEnabled( false );
			$options->setDefaultFont( 'DejaVu Serif' );
			// A temporary writable empty chroot prevents native block attributes
			// from reaching local files. The generated document contains no
			// external images, scripts, @import or @font-face URLs.
			$options->setChroot( array( dirname( __DIR__, 2 ) . '/assets' ) );
			// Dompdf paginates large blocks. Painting directly onto a short 800px
			// paper can move the hero headline onto page 2 and leave a nearly
			// empty red first page. Paint a *bounded taller* first canvas,
			// then crop its actual top viewport using PHP GD, no child process.
			$canvas_height = min( 3200, max( 2400, $height * 3 ) );
			$renderer      = new \Dompdf\Dompdf( $options );
			$renderer->setPaper( array( 0, 0, $width * 72 / 96, $canvas_height * 72 / 96 ) );
			$renderer->loadHtml( $html, 'UTF-8' );
			$renderer->render();
			$image = $renderer->output(
				array(
					'type' => 'png',
					'page' => 1,
				)
			);
		} catch ( Throwable $throwable ) {
			// Never expose post text, paths, raw HTML or sensitive exceptions to
			// an MCP caller or unauthenticated logs.
			return self::failure( 'php_css_render_failed' );
		}
		if ( ! is_string( $image ) || strlen( $image ) < 24 || strlen( $image ) > 16777216
			|| "\x89PNG\r\n\x1a\n" !== substr( $image, 0, 8 ) ) {
			return self::failure( 'php_css_output_invalid' );
		}
		$actual_width  = unpack( 'N', substr( $image, 16, 4 ) )[1];
		$actual_height = unpack( 'N', substr( $image, 20, 4 ) )[1];
		if ( $actual_width !== $width || $actual_height !== $canvas_height ) {
			return self::failure( 'php_css_output_invalid' );
		}
		$source_image = imagecreatefromstring( $image );
		if ( false === $source_image ) {
			return self::failure( 'php_css_output_invalid' );
		}
		$viewport_image = imagecrop(
			$source_image,
			array(
				'x'      => 0,
				'y'      => 0,
				'width'  => $width,
				'height' => $height,
			)
		);
		if ( false === $viewport_image ) {
			imagedestroy( $source_image );
			return self::failure( 'php_css_crop_failed' );
		}
		ob_start();
		$wrote_image = imagepng( $viewport_image );
		$image       = ob_get_clean();
		imagedestroy( $viewport_image );
		imagedestroy( $source_image );
		if ( ! $wrote_image || ! is_string( $image ) || strlen( $image ) < 24
			|| strlen( $image ) > 5242880 || "\x89PNG\r\n\x1a\n" !== substr( $image, 0, 8 ) ) {
			return self::failure( 'php_css_crop_failed' );
		}
		$meta = array(
			'success'                 => true,
			'post_id'                 => $post_id,
			'preview_kind'            => 'php_css_subset',
			'visual_fidelity'         => 'css_subset_only',
			'render_method'           => 'dompdf-gd-php',
			'is_browser_screenshot'   => false,
			'requires_native_process' => false,
			'css_applied'             => true,
			'bounded_canvas_height'   => $canvas_height,
			'javascript_executed'     => false,
			'network_requests'        => 0,
			'width'                   => $width,
			'height'                  => $height,
			'image_width'             => $width,
			'image_height'            => $height,
			'format'                  => 'png',
			'warning'                 => 'Bounded taller Dompdf canvas cropped to the requested top viewport to avoid lost first-fold text; CSS2.1 native-attribute approximation only, without true Divi CSS grid/flex, real frontend fonts, JavaScript or images. NOT a browser screenshot.',
		);
		return array_merge(
			$meta,
			array(
				'type'     => 'image',
				'results'  => $image,
				'mimeType' => 'image/png',
				'_meta'    => $meta,
			)
		);
	}

	/** @return array<string,mixed> JSON-safe MCP transport. */
	public static function render_mcp( int $post_id, int $width = 390, int $height = 800, ?string $historic_content = null ): array {
		$result = self::render( $post_id, $width, $height, $historic_content );
		if ( true !== ( $result['success'] ?? false ) ) {
			return $result;
		}
		$image = $result['results'];
		unset( $result['results'] );
		$result['type']            = 'css-subset-not-screenshot';
		$result['encoding']        = 'base64';
		$result['image_base64']    = base64_encode( $image ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary PNG in JSON.
		$result['image_byte_size'] = strlen( $image );
		return $result;
	}

	/** Render a checked historical post_content without altering the live post. */
	public static function render_snapshot_mcp( int $post_id, string $post_content, int $width = 390, int $height = 800 ): array {
		return self::render_mcp( $post_id, $width, $height, $post_content );
	}

	/** @return array<string,mixed> */
	private static function failure( string $code ): array {
		return array(
			'success'               => false,
			'preview_kind'          => 'php_css_subset',
			'visual_fidelity'       => 'css_subset_only',
			'is_browser_screenshot' => false,
			'error_code'            => $code,
			'error_message'         => 'The local PHP CSS subset PNG renderer is unavailable or could not generate a bounded image.',
		);
	}

	private function __construct() {}
}
