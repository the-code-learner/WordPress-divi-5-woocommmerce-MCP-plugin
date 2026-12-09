<?php
/**
 * Explicit, admin-only health probe for the bundled on-host Chromium.
 *
 * Runs a fixed local --version command, then renders a hard-coded inert
 * data: document. No user-supplied URL, outside browser or remote service
 * can be involved. The captured image is inspected and deleted, not served.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class LocalBrowserProbe {
	private const WIDTH  = 390;
	private const HEIGHT = 360;

	/**
	 * Probe the actual installed binary AND its ability to rasterize with the
	 * production sandbox still enabled. Keep the two failure stages separate.
	 *
	 * @return array<string, mixed>
	 */
	public static function run(): array {
		LocalBrowserEngine::prepare_bundled_binary();
		$diagnostics = LocalBrowserEngine::diagnostics();
		if ( 'ready_for_render_test' !== $diagnostics['reason'] ) {
			return array(
				'success'       => false,
				'local_only'    => true,
				'version_probe' => array( 'status' => 'not_run' ),
				'raster_probe'  => array( 'status' => 'not_run' ),
				'error_code'    => (string) $diagnostics['reason'],
				'error_message' => 'The trusted local Chromium executable is not ready to start.',
			);
		}

		$binary = LocalBrowserEngine::bundled_binary_path();
		$libdir = LocalBrowserEngine::bundled_library_path();
		if ( ! is_file( $libdir . '/manifest.json' ) || ! is_file( $binary ) ) {
			return array(
				'success'       => false,
				'local_only'    => true,
				'version_probe' => array( 'status' => 'not_run' ),
				'raster_probe'  => array( 'status' => 'not_run' ),
				'error_code'    => 'local_runtime_missing',
			);
		}

		try {
			$suffix = bin2hex( random_bytes( 12 ) );
		} catch ( \Throwable $throwable ) {
			return array(
				'success'    => false,
				'local_only' => true,
				'error_code' => 'local_probe_temp_unavailable',
			);
		}
		$dir = rtrim( sys_get_temp_dir(), DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'mcp-chromium-probe-' . $suffix;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.PHP.NoSilencedErrors.Discouraged -- Dedicated private scratch directory, no WordPress credentials or public files.
		if ( ! @mkdir( $dir, 0700 ) ) {
			return array(
				'success'    => false,
				'local_only' => true,
				'error_code' => 'local_probe_temp_unavailable',
			);
		}

		$env = array(
			'LD_LIBRARY_PATH' => $libdir,
			'PATH'            => '/usr/bin:/bin',
			'LANG'            => 'C',
			'HOME'            => $dir,
			'TMPDIR'          => $dir,
		);

		try {
			$version = self::spawn( array( $binary, '--version' ), $dir, $env, 8, 'version' );
			if ( ! $version['success'] ) {
				return array(
					'success'       => false,
					'local_only'    => true,
					'version_probe' => self::public_result( $version ),
					'raster_probe'  => array( 'status' => 'not_run' ),
					'error_code'    => $version['error_code'],
				);
			}

			// A fixed, local document with no remote assets or JS. This tests
			// the same production sandbox as page capture, without contacting
			// the website or requiring a signed WordPress draft preview.
			$png  = $dir . '/probe.png';
			$url  = 'data:text/html,%3Chtml%3E%3Cbody%3E%3Ch1%3EMCP%20local%20raster%20probe%3C%2Fh1%3E%3C%2Fbody%3E%3C%2Fhtml%3E';
			$argv = array(
				$binary,
				'--headless',
				'--disable-gpu',
				'--disable-dev-shm-usage',
				'--disable-background-networking',
				'--disable-extensions',
				'--no-first-run',
				'--no-default-browser-check',
				'--hide-scrollbars',
				'--force-device-scale-factor=1',
				'--window-size=' . self::WIDTH . ',' . self::HEIGHT,
				'--virtual-time-budget=1000',
				'--user-data-dir=' . $dir . '/profile',
				'--screenshot=' . $png,
				$url,
			);
			$raster = self::spawn( $argv, $dir, $env, 25, 'raster' );
			if ( $raster['success'] ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Reads only the PNG header from an isolated local test file.
				$header     = is_file( $png ) ? @file_get_contents( $png, false, null, 0, 24 ) : false;
				$dimensions = is_string( $header ) && 24 === strlen( $header ) && "\x89PNG\r\n\x1a\n" === substr( $header, 0, 8 )
					? unpack( 'Nwidth/Nheight', substr( $header, 16, 8 ) )
					: false;
				if ( ! is_array( $dimensions ) || self::WIDTH !== (int) $dimensions['width'] || self::HEIGHT !== (int) $dimensions['height'] ) {
					$raster = array(
						'success'    => false,
						'error_code' => 'local_probe_png_invalid',
					);
				}
			}
			return array(
				'success'       => $raster['success'],
				'local_only'    => true,
				'version_probe' => self::public_result( $version ),
				'raster_probe'  => self::public_result( $raster ),
				'error_code'    => $raster['success'] ? null : $raster['error_code'],
				'image_width'   => $raster['success'] ? self::WIDTH : null,
				'image_height'  => $raster['success'] ? self::HEIGHT : null,
			);
		} finally {
			self::remove_private_tree( $dir );
		}
	}

	/**
	 * @param array<int,string>    $argv Local fixed executable and flags.
	 * @param array<string,string> $env  Child-only fixed environment.
	 * @return array{success:bool,error_code:?string}
	 */
	private static function spawn( array $argv, string $dir, array $env, int $timeout, string $label ): array {
		$stderr      = $dir . '/' . $label . '.stderr';
		$stdout      = $dir . '/' . $label . '.stdout';
		$descriptors = array(
			0 => array( 'file', '/dev/null', 'r' ),
			1 => array( 'file', $stdout, 'w' ),
			2 => array( 'file', $stderr, 'w' ),
		);
		$process = false;
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Runs only the fixed bundled executable with array argv; never a shell or requested URL.
			$process = @proc_open( $argv, $descriptors, $pipes, $dir, $env, array( 'bypass_shell' => true ) );
			if ( ! is_resource( $process ) ) {
				return array(
					'success'    => false,
					'error_code' => 'local_process_blocked',
				);
			}
			$start     = microtime( true );
			$exit_code = null;
			$signal    = null;
			$timed_out = false;
			while ( true ) {
				$status = proc_get_status( $process );
				if ( ! $status['running'] ) {
					$exit_code = isset( $status['exitcode'] ) ? (int) $status['exitcode'] : null;
					$signal    = ! empty( $status['signaled'] ) && isset( $status['termsig'] ) ? (int) $status['termsig'] : null;
					break;
				}
				if ( microtime( true ) - $start > $timeout ) {
					$timed_out = true;
					proc_terminate( $process );
					break;
				}
				usleep( 100000 );
			}
			proc_close( $process );
			$process = false;
			if ( $timed_out ) {
				return array(
					'success'    => false,
					'error_code' => 'local_probe_timeout',
				);
			}
			if ( 0 === $exit_code ) {
				return array(
					'success'    => true,
					'error_code' => null,
				);
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Private bounded stderr is only classified in memory, never disclosed or stored.
			$private_stderr = is_file( $stderr ) ? @file_get_contents( $stderr, false, null, 0, 8192 ) : '';
			$failure        = LocalBrowserEngine::classify_startup_failure( is_string( $private_stderr ) ? $private_stderr : '', $exit_code, $signal );
			return array(
				'success'    => false,
				'error_code' => $failure['code'],
			);
		} catch ( \Throwable $throwable ) {
			return array(
				'success'    => false,
				'error_code' => 'local_probe_failed',
			);
		} finally {
			if ( is_resource( $process ) ) {
				proc_terminate( $process );
				proc_close( $process );
			}
		}
	}

	/**
	 * @param array{success:bool,error_code:?string} $result Private probe result.
	 * @return array<string,mixed>
	 */
	private static function public_result( array $result ): array {
		return array(
			'status'     => $result['success'] ? 'passed' : 'failed',
			'error_code' => $result['error_code'],
		);
	}

	/**
	 * Delete only the randomly named private directory this probe created.
	 */
	private static function remove_private_tree( string $path ): void {
		if ( ! is_dir( $path ) || 0 !== strpos( basename( $path ), 'mcp-chromium-probe-' ) || is_link( $path ) ) {
			return;
		}
		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $files as $item ) {
			if ( $item->isDir() && ! $item->isLink() ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Only private short-lived probe directories.
				@rmdir( $item->getPathname() );
			} else {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Only private short-lived probe files.
				@unlink( $item->getPathname() );
			}
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Own randomized probe root.
		@rmdir( $path );
	}

	private function __construct() {
	}
}
