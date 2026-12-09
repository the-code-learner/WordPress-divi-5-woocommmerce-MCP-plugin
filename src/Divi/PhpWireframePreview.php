<?php
/**
 * Dependency-light PHP raster of the native WordPress block structure.
 *
 * This is a labelled structural diagram, NOT a browser screenshot. It never
 * interprets Divi CSS, executes JavaScript, fetches URLs, or starts processes.
 * It uses only core PHP and zlib to produce bounded, real PNG bytes.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class PhpWireframePreview {
	private const MAX_NODES  = 64;
	private const MAX_DEPTH  = 7;
	private const MIN_WIDTH  = 240;
	private const MAX_WIDTH  = 1600;
	private const MIN_HEIGHT = 320;
	private const MAX_HEIGHT = 1200;

	/**
	 * Read a WordPress post under the current user's actual edit permission.
	 *
	 * @return array<string,mixed>
	 */
	public static function render( int $post_id, int $width = 390, int $height = 800 ): array {
		if ( $post_id < 1 || ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return self::failure( 'permission_denied' );
		}
		if ( ! function_exists( 'get_post' ) || ! function_exists( 'parse_blocks' ) ) {
			return self::failure( 'wordpress_block_parser_unavailable' );
		}
		$post = get_post( $post_id );
		if ( ! is_object( $post ) || ! isset( $post->post_content ) ) {
			return self::failure( 'post_not_found' );
		}
		$content = (string) $post->post_content;
		if ( strlen( $content ) > 1048576 ) {
			return self::failure( 'post_content_too_large' );
		}
		$blocks = parse_blocks( $content );
		if ( ! is_array( $blocks ) ) {
			return self::failure( 'wordpress_block_parser_failed' );
		}
		$title  = isset( $post->post_title ) ? (string) $post->post_title : 'WordPress document';
		$result = self::diagram( $blocks, $width, $height, $title );
		if ( true === ( $result['success'] ?? false ) ) {
			$result['post_id']          = $post_id;
			$result['_meta']['post_id'] = $post_id;
		}
		return $result;
	}

	/**
	 * Return JSON-safe wireframe content to the generic MCP execute-ability.
	 *
	 * Unlike the direct MCP tool dispatcher (which recognizes raw image
	 * blocks), mcp-adapter/execute-ability wraps responses in {data: ...}.
	 * Binary PNG in that nested JSON value is invalid UTF-8. Only the generic
	 * Ability path uses base64; Preview Studio serves the raw PNG from render().
	 *
	 * @return array<string,mixed>
	 */
	public static function render_mcp( int $post_id, int $width = 390, int $height = 800 ): array {
		return self::as_json_transport( self::render( $post_id, $width, $height ) );
	}

	/**
	 * Encode an already generated PNG for the wrapped JSON transport.
	 *
	 * @param array<string,mixed> $result PNG image result or safe failure.
	 * @return array<string,mixed>
	 */
	public static function as_json_transport( array $result ): array {
		if ( true !== ( $result['success'] ?? false )
			|| ! isset( $result['results'] )
			|| ! is_string( $result['results'] )
		) {
			return $result;
		}
		$png = $result['results'];
		unset( $result['results'] );

		// Avoid generic MCP adapter's raw-image type detection. This is
		// explicitly a structural diagram, not a browser screenshot.
		$result['type']                     = 'structural-wireframe';
		$result['encoding']                 = 'base64';
		$result['image_base64']             = base64_encode( $png ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required encoding for binary PNG in MCP JSON transport.
		$result['image_byte_size']          = strlen( $png );
		$result['_meta']['encoding']        = 'base64';
		$result['_meta']['image_byte_size'] = strlen( $png );
		return $result;
	}

	/**
	 * Build a deliberately schematic viewport image from bounded native blocks.
	 * No DOM/CSS interpretation, external assets, or shell calls occur here.
	 *
	 * @param array<int,mixed> $blocks Parsed WordPress native block tree.
	 * @return array<string,mixed>
	 */
	public static function diagram( array $blocks, int $width, int $height, string $title = '' ): array {
		if ( $width < self::MIN_WIDTH || $width > self::MAX_WIDTH || $height < self::MIN_HEIGHT || $height > self::MAX_HEIGHT ) {
			return self::failure( 'invalid_wireframe_dimensions' );
		}
		if ( ! function_exists( 'gzcompress' ) ) {
			return self::failure( 'php_zlib_unavailable' );
		}
		$nodes = array();
		self::collect_nodes( $blocks, 0, $nodes );
		$scale       = $width >= 680 ? 2 : 1;
		$line_height = 30;
		$visible     = min( count( $nodes ), max( 0, (int) floor( ( $height - 145 ) / $line_height ) ) );
		$background  = "\xf4\xf6\xf9";
		$rows        = array_fill( 0, $height, str_repeat( $background, $width ) );
		self::rect( $rows, $width, $height, 0, 0, $width, 71, "\x19\x34\x53" );
		self::text( $rows, $width, $height, 16, 11, 'PHP STRUCTURAL PREVIEW', "\xff\xff\xff", $scale );
		self::text( $rows, $width, $height, 16, 35, self::clean_label( $title, 90 ), "\xd8\xe8\xf9", 1 );
		self::text( $rows, $width, $height, 16, 78, 'WP NATIVE BLOCK TREE - NOT WEB LAYOUT', "\x25\x3f\x5c", 1 );
		self::text( $rows, $width, $height, 16, 94, 'NO CSS / JAVASCRIPT / BROWSER / NETWORK', "\x25\x3f\x5c", 1 );

		for ( $i = 0; $i < $visible; $i++ ) {
			$node  = $nodes[ $i ];
			$depth = min( 7, (int) $node['depth'] );
			$left  = min( $width - 72, 12 + $depth * 17 );
			$top   = 118 + $i * $line_height;
			$shade = 0 === $depth ? "\xd8\xe5\xf2" : ( 1 === $depth ? "\xe0\xec\xe8" : "\xff\xff\xff" );
			self::rect( $rows, $width, $height, $left, $top, $width - $left - 12, 26, $shade );
			self::rect( $rows, $width, $height, $left, $top, 4, 26, 0 === $depth ? "\x36\x6b\xa6" : "\x5b\x9a\x89" );
			$available = max( 0, (int) floor( ( $width - $left - 23 ) / 6 ) );
			self::text( $rows, $width, $height, $left + 11, $top + 8, self::clean_label( (string) $node['label'], $available ), "\x20\x35\x4a", 1 );
		}

		$footer = $height - 32;
		self::rect( $rows, $width, $height, 0, $footer - 6, $width, 38, "\xff\xe9\xb0" );
		self::text( $rows, $width, $height, 12, $footer, 'SCHEMATIC ONLY - NOT A SCREENSHOT', "\x66\x42\x00", 1 );

		$raw = '';
		foreach ( $rows as $line ) {
			$raw .= "\x00" . $line;
		}
		$compressed = gzcompress( $raw, 5 );
		if ( ! is_string( $compressed ) ) {
			return self::failure( 'php_png_compression_failed' );
		}
		$image = "\x89PNG\r\n\x1a\n"
			. self::chunk( 'IHDR', pack( 'NNCCCCC', $width, $height, 8, 2, 0, 0, 0 ) )
			. self::chunk( 'IDAT', $compressed )
			. self::chunk( 'IEND', '' );
		unset( $rows, $raw );
		if ( strlen( $image ) > 4194304 ) {
			return self::failure( 'php_wireframe_too_large' );
		}

		$meta = array(
			'success'               => true,
			'preview_kind'          => 'structural_wireframe',
			'render_method'         => 'php-block-tree-raster',
			'visual_fidelity'       => 'schematic_only',
			'is_browser_screenshot' => false,
			'css_applied'           => false,
			'javascript_executed'   => false,
			'network_requests'      => 0,
			'image_width'           => $width,
			'image_height'          => $height,
			'node_count_shown'      => $visible,
			'node_count_total'      => count( $nodes ),
			'warning'               => 'This PNG diagrams native block hierarchy only. It does NOT reproduce Divi layout, CSS, fonts, media, interactions or real frontend pixels.',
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

	/**
	 * @param array<int,mixed>                $blocks Native parsed block list.
	 * @param array<int,array<string,mixed>> $nodes  Bounded flattened list.
	 */
	private static function collect_nodes( array $blocks, int $depth, array &$nodes ): void {
		if ( $depth > self::MAX_DEPTH || count( $nodes ) >= self::MAX_NODES ) {
			return;
		}
		foreach ( $blocks as $block ) {
			if ( count( $nodes ) >= self::MAX_NODES ) {
				break;
			}
			if ( ! is_array( $block ) ) {
				continue;
			}
			$name = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : '';
			// Named native blocks get one line; freeform HTML is not parsed or
			// misrepresented as a native Divi module.
			if ( '' !== $name && 1 === preg_match( '~^[a-z0-9-]+/[a-z0-9-]+$~', $name ) ) {
				$label = $name;
				if ( isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
					$snippet = trim( preg_replace( '/\s+/u', ' ', self::strip_markup( substr( $block['innerHTML'], 0, 256 ) ) ) ?? '' );
					if ( '' !== $snippet ) {
						$label .= ': ' . $snippet;
					}
				}
				$nodes[] = array(
					'depth' => $depth,
					'label' => $label,
				);
			}
			if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::collect_nodes( $block['innerBlocks'], $depth + 1, $nodes );
			}
		}
	}

	/**
	 * Fixed tiny ASCII font, six-pixel advance, seven rows high. All labels
	 * are normalized to this alphabet; unrecognized glyphs show a question.
	 *
	 * @return array<string,array<int,string>>
	 */
	private static function alphabet(): array {
		return array(
			'A' => array( '01110', '10001', '10001', '11111', '10001', '10001', '10001' ),
			'B' => array( '11110', '10001', '10001', '11110', '10001', '10001', '11110' ),
			'C' => array( '01111', '10000', '10000', '10000', '10000', '10000', '01111' ),
			'D' => array( '11110', '10001', '10001', '10001', '10001', '10001', '11110' ),
			'E' => array( '11111', '10000', '10000', '11110', '10000', '10000', '11111' ),
			'F' => array( '11111', '10000', '10000', '11110', '10000', '10000', '10000' ),
			'G' => array( '01111', '10000', '10000', '10111', '10001', '10001', '01110' ),
			'H' => array( '10001', '10001', '10001', '11111', '10001', '10001', '10001' ),
			'I' => array( '11111', '00100', '00100', '00100', '00100', '00100', '11111' ),
			'J' => array( '00111', '00010', '00010', '00010', '10010', '10010', '01100' ),
			'K' => array( '10001', '10010', '10100', '11000', '10100', '10010', '10001' ),
			'L' => array( '10000', '10000', '10000', '10000', '10000', '10000', '11111' ),
			'M' => array( '10001', '11011', '10101', '10101', '10001', '10001', '10001' ),
			'N' => array( '10001', '11001', '10101', '10011', '10001', '10001', '10001' ),
			'O' => array( '01110', '10001', '10001', '10001', '10001', '10001', '01110' ),
			'P' => array( '11110', '10001', '10001', '11110', '10000', '10000', '10000' ),
			'Q' => array( '01110', '10001', '10001', '10001', '10101', '10010', '01101' ),
			'R' => array( '11110', '10001', '10001', '11110', '10100', '10010', '10001' ),
			'S' => array( '01111', '10000', '10000', '01110', '00001', '00001', '11110' ),
			'T' => array( '11111', '00100', '00100', '00100', '00100', '00100', '00100' ),
			'U' => array( '10001', '10001', '10001', '10001', '10001', '10001', '01110' ),
			'V' => array( '10001', '10001', '10001', '10001', '10001', '01010', '00100' ),
			'W' => array( '10001', '10001', '10001', '10101', '10101', '10101', '01010' ),
			'X' => array( '10001', '10001', '01010', '00100', '01010', '10001', '10001' ),
			'Y' => array( '10001', '10001', '01010', '00100', '00100', '00100', '00100' ),
			'Z' => array( '11111', '00001', '00010', '00100', '01000', '10000', '11111' ),
			'0' => array( '01110', '10001', '10011', '10101', '11001', '10001', '01110' ),
			'1' => array( '00100', '01100', '00100', '00100', '00100', '00100', '01110' ),
			'2' => array( '01110', '10001', '00001', '00010', '00100', '01000', '11111' ),
			'3' => array( '11110', '00001', '00001', '01110', '00001', '00001', '11110' ),
			'4' => array( '00010', '00110', '01010', '10010', '11111', '00010', '00010' ),
			'5' => array( '11111', '10000', '10000', '11110', '00001', '00001', '11110' ),
			'6' => array( '01110', '10000', '10000', '11110', '10001', '10001', '01110' ),
			'7' => array( '11111', '00001', '00010', '00100', '01000', '01000', '01000' ),
			'8' => array( '01110', '10001', '10001', '01110', '10001', '10001', '01110' ),
			'9' => array( '01110', '10001', '10001', '01111', '00001', '00001', '01110' ),
			' ' => array( '00000', '00000', '00000', '00000', '00000', '00000', '00000' ),
			':' => array( '00000', '00100', '00100', '00000', '00100', '00100', '00000' ),
			'.' => array( '00000', '00000', '00000', '00000', '00000', '00110', '00110' ),
			'-' => array( '00000', '00000', '00000', '11111', '00000', '00000', '00000' ),
			'/' => array( '00001', '00001', '00010', '00100', '01000', '10000', '10000' ),
			'?' => array( '01110', '10001', '00001', '00010', '00100', '00000', '00100' ),
			'_' => array( '00000', '00000', '00000', '00000', '00000', '00000', '11111' ),
			'+' => array( '00000', '00100', '00100', '11111', '00100', '00100', '00000' ),
			'#' => array( '01010', '11111', '01010', '01010', '11111', '01010', '00000' ),
			'!' => array( '00100', '00100', '00100', '00100', '00100', '00000', '00100' ),
			'(' => array( '00010', '00100', '01000', '01000', '01000', '00100', '00010' ),
			')' => array( '01000', '00100', '00010', '00010', '00010', '00100', '01000' ),
			'=' => array( '00000', '11111', '00000', '11111', '00000', '00000', '00000' ),
		);
	}

	/**
	 * Use the WordPress sanitizer in production; keep pure-PHP unit fixtures
	 * runnable without booting WordPress itself.
	 */
	private static function strip_markup( string $html ): string {
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return (string) wp_strip_all_tags( $html, true );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Pure PHP isolated unit fixture, never used in WordPress runtime.
		return strip_tags( $html );
	}

	private static function clean_label( string $label, int $max_chars ): string {
		$label = strtoupper( $label );
		$label = preg_replace( '/[^A-Z0-9 :.\-\/?_+#!()=]/', '?', $label ) ?? '';
		return substr( $label, 0, max( 0, $max_chars ) );
	}

	/**
	 * @param array<int,string> $rows Unfiltered RGB scanlines.
	 */
	private static function rect( array &$rows, int $w, int $h, int $x, int $y, int $width, int $height, string $rgb ): void {
		$x1 = max( 0, $x );
		$y1 = max( 0, $y );
		$x2 = min( $w, $x + $width );
		$y2 = min( $h, $y + $height );
		if ( $x1 >= $x2 || $y1 >= $y2 ) {
			return;
		}
		$pixels = str_repeat( $rgb, $x2 - $x1 );
		for ( $row = $y1; $row < $y2; $row++ ) {
			$rows[ $row ] = substr_replace( $rows[ $row ], $pixels, $x1 * 3, ( $x2 - $x1 ) * 3 );
		}
	}

	/**
	 * @param array<int,string> $rows Unfiltered RGB scanlines.
	 */
	private static function text( array &$rows, int $w, int $h, int $x, int $y, string $value, string $rgb, int $scale ): void {
		$font         = self::alphabet();
		$value        = self::clean_label( $value, 180 );
		$value_length = strlen( $value );
		for ( $n = 0; $n < $value_length; $n++ ) {
			$glyph_x = $x + $n * 6 * $scale;
			if ( $glyph_x + 5 * $scale > $w ) {
				break;
			}
			$glyph = $font[ $value[ $n ] ] ?? $font['?'];
			foreach ( $glyph as $gy => $pixels ) {
				for ( $gx = 0; $gx < 5; $gx++ ) {
					if ( '1' === $pixels[ $gx ] ) {
						self::rect( $rows, $w, $h, $glyph_x + $gx * $scale, $y + $gy * $scale, $scale, $scale, $rgb );
					}
				}
			}
		}
	}

	private static function chunk( string $type, string $data ): string {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'H*', hash( 'crc32b', $type . $data ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function failure( string $code ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'The local PHP structural preview could not be generated.',
		);
	}

	private function __construct() {
	}
}
