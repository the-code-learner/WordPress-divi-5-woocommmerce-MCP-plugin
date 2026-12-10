<?php
/**
 * Bounded, network-free HTML/CSS subset document from native Divi 5 blocks.
 *
 * The result is deliberately NOT the actual computed frontend DOM/CSS: only
 * verified scalar block attributes are projected into a safe offline HTML
 * document. Both fallback engines must consume the same sanitized document.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class NativePreviewDocument {
	private const MAX_BLOCKS = 200;
	private const MAX_DEPTH  = 14;
	private const MAX_HTML   = 1048576;

	/**
	 * Convert a parsed WordPress block tree to an offline, no-assets document.
	 *
	 * @param array<int,mixed> $blocks Blocks returned by parse_blocks().
	 * @return string HTML or empty string if bounded constraints are exceeded.
	 */
	public static function from_blocks( array $blocks, int $width, int $height ): string {
		if ( $width < 240 || $width > 1600 || $height < 320 || $height > 1200 ) {
			return '';
		}
		$count  = 0;
		$markup = self::children( $blocks, $width, $height, 0, $count );
		if ( $count > self::MAX_BLOCKS || strlen( $markup ) > self::MAX_HTML - 2000 ) {
			return '';
		}
		$css = '@page { margin: 0; } html,body { margin:0; padding:0; background:#fff; color:#111; }'
			. ' * { box-sizing:border-box; } .mcp-section { display:block; width:100%; overflow:hidden; }'
			. ' .mcp-row { margin-left:auto; margin-right:auto; } .mcp-text { display:block; white-space:pre-wrap; }'
			. ' .mcp-btn { display:inline-block; text-decoration:none; } .mcp-cell { vertical-align:top; }';
		return '<!doctype html><html lang="en"><head><meta charset="UTF-8">'
			. '<meta name="viewport" content="width=device-width,initial-scale=1"><style>' . $css . '</style></head>'
			. '<body><main>' . $markup . '</main></body></html>';
	}

	/**
	 * @param array<int,mixed> $blocks Parsed blocks.
	 */
	private static function children( array $blocks, int $width, int $height, int $depth, int &$count ): string {
		if ( $depth > self::MAX_DEPTH || $count > self::MAX_BLOCKS ) {
			$count = self::MAX_BLOCKS + 1;
			return '';
		}
		$html = '';
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			++$count;
			if ( $count > self::MAX_BLOCKS ) {
				return '';
			}
			$name         = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			$attrs        = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			$nested       = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();
			$is_table_row = 'divi/row' === $name && $width > 980
				&& count(
					array_filter(
						$nested,
						static function ( $node ): bool {
							return is_array( $node ) && 'divi/column' === ( $node['blockName'] ?? '' );
						}
					)
				) > 1;
			$children     = $is_table_row ? '' : self::children( $nested, $width, $height, $depth + 1, $count );
			$style        = self::decoration_style( $attrs, $width, $height );
			switch ( $name ) {
				case 'divi/placeholder':
					$html .= $children;
					break;
				case 'divi/section':
					$html .= '<section class="mcp-section" style="' . self::attr( $style ) . '">' . $children . '</section>';
					break;
				case 'divi/row':
					// Dompdf does not implement grid or flex. Tables are a safe
					// single-row CSS2.1 approximation for multi-column layouts.
					$columns   = count(
						array_filter(
							$nested,
							static function ( $node ): bool {
								return is_array( $node ) && 'divi/column' === ( $node['blockName'] ?? '' );
							}
						)
					);
					$on_mobile = $width <= 980;
					$style    .= 'width:90%;';
					if ( $columns > 1 && ! $on_mobile ) {
						$children = self::row_cells( $nested, $width, $height, $depth + 1, $count );
						$style   .= 'display:table;table-layout:fixed;';
					}
					$html .= '<div class="mcp-row" style="' . self::attr( $style ) . '">' . $children . '</div>';
					break;
				case 'divi/column':
					$html .= '<div class="mcp-column" style="' . self::attr( $style ) . '">' . $children . '</div>';
					break;
				case 'divi/text':
					$content = self::value( $attrs, array( 'content', 'innerContent' ), $width );
					$font    = self::value( $attrs, array( 'content', 'decoration', 'bodyFont', 'body', 'font' ), $width );
					$style  .= self::font_style( is_array( $font ) ? $font : array(), $width, $height );
					if ( is_string( $content ) ) {
						$html .= '<div class="mcp-text" style="' . self::attr( $style ) . '">' . self::text( $content ) . '</div>';
					}
					break;
				case 'divi/button':
					$button = self::value( $attrs, array( 'button', 'innerContent' ), $width );
					$font   = self::value( $attrs, array( 'button', 'decoration', 'font', 'font' ), $width );
					$style .= self::font_style( is_array( $font ) ? $font : array(), $width, $height );
					if ( ! is_array( $font ) || ! isset( $font['family'] ) ) {
						$style .= 'font-family:Arial,Helvetica,sans-serif;';
					}
					$style .= self::button_decoration( $attrs, $width, $height );
					$label  = is_array( $button ) && is_string( $button['text'] ?? null ) ? $button['text'] : '';
					if ( '' !== $label ) {
						$html .= '<span class="mcp-btn" style="' . self::attr( $style ) . '">' . self::text( $label ) . '</span>';
					}
					break;
				default:
					// No network-backed images, unknown shortcodes, embeds,
					// HTML injection, script execution or arbitrary CSS.
					$html .= $children;
					break;
			}
		}
		return $html;
	}

	/**
	 * @param array<int,mixed> $columns Row blocks.
	 */
	private static function row_cells( array $columns, int $width, int $height, int $depth, int &$count ): string {
		$parts = array();
		foreach ( $columns as $column ) {
			if ( is_array( $column ) && 'divi/column' === ( $column['blockName'] ?? '' ) ) {
				$attrs  = isset( $column['attrs'] ) && is_array( $column['attrs'] ) ? $column['attrs'] : array();
				$nested = isset( $column['innerBlocks'] ) && is_array( $column['innerBlocks'] ) ? $column['innerBlocks'] : array();
				++$count;
				$parts[] = '<div class="mcp-cell" style="' . self::attr( 'display:table-cell;width:' . round( 100 / max( 1, count( $columns ) ), 2 ) . '%;' . self::decoration_style( $attrs, $width, $height ) ) . '">'
					. self::children( $nested, $width, $height, $depth + 1, $count ) . '</div>';
			}
		}
		return implode( '', $parts );
	}

	/**
	 * @param array<string,mixed> $attrs Nested Divi attributes.
	 * @param array<int,string>    $path  Safe server-defined attribute path.
	 * @return mixed
	 */
	private static function value( array $attrs, array $path, int $width ) {
		$node = $attrs;
		foreach ( $path as $part ) {
			if ( ! is_array( $node ) || ! isset( $node[ $part ] ) ) {
				return null;
			}
			$node = $node[ $part ];
		}
		if ( ! is_array( $node ) ) {
			return null;
		}
		$devices = $width <= 767 ? array( 'phone', 'tablet', 'desktop' )
			: ( $width <= 980 ? array( 'tablet', 'desktop' ) : array( 'desktop' ) );
		// Nested responsive settings can override just one property. Merge
		// desktop -> tablet -> phone instead of discarding desktop font family.
		$result = null;
		foreach ( array_reverse( $devices ) as $device ) {
			if ( isset( $node[ $device ] ) && is_array( $node[ $device ] )
				&& array_key_exists( 'value', $node[ $device ] ) ) {
				$setting = $node[ $device ]['value'];
				if ( is_array( $result ) && is_array( $setting ) ) {
					$result = array_replace_recursive( $result, $setting );
				} else {
					$result = $setting;
				}
			}
		}
		return $result;
	}

	/** @param array<string,mixed> $attrs Divi attributes. */
	private static function decoration_style( array $attrs, int $width, int $height ): string {
		$css = '';
		$bg  = self::value( $attrs, array( 'module', 'decoration', 'background' ), $width );
		if ( is_array( $bg ) && isset( $bg['color'] ) ) {
			$css .= self::color_declaration( 'background-color', $bg['color'] );
		}
		$spacing = self::value( $attrs, array( 'module', 'decoration', 'spacing' ), $width );
		if ( is_array( $spacing ) ) {
			foreach ( array( 'padding', 'margin' ) as $type ) {
				if ( isset( $spacing[ $type ] ) && is_array( $spacing[ $type ] ) ) {
					foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
						if ( isset( $spacing[ $type ][ $side ] ) ) {
							$css .= self::length_declaration( $type . '-' . $side, $spacing[ $type ][ $side ], $width, $height );
						}
					}
				}
			}
		}
		$sizing = self::value( $attrs, array( 'module', 'decoration', 'sizing' ), $width );
		if ( is_array( $sizing ) ) {
			foreach ( array(
				'minHeight' => 'min-height',
				'height'    => 'height',
				'maxWidth'  => 'max-width',
				'width'     => 'width',
			) as $key => $css_key ) {
				if ( isset( $sizing[ $key ] ) ) {
					$css .= self::length_declaration( $css_key, $sizing[ $key ], $width, $height );
				}
			}
		}
		return $css;
	}

	/** @param array<string,mixed> $font Divi font design values. */
	private static function font_style( array $font, int $width, int $height ): string {
		$css = '';
		if ( isset( $font['family'] ) && is_string( $font['family'] ) ) {
			// Prefer actual browser-recognized CSS stacks. The original DejaVu
			// family string was not recognized by the Go CSS painter and
			// silently degraded the user's Georgia headlines to sans-serif.
			$families = array(
				'georgia'         => 'Georgia,"Times New Roman",serif',
				'times new roman' => '"Times New Roman",Georgia,serif',
				'arial'           => 'Arial,Helvetica,sans-serif',
				'helvetica'       => 'Helvetica,Arial,sans-serif',
				'serif'           => 'serif',
				'sans-serif'      => 'sans-serif',
			);
			$family   = strtolower( trim( $font['family'] ) );
			if ( isset( $families[ $family ] ) ) {
				$css .= 'font-family:' . $families[ $family ] . ';';
			}
		}
		if ( isset( $font['size'] ) ) {
			$css .= self::length_declaration( 'font-size', $font['size'], $width, $height );
		}
		if ( isset( $font['lineHeight'] ) ) {
			$css .= self::length_declaration( 'line-height', $font['lineHeight'], $width, $height );
		}
		if ( isset( $font['letterSpacing'] ) ) {
			$css .= self::length_declaration( 'letter-spacing', $font['letterSpacing'], $width, $height );
		}
		if ( isset( $font['color'] ) ) {
			$css .= self::color_declaration( 'color', $font['color'] );
		}
		if ( isset( $font['weight'] ) && preg_match( '/^(?:[1-9]00|normal|bold)$/', (string) $font['weight'] ) ) {
			$css .= 'font-weight:' . $font['weight'] . ';';
		}
		return $css;
	}

	/** @param array<string,mixed> $attrs Divi button attributes. */
	private static function button_decoration( array $attrs, int $width, int $height ): string {
		$css = '';
		$bg  = self::value( $attrs, array( 'button', 'decoration', 'background' ), $width );
		if ( is_array( $bg ) && isset( $bg['color'] ) ) {
			$css .= self::color_declaration( 'background-color', $bg['color'] );
		}
		$spacing = self::value( $attrs, array( 'button', 'decoration', 'spacing' ), $width );
		if ( is_array( $spacing ) && isset( $spacing['padding'] ) && is_array( $spacing['padding'] ) ) {
			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				if ( isset( $spacing['padding'][ $side ] ) ) {
					$css .= self::length_declaration( 'padding-' . $side, $spacing['padding'][ $side ], $width, $height );
				}
			}
		}
		$css .= 'border-radius:16px;';
		return $css;
	}

	/** @param mixed $value A scalar known attribute value. */
	private static function length_declaration( string $name, $value, int $width, int $height ): string {
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return '';
		}
		if ( ! preg_match( '/^(-?\d{1,4}(?:\.\d{1,2})?)(px|%|em|rem|vh|vw)$/i', (string) $value, $match ) ) {
			return '';
		}
		$n = (float) $match[1];
		if ( abs( $n ) > 4096 ) {
			return '';
		}
		$unit = strtolower( $match[2] );
		if ( 'vh' === $unit || 'vw' === $unit ) {
			$n    = round( $n * ( 'vh' === $unit ? $height : $width ) / 100, 2 );
			$unit = 'px';
		}
		return $name . ':' . $n . $unit . ';';
	}

	/** @param mixed $value A color from native Divi. */
	private static function color_declaration( string $name, $value ): string {
		return is_string( $value ) && preg_match( '/^#[\da-fA-F]{3}(?:[\da-fA-F]{3})?$/', $value )
			? $name . ':' . $value . ';'
			: '';
	}

	private static function text( string $content ): string {
		// Remove active-content bodies before stripping their tags; they must
		// never become visible text in an offline preview either.
		$content = (string) preg_replace( '~<(script|style|iframe)\b[^>]*>.*?</\1\s*>~is', '', $content );
		$content = preg_replace( '/<br\s*\/?>/i', "\n", $content );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Pure-PHP offline text isolation, safe without WP bootstrap in tests.
		$content = strip_tags( (string) $content );
		return self::attr( substr( $content, 0, 10000 ) );
	}

	private static function attr( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	private function __construct() {}
}
