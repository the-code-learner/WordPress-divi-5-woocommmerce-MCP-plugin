<?php
/**
 * Named PNG screenshot geometries. Custom keeps legacy behavior.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class ScreenshotPresets {
	public const FULL_PAGE_LIMIT = 6000;
	public const NAMES           = array( 'custom', 'mobile_screen', 'laptop_screen', 'mobile_full_page', 'laptop_full_page' );

	/** Accept only an optional local HTML ID, never a URL or CSS selector. */
	public static function normalize_anchor( $anchor ): ?string {
		if ( ! is_string( $anchor ) ) {
			return null;
		}
		if ( '' === $anchor ) {
			return '';
		}
		if ( '#' === substr( $anchor, 0, 1 ) ) {
			$anchor = substr( $anchor, 1 );
		}
		return preg_match( '/^[A-Za-z0-9_.:-]{1,128}$/D', $anchor ) ? $anchor : null;
	}

	/** Fixed geometry wins over optional custom width/height/full_page fields. */
	public static function resolve( array $input ): ?array {
		$preset = $input['preset'] ?? 'custom';
		$anchor = self::normalize_anchor( $input['anchor'] ?? '' );
		if ( null === $anchor || ! is_string( $preset ) || ! in_array( $preset, self::NAMES, true ) ) {
			return null;
		}
		$input['preset'] = $preset;
		$input['anchor'] = $anchor;
		if ( 'custom' === $preset ) {
			return isset( $input['width'] ) ? $input : null;
		}
		if ( 'png' !== ( $input['format'] ?? 'png' ) ) {
			return null;
		}
		$mobile                = 0 === strpos( $preset, 'mobile_' );
		$full                  = '_full_page' === substr( $preset, -10 );
		$input['width']        = $mobile ? 390 : 1366;
		$input['height']       = $mobile ? 844 : 768;
		$input['full_page']    = $full;
		$input['capture_path'] = $input['capture_path'] ?? 'auto';
		if ( ! $full && 'auto' === $input['capture_path'] ) {
			$input['capture_path'] = 'beginframe';
		}
		return $input;
	}
}
