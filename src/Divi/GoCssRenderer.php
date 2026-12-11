<?php
/**
 * Optional independent Go HTML/CSS subset raster engine.
 *
 * Uses a fixed build-time-bundled, hash-pinned Go executable on this WordPress
 * server. Never accepts URLs, executable paths, HTML or shell arguments from
 * MCP clients. Not equivalent to Chrome, and requires proc_open permission.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class GoCssRenderer {
	private const TIMEOUT_SECONDS = 15;

	public static function bundled_binary(): string {
		if ( ! defined( 'DIVI5_WC_MCP_FILE' ) || ! function_exists( 'plugin_dir_path' ) ) {
			return '';
		}
		if ( 'Linux' !== php_uname( 's' ) || ! in_array( php_uname( 'm' ), array( 'x86_64', 'amd64' ), true ) ) {
			return '';
		}
		return plugin_dir_path( DIVI5_WC_MCP_FILE ) . 'browser/go-webengine-linux-amd64/render';
	}

	/** @return array<string,mixed> */
	public static function capability(): array {
		if ( ! function_exists( 'proc_open' ) || ! function_exists( 'proc_get_status' ) || ! function_exists( 'proc_terminate' ) ) {
			return array(
				'available'  => false,
				'error_code' => 'go_process_unavailable',
			);
		}
		$binary = self::bundled_binary();
		if ( '' === $binary || ! is_file( $binary ) || is_link( $binary ) ) {
			return array(
				'available'  => false,
				'error_code' => 'go_binary_unavailable',
			);
		}
		$manifest = dirname( $binary ) . '/sha256.txt';
		if ( ! is_file( $manifest ) || is_link( $manifest ) ) {
			return array(
				'available'  => false,
				'error_code' => 'go_integrity_manifest_missing',
			);
		}
		$digest = trim( (string) file_get_contents( $manifest ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Fixed trusted local manifest.
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $digest ) || ! hash_equals( $digest, (string) hash_file( 'sha256', $binary ) ) ) {
			return array(
				'available'  => false,
				'error_code' => 'go_integrity_check_failed',
			);
		}
		if ( ! is_executable( $binary ) ) {
			// WordPress ZIP extraction can strip executable bits. Repair only
			// the fixed, hash-pinned plugin binary, never a request-supplied path.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Only checks trusted installed plugin executable.
			if ( ! function_exists( 'chmod' ) || ! is_writable( $binary ) ) {
				return array(
					'available'  => false,
					'error_code' => 'go_not_executable',
				);
			}
			@chmod( $binary, 0755 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Trusted packaged executable only.
			clearstatcache( true, $binary );
		}
		return is_executable( $binary )
			? array(
				'available'               => true,
				'engine'                  => 'bundled-go-webengine',
				'requires_native_process' => true,
			)
			: array(
				'available'  => false,
				'error_code' => 'go_not_executable',
			);
	}

	/** Render current or pre-authorized historical native content without updating WordPress. */
	public static function render( int $post_id, int $width = 390, int $height = 800, ?string $historic_content = null ): array {
		if ( $post_id < 1 || ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return self::failure( 'permission_denied' );
		}
		if ( $width < 240 || $width > 1600 || $height < 320 || $height > 1200 ) {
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
		$html   = is_array( $blocks ) ? NativePreviewDocument::from_blocks( $blocks, $width, $height ) : '';
		if ( '' === $html ) {
			return self::failure( 'invalid_or_oversized_css_document' );
		}
		$base = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
		$tmp  = tempnam( $base, 'mcp-go-' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_tempnam -- PHP-owned private scratch.
		if ( false === $tmp ) {
			return self::failure( 'go_scratch_unavailable' );
		}
		unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Our own temporary marker.
		if ( ! mkdir( $tmp, 0700 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private scratch path.
			return self::failure( 'go_scratch_unavailable' );
		}
		$source = $tmp . '/document.html';
		$output = $tmp . '/preview.png';
		try {
			if ( false === file_put_contents( $source, $html ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Fixed scratch file only.
				return self::failure( 'go_scratch_unavailable' );
			}
			$command     = array(
				self::bundled_binary(),
				'-file',
				$source,
				'-w',
				(string) $width,
				'-h',
				(string) $height,
				'-out',
				$output,
			);
			$descriptors = array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			);
			$pipes       = array();
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Bounded, trusted on-host Go renderer; never on hosts without process permission.
			$process = proc_open(
				$command,
				$descriptors,
				$pipes,
				$tmp,
				array(
					'HOME'   => $tmp,
					'TMPDIR' => $tmp,
					'PATH'   => '/usr/bin:/bin',
					'LANG'   => 'C',
				),
				array( 'bypass_shell' => true )
			);
			if ( ! is_resource( $process ) ) {
				return self::failure( 'go_start_failed' );
			}
			fclose( $pipes[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes private Go subprocess pipe.
			stream_set_blocking( $pipes[1], false );
			stream_set_blocking( $pipes[2], false );
			$started = microtime( true );
			$code    = -1;
			while ( true ) {
				// Drain output with fixed caps; never return it (may include
				// local scratch path or sensitive internal details).
				stream_get_contents( $pipes[1], 4096 );
				stream_get_contents( $pipes[2], 4096 );
				$state = proc_get_status( $process );
				if ( ! $state['running'] ) {
					$code = (int) $state['exitcode'];
					break;
				}
				if ( microtime( true ) - $started > self::TIMEOUT_SECONDS ) {
					proc_terminate( $process, 9 );
					$code = -1;
					break;
				}
				usleep( 50000 );
			}
			fclose( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes private Go subprocess pipe.
			fclose( $pipes[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes private Go subprocess pipe.
			proc_close( $process );
			if ( 0 !== $code || ! is_file( $output ) || filesize( $output ) > 16777216 ) {
				return self::failure( 'go_render_failed' );
			}
			$image = file_get_contents( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Fixed scratch output.
			if ( ! is_string( $image ) || strlen( $image ) < 24 || "\x89PNG\r\n\x1a\n" !== substr( $image, 0, 8 ) ) {
				return self::failure( 'go_output_invalid' );
			}
			$image_width  = unpack( 'N', substr( $image, 16, 4 ) )[1];
			$image_height = unpack( 'N', substr( $image, 20, 4 ) )[1];
			if ( $image_width !== $width || $image_height < $height || $image_height > 12000
				|| ( $image_width * $image_height ) > 12000000 ) {
				return self::failure( 'go_output_bounds_exceeded' );
			}
			$meta = array(
				'success'                 => true,
				'post_id'                 => $post_id,
				'preview_kind'            => 'go_css_subset',
				'visual_fidelity'         => 'css_subset_only',
				'render_method'           => 'bundled-go-webengine',
				'is_browser_screenshot'   => false,
				'requires_native_process' => true,
				'javascript_executed'     => false,
				'network_requests'        => 0,
				'width'                   => $width,
				'height'                  => $image_height,
				'image_width'             => $image_width,
				'image_height'            => $image_height,
				'format'                  => 'png',
				'warning'                 => 'Go independently renders a bounded, safe Divi CSS subset, not the actual frontend or Chromium screenshot.',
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
		} finally {
			foreach ( array( $source, $output ) as $file ) {
				if ( is_file( $file ) && ! is_link( $file ) ) {
					unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Fixed scratch files only.
				}
			}
			rmdir( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Fixed private scratch directory.
		}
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

	/** Local, signed-binary CSS-subset raster of authorized saved Divi content. */
	public static function render_snapshot_mcp( int $post_id, string $post_content, int $width = 390, int $height = 800 ): array {
		return self::render_mcp( $post_id, $width, $height, $post_content );
	}

	/** @return array<string,mixed> */
	private static function failure( string $code ): array {
		return array(
			'success'               => false,
			'preview_kind'          => 'go_css_subset',
			'visual_fidelity'       => 'css_subset_only',
			'is_browser_screenshot' => false,
			'error_code'            => $code,
			'error_message'         => 'Local bundled Go CSS subset renderer unavailable or failed.',
		);
	}

	private function __construct() {}
}
