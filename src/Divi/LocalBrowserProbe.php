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
			$version = LocalBrowserEngine::run_probe_process( array( $binary, '--version' ), $dir, $env, 8, 'version' );
			if ( ! $version['success'] ) {
				// The production binary already failed before entering the page
				// renderer. Distinguish execution of the packaged GNU loader
				// itself, basic ELF verification, and direct loader invocation.
				// This branch never disables a Chromium sandbox or contacts a URL.
				$loader         = LocalBrowserEngine::bundled_loader_path();
				$loader_version = LocalBrowserEngine::run_probe_process(
					array( $loader, '--version' ),
					$dir,
					$env,
					5,
					'loader-version'
				);
				$loader_elf     = $loader_version['success']
					? LocalBrowserEngine::run_probe_process( array( $loader, '--verify', $binary ), $dir, $env, 5, 'loader-elf' )
					: array(
						'success'    => false,
						'error_code' => 'probe_not_run',
					);
				// Loading dependency records stops BEFORE Chromium's own entry
				// point. This separates missing/invalid shared libraries from
				// crashes occurring during Chromium static initialization.
				$loader_deps = $loader_elf['success']
					? LocalBrowserEngine::run_probe_process(
						array( $loader, '--library-path', $libdir, '--list', $binary ),
						$dir,
						$env,
						6,
						'loader-deps'
					)
					: array(
						'success'    => false,
						'error_code' => 'probe_not_run',
					);
				// Run matched bundled glibc via its bundled loader. This is
				// a fixed, executable-free libc self-report, not page capture.
				$libc_probe    = $loader_version['success'] && is_file( $libdir . '/libc.so.6' )
					? LocalBrowserEngine::run_probe_process(
						array( $loader, '--library-path', $libdir, $libdir . '/libc.so.6' ),
						$dir,
						$env,
						6,
						'libc'
					)
					: array(
						'success'    => false,
						'error_code' => 'probe_not_run',
					);
				$direct_loader = $loader_version['success']
					? LocalBrowserEngine::run_probe_process(
						array( $loader, '--library-path', $libdir, $binary, '--version' ),
						$dir,
						$env,
						8,
						'direct-loader'
					)
					: array(
						'success'    => false,
						'error_code' => 'probe_not_run',
					);
				// Run an additional unmodified, fixed Chrome --version under GNU
				// LD_DEBUG=libs only when the loader verification has passed.
				// The verbose file is private and destroyed; the response exposes
				// only a milestone enum (no paths, URLs or signed draft tokens).
				$loader_trace = $loader_deps['success']
					? LocalBrowserEngine::run_probe_process(
						array( $loader, '--library-path', $libdir, $binary, '--version' ),
						$dir,
						array_merge( $env, array( 'LD_DEBUG' => 'libs' ) ),
						8,
						'loader-trace',
						true
					)
					: array(
						'success'    => false,
						'error_code' => 'probe_not_run',
					);
				// A separate tiny CI-built executable dlopens each fixed SONAME
				// with the same private loader/glibc as Chromium. Unlike the
				// LD_DEBUG trace, this can distinguish a library constructor
				// failure in isolation from a Chromium startup failure.
				// Never substitute these probes for actual browser raster QA.
				$isolated = $loader_deps['success']
					? self::isolated_dlopen_probes( $libdir, $loader, $dir, $env )
					: array( 'helper_integrity' => 'not_checked' );
				// Trace ONLY a second fresh Chromium --version subprocess
				// that belongs to our fixed, bundled helper. An unsupported
				// ptrace policy is an honest "denied", never a bypass.
				$rip = $loader_deps['success']
					? self::capture_sigtrap_offset( $libdir, $loader, $dir, $env )
					: array( 'status' => 'not_run' );
				// Unlike ptrace, GNU loader audit can run on restricted hosts,
				// though it instruments startup and may affect its behavior.
				$audit = $loader_deps['success']
					? self::capture_sigtrap_audit( $libdir, $loader, $binary, $dir, $env )
					: array( 'status' => 'not_run' );
				// Separate diagnostic Chromium --version subprocess, never
				// real page raster or WordPress runtime.
				$mmap  = $loader_deps['success']
					? self::capture_chromium_mmap( $libdir, $loader, $binary, $dir, $env )
					: array( 'status' => 'not_run' );
				$scope = ! $loader_version['success'] ? 'private_loader_startup_failed'
					: ( ! $loader_elf['success'] ? 'elf_verification_failed'
						: ( ! $loader_deps['success'] ? 'elf_dependency_resolution_failed'
							: ( ! $libc_probe['success'] ? 'private_glibc_self_test_failed'
								: ( $direct_loader['success'] ? 'kernel_interpreter_launch_differs'
									: 'chromium_startup_after_loader_resolution' ) ) ) );
				return array(
					'success'                 => false,
					'local_only'              => true,
					'version_probe'           => self::public_result( $version ),
					'loader_version_probe'    => self::public_result( $loader_version ),
					'loader_elf_probe'        => self::public_result( $loader_elf ),
					'loader_deps_probe'       => self::public_result( $loader_deps ),
					'libc_probe'              => self::public_result( $libc_probe ),
					'direct_loader_probe'     => self::public_result( $direct_loader ),
					'loader_trace_probe'      => self::public_result( $loader_trace ),
					'isolated_library_probes' => $isolated,
					'sigtrap_instruction'     => $rip,
					'sigtrap_loader_audit'    => $audit,
					'mmap_interposition'      => $mmap,
					'raster_probe'            => array( 'status' => 'not_run' ),
					'failure_scope'           => $scope,
					'hosting_constraints'     => self::hosting_constraints(),
					'error_code'              => $version['error_code'],
				);
			}

			// A fixed, local document with no remote assets or JS. This tests
			// the same production sandbox as page capture, without contacting
			// the website or requiring a signed WordPress draft preview.
			$png    = $dir . '/probe.png';
			$url    = 'data:text/html,%3Chtml%3E%3Cbody%3E%3Ch1%3EMCP%20local%20raster%20probe%3C%2Fh1%3E%3C%2Fbody%3E%3C%2Fhtml%3E';
			$argv   = array(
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
			$raster = LocalBrowserEngine::run_probe_process( $argv, $dir, $env, 25, 'raster' );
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
	 * Run fixed library constructor tests, using a build-time compiled
	 * diagnostic helper from the official ZIP and its matching private glibc.
	 * The helper, its manifest, and each target SONAME must pass SHA-256 checks
	 * before any process is started. Never accept caller paths or parameters.
	 *
	 * @param string               $libdir Bundled runtime path.
	 * @param string               $loader Bundled GNU loader path.
	 * @param string               $scratch Private, randomized directory.
	 * @param array<string,string> $env Isolated browser environment.
	 * @return array<string,mixed>
	 */
	private static function isolated_dlopen_probes( string $libdir, string $loader, string $scratch, array $env ): array {
		$result        = array(
			'helper_integrity' => 'not_available',
			'address_space'    => array( 'status' => 'not_run' ),
			'gpg_error'        => array( 'status' => 'not_run' ),
			'gcrypt'           => array( 'status' => 'not_run' ),
			'glib'             => array( 'status' => 'not_run' ),
			'systemd'          => array( 'status' => 'not_run' ),
			'dbus'             => array( 'status' => 'not_run' ),
		);
		$manifest_file = $libdir . '/manifest.json';
		$helper        = $libdir . '/mcp-loader-dlopen-probe';
		if ( ! is_file( $manifest_file ) || is_link( $manifest_file ) || ! is_file( $helper ) || is_link( $helper ) ) {
			return $result;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded trusted release manifest only.
		$json = @file_get_contents( $manifest_file, false, null, 0, 262144 );
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) || ! isset( $data['diagnostic_probe'], $data['libraries'] )
			|| ! is_array( $data['diagnostic_probe'] ) || ! is_array( $data['libraries'] )
		) {
			return $result;
		}
		$record = $data['diagnostic_probe'];
		$digest = $record['sha256'] ?? null;
		$bytes  = $record['bytes'] ?? null;
		if ( 'mcp-loader-dlopen-probe' !== ( $record['name'] ?? null )
			|| ! is_string( $digest ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $digest )
			|| ! is_int( $bytes ) || $bytes < 4096 || $bytes > 262144 || filesize( $helper ) !== $bytes
		) {
			$result['helper_integrity'] = 'mismatch';
			return $result;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Hash only the fixed bundled helper, never an externally chosen binary.
		$actual = @hash_file( 'sha256', $helper );
		if ( ! is_string( $actual ) || ! hash_equals( $digest, $actual ) ) {
			$result['helper_integrity'] = 'mismatch';
			return $result;
		}
		$result['helper_integrity'] = 'verified';
		$result['static_linkage']   = self::public_linkage( $data );

		$targets = array(
			'gpg_error' => array( 'gpg-error', 'libgpg-error.so.0' ),
			'gcrypt'    => array( 'gcrypt', 'libgcrypt.so.20' ),
			'glib'      => array( 'glib', 'libglib-2.0.so.0' ),
			'systemd'   => array( 'systemd', 'libsystemd.so.0' ),
			'dbus'      => array( 'dbus', 'libdbus-1.so.3' ),
		);
		foreach ( $targets as $name => $target ) {
			$soname = $target[1];
			$file   = $libdir . '/' . $soname;
			$hash   = $data['libraries'][ $soname ]['sha256'] ?? null;
			if ( ! is_string( $hash ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $hash )
				|| ! is_file( $file ) || is_link( $file )
			) {
				continue;
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixed allowlisted and release-manifest-pinned bundled library.
			$got = @hash_file( 'sha256', $file );
			if ( ! is_string( $got ) || ! hash_equals( $hash, $got ) ) {
				continue;
			}
			$probe           = LocalBrowserEngine::run_probe_process(
				array( $loader, '--library-path', $libdir, $helper, $target[0] ),
				$scratch,
				$env,
				5,
				'isolated-' . $target[0]
			);
			$result[ $name ] = self::public_result( $probe );
		}

		// Diagnostic-only: fixed, anonymous PROT_NONE mmap reservations.
		// No physical pages are touched, and each mapping is immediately
		// removed. Run exclusively after the helper SHA-256 was verified.
		$mem_run = LocalBrowserEngine::run_probe_process(
			array( $loader, '--library-path', $libdir, $helper, 'address-space' ),
			$scratch,
			$env,
			5,
			'isolated-address-space'
		);
		if ( $mem_run['success'] ) {
			$file = $scratch . '/isolated-address-space.stdout';
			if ( is_file( $file ) && ! is_link( $file ) && filesize( $file ) <= 512 ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded private output of release-pinned fixed helper.
				$line = @file_get_contents( $file, false, null, 0, 512 );

				$result['address_space'] = is_string( $line )
					? self::public_address_space_probe( trim( $line ) )
					: array( 'status' => 'invalid_output' );
			}
		} else {
			$result['address_space'] = array(
				'status'                   => 'probe_failed',
				'error_code' => (string) ( $mem_run['error_code'] ?? 'local_probe_failed' ),
			);
		}
		return $result;
	}

	/**
	 * Parse only an allowlisted, bounded output from the fixed-address-size
	 * helper; never expose raw host limits, paths, errno text or memory data.
	 *
	 * @param string $line Private helper output.
	 * @return array<string,string>
	 */
	private static function public_address_space_probe( string $line ): array {
		$limit   = '(unlimited|error|under_256m|256m_to_8g|8g_to_16g|16g_to_32g|32g_to_64g|64g_plus)';
		$state   = '(ok|enomem|denied|einval|other|unmap_error)';
		$pattern = '/^MCPMEM1 as ' . $limit . ' data ' . $limit
			. ' r32 ' . $state . ' r16 ' . $state . ' r256 ' . $state . ' rhard ' . $limit . '$/D';
		if ( 1 !== preg_match( $pattern, $line, $match ) ) {
			return array( 'status' => 'invalid_output' );
		}
		return array(
			'status'                   => 'completed',
			'rlimit_as_bucket'         => $match[1],
			'rlimit_data_bucket'       => $match[2],
			'reserve_32g'              => $match[3],
			'reserve_16g'              => $match[4],
			'reserve_256m'             => $match[5],
			'rlimit_as_hard_bucket'    => $match[6],
			'method'                   => 'mmap_prot_none_immediate_munmap',
		);
	}

	/**
	 * Run a hash-verified tool that traces exclusively its own freshly
	 * forked, fixed Chromium --version child. No external PID, URL, shell,
	 * browser flag or host debugging executable may be supplied. The result
	 * is a file-relative ELF offset, not a raw ASLR address or stack dump.
	 *
	 * @param string               $libdir Packed runtime directory.
	 * @param string               $loader Private bundled GNU loader.
	 * @param string               $scratch One-use private scratch directory.
	 * @param array<string,string> $env Minimal browser environment.
	 * @return array<string,mixed>
	 */
	private static function capture_sigtrap_offset( string $libdir, string $loader, string $scratch, array $env ): array {
		$result        = array(
			'status'                   => 'not_available',
			'helper_integrity' => 'not_available',
		);
		$helper        = $libdir . '/mcp-chromium-rip-probe';
		$manifest_file = $libdir . '/manifest.json';
		if ( ! is_file( $helper ) || is_link( $helper )
			|| ! is_file( $manifest_file ) || is_link( $manifest_file )
		) {
			return $result;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded release-time manifest only.
		$raw      = @file_get_contents( $manifest_file, false, null, 0, 262144 );
		$manifest = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$meta     = is_array( $manifest ) ? ( $manifest['diagnostic_tracer'] ?? null ) : null;
		if ( ! is_array( $meta ) || ! isset( $manifest['libraries'] )
			|| ! is_array( $manifest['libraries'] )
		) {
			return $result;
		}
		$sha   = $meta['sha256'] ?? null;
		$bytes = $meta['bytes'] ?? null;
		if ( 'mcp-chromium-rip-probe' !== ( $meta['name'] ?? null )
			|| ! is_string( $sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $sha )
			|| ! is_int( $bytes ) || $bytes < 4096 || $bytes > 262144
			|| filesize( $helper ) !== $bytes
		) {
			$result['helper_integrity'] = 'mismatch';
			return $result;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixed allowlisted, manifest-pinned release helper.
		$got = @hash_file( 'sha256', $helper );
		if ( ! is_string( $got ) || ! hash_equals( $sha, $got ) ) {
			$result['helper_integrity'] = 'mismatch';
			return $result;
		}
		$result['helper_integrity'] = 'verified';

		$run = LocalBrowserEngine::run_probe_process(
			array( $loader, '--library-path', $libdir, $helper ),
			$scratch,
			$env,
			8,
			'rip-trace'
		);
		if ( ! $run['success'] ) {
			$result['status']     = 'probe_failed';
			$result['error_code'] = (string) ( $run['error_code'] ?? 'local_probe_failed' );
			return $result;
		}
		$output = $scratch . '/rip-trace.stdout';
		if ( ! is_file( $output ) || is_link( $output ) || filesize( $output ) > 256 ) {
			$result['status'] = 'invalid_output';
			return $result;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Strictly parsed fixed helper output, private scratch file.
		$line = @file_get_contents( $output, false, null, 0, 256 );
		return is_string( $line )
			? self::public_sigtrap_offset( trim( $line ), $manifest, $libdir )
			: array(
				'status'                   => 'invalid_output',
				'helper_integrity' => 'verified',
			);
	}

	/**
	 * Parse only the intentionally finite format emitted by the fixed tracer.
	 * Never return absolute RIP, host paths, raw /proc maps or stderr.
	 *
	 * @param string               $line Tracer output from private scratch.
	 * @param array<string,mixed>  $manifest Trusted packaged manifest.
	 * @param string               $libdir Trusted packaged library directory.
	 * @return array<string,mixed>
	 */
	private static function public_sigtrap_offset( string $line, array $manifest, string $libdir ): array {
		$result  = array(
			'status'                   => 'invalid_output',
			'helper_integrity' => 'verified',
		);
		$allowed = array(
			'fork_failed',
			'ptrace_denied',
			'exec_failed',
			'wait_failed',
			'timed_out',
			'child_exited',
			'child_signaled',
			'registers_unavailable',
			'continue_failed',
		);
		if ( 1 === preg_match( '/^MCPTRAP1 ([a-z_]{3,30})$/D', $line, $match )
			&& in_array( $match[1], $allowed, true )
		) {
			$result['status'] = $match[1];
			return $result;
		}
		if ( 1 !== preg_match( '/^MCPTRAP1 trap ([a-zA-Z0-9._+~-]{1,95}) (unknown|[a-f0-9]{1,16}) (-?[0-9]{1,6}) ([01])$/D', $line, $parts ) ) {
			return $result;
		}
		$result['status']        = 'captured_unmapped';
		$result['signal_code']   = max( -65535, min( 65535, (int) $parts[3] ) );
		$result['int3_adjusted'] = '1' === $parts[4];
		$module                  = $parts[1];
		$offset                  = $parts[2];
		$libraries               = $manifest['libraries'] ?? array();
		if ( 'unknown' === $offset || ! is_array( $libraries ) ) {
			return $result;
		}
		if ( 'chrome-headless-shell' === $module ) {
			$result['status']           = 'captured';
			$result['module']           = $module;
			$result['file_offset']      = '0x' . $offset;
			$result['module_integrity'] = 'runtime_binary';
			return $result;
		}
		$expected = $libraries[ $module ]['sha256'] ?? null;
		$target   = $libdir . '/' . $module;
		if ( ! is_string( $expected ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $expected )
			|| ! is_file( $target ) || is_link( $target )
		) {
			return $result;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Only verify fixed, manifest-listed soname returned by the trusted tracer.
		$actual = @hash_file( 'sha256', $target );
		if ( ! is_string( $actual ) || ! hash_equals( $expected, $actual ) ) {
			$result['module_integrity'] = 'mismatch';
			return $result;
		}
		$result['status']           = 'captured';
		$result['module']           = $module;
		$result['file_offset']      = '0x' . $offset;
		$result['module_integrity'] = 'verified';
		return $result;
	}


	/**
	 * Hash-verified --version-only executable mmap/mmap64 tracing.
	 * The GNU loader --preload flag applies only to this one child.
	 * Hidden glibc calls and direct syscalls are NOT intercepted.
	 *
	 * @return array<string,mixed>
	 */
	private static function capture_chromium_mmap( string $libdir, string $loader, string $binary, string $scratch, array $env ): array {
		$result        = array(
			'status'           => 'not_available',
			'helper_integrity' => 'not_available',
			'instrumented'     => true,
		);
		$probe         = $libdir . '/mcp-chromium-mmap-probe.so';
		$manifest_file = $libdir . '/manifest.json';
		if ( ! is_file( $probe ) || is_link( $probe )
			|| ! is_file( $manifest_file ) || is_link( $manifest_file )
		) {
			return $result;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Trusted, locally packaged release manifest only.
		$raw      = @file_get_contents( $manifest_file, false, null, 0, 262144 );
		$manifest = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$meta     = is_array( $manifest ) ? ( $manifest['diagnostic_mmap'] ?? null ) : null;
		if ( ! is_array( $meta )
			|| 'mcp-chromium-mmap-probe.so' !== ( $meta['name'] ?? null )
			|| ! is_string( $meta['sha256'] ?? null )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $meta['sha256'] )
			|| ! is_int( $meta['bytes'] ?? null )
			|| $meta['bytes'] < 4096 || $meta['bytes'] > 262144
			|| filesize( $probe ) !== $meta['bytes']
		) {
			$result['helper_integrity'] = 'mismatch';
			return $result;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Hash the fixed packaged diagnostic DSO.
		$actual = @hash_file( 'sha256', $probe );
		if ( ! is_string( $actual ) || ! hash_equals( $meta['sha256'], $actual ) ) {
			$result['helper_integrity'] = 'mismatch';
			return $result;
		}
		$result['helper_integrity'] = 'verified';

		$run = LocalBrowserEngine::run_probe_process(
			array( $loader, '--preload', $probe, '--library-path', $libdir, $binary, '--version' ),
			$scratch,
			$env,
			8,
			'mmap-trace'
		);

		$result['version_probe'] = self::public_result( $run );

		$log = $scratch . '/mmap-trace.stderr';
		if ( ! is_file( $log ) || is_link( $log ) ) {
			$result['status'] = 'not_captured';
			return $result;
		}
		$size   = filesize( $log );
		$offset = is_int( $size ) ? max( 0, $size - 32768 ) : 0;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Private bounded stderr, parsed to enums then removed.
		$tail = @file_get_contents( $log, false, null, $offset, 32768 );
		if ( ! is_string( $tail ) ) {
			$result['status'] = 'not_captured';
			return $result;
		}
		// Only disclose release-defined enums; never raw stderr.
		return array_merge( $result, self::public_mmap_trace( $tail ) );
	}

	/**
	 * Strictly reduce private diagnostics to allowlisted size/errno enums.
	 * No addresses, arbitrary sizes, paths or raw stderr survive.
	 *
	 * @return array<string,mixed>
	 */
	private static function public_mmap_trace( string $private_log ): array {
		$loaded  = 1 === preg_match( '/(?:^|\n)MCPMMAP1 ready(?:\r?\n|$)/', $private_log );
		$matches = array();
		preg_match_all(
			'/^MCPMMAP1 (mmap|mmap64) (exact32g|exact16g|exact256m|ge32g|16to32g|256mto16g) (ok|enomem|denied|einval|other)\r?$/m',
			$private_log,
			$matches,
			PREG_SET_ORDER
		);
		$events = array();
		foreach ( array_slice( $matches, 0, 48 ) as $parts ) {
			$events[] = array(
				'call'    => $parts[1],
				'size'    => $parts[2],
				'outcome' => $parts[3],
			);
		}
		return array(
			'status'            => ! empty( $events )
				? ( $loaded ? 'captured' : 'captured_before_constructor' )
				: ( $loaded ? 'no_calls_observed' : 'hook_not_loaded' ),
			'intercepted_count' => count( $events ),
			'events_capped'     => count( $matches ) >= 48,
			'events'            => array_slice( $events, -24 ),
			'limitation'        => 'exported_libc_symbols_only',
		);
	}

	/**
	 * Hash-verified GNU ld.so audit module intercepts SIGTRAP before static
	 * library constructors without ptrace. It is an instrumented comparison,
	 * not proof of the unmodified Chromium instruction.
	 *
	 * @param string               $libdir Bundled runtime.
	 * @param string               $loader Private ELF loader.
	 * @param string               $binary Fixed bundled Chromium executable.
	 * @param string               $scratch One-use private scratch directory.
	 * @param array<string,string> $env Isolated environment.
	 * @return array<string,mixed>
	 */
	private static function capture_sigtrap_audit( string $libdir, string $loader, string $binary, string $scratch, array $env ): array {
		$result = array(
			'status'                   => 'not_available',
			'audit_integrity' => 'not_available',
			'instrumented'    => true,
		);

		$module_file   = $libdir . '/mcp-chromium-audit-probe.so';
		$manifest_file = $libdir . '/manifest.json';
		if ( ! is_file( $module_file ) || is_link( $module_file )
			|| ! is_file( $manifest_file ) || is_link( $manifest_file )
		) {
			return $result;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded trusted release manifest only.
		$raw      = @file_get_contents( $manifest_file, false, null, 0, 262144 );
		$manifest = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$meta     = is_array( $manifest ) ? ( $manifest['diagnostic_audit'] ?? null ) : null;
		if ( ! is_array( $meta ) || ! isset( $manifest['libraries'] )
			|| ! is_array( $manifest['libraries'] )
		) {
			return $result;
		}
		$sha   = $meta['sha256'] ?? null;
		$bytes = $meta['bytes'] ?? null;
		if ( 'mcp-chromium-audit-probe.so' !== ( $meta['name'] ?? null )
			|| ! is_string( $sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $sha )
			|| ! is_int( $bytes ) || $bytes < 4096 || $bytes > 262144
			|| filesize( $module_file ) !== $bytes
		) {
			$result['audit_integrity'] = 'mismatch';
			return $result;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Hash only the fixed release-manifest-pinned audit module.
		$actual = @hash_file( 'sha256', $module_file );
		if ( ! is_string( $actual ) || ! hash_equals( $sha, $actual ) ) {
			$result['audit_integrity'] = 'mismatch';
			return $result;
		}

		$result['audit_integrity'] = 'verified';

		$run = LocalBrowserEngine::run_probe_process(
			array( $loader, '--audit', $module_file, '--library-path', $libdir, $binary, '--version' ),
			$scratch,
			$env,
			8,
			'audit-trace'
		);

		$stderr = $scratch . '/audit-trace.stderr';
		if ( ! is_file( $stderr ) || is_link( $stderr ) ) {
			$result['status'] = 'not_captured';
			return $result;
		}
		$bytes  = filesize( $stderr );
		$offset = is_int( $bytes ) ? max( 0, $bytes - 8192 ) : 0;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Private bounded stderr; never expose raw trace.
		$tail = @file_get_contents( $stderr, false, null, $offset, 8192 );
		if ( ! is_string( $tail ) ) {
			$result['status'] = 'not_captured';
			return $result;
		}
		$classified = self::public_audit_trap( $tail, $manifest, $libdir );

		$classified['loader_timeline'] = self::public_audit_timeline( $tail, $manifest );

		$classified['audit_integrity'] = 'verified';
		$classified['instrumented']    = true;
		$classified['probe_completed'] = (bool) $run['success'];
		return $classified;
	}

	/**
	 * Accept only a bounded marker from the fixed GNU audit module, validate
	 * the reported DSO against the trusted release manifest, and discard all
	 * host paths, raw registers, stderr and unverified module offsets.
	 *
	 * @param string              $private_log Bounded private stderr.
	 * @param array<string,mixed> $manifest Trusted official ZIP manifest.
	 * @param string              $libdir Trusted packed library directory.
	 * @return array<string,mixed>
	 */
	private static function public_audit_trap( string $private_log, array $manifest, string $libdir ): array {
		$result = array( 'status' => 'not_captured' );
		$detail = 1 === preg_match(
			'/(?:^|\n)MCPFAULT4 trap ([a-zA-Z0-9._+~-]{1,95}) ([a-f0-9]{1,16}) (kernel|breakpoint|single_step|user|other) ([a-f0-9]{1,3}) ([a-zA-Z0-9._+~-]{1,95}) (loader|audit|browser|file|vdso|stack|pseudo|anonymous|other|unmatched|denied) ([a-zA-Z0-9._+~-]{1,95}) ([a-f0-9]{1,16}) (preinit|before_preinit)(?:\r?\n|$)/',
			$private_log,
			$found
		);
		$modern = $detail || 1 === preg_match(
			'/(?:^|\n)MCPAUDIT2 trap ([a-zA-Z0-9._+~-]{1,95}) ([a-f0-9]{1,16}) (kernel|breakpoint|single_step|user|other) ([a-f0-9]{1,3}) ([a-zA-Z0-9._+~-]{1,95})(?:\r?\n|$)/',
			$private_log,
			$found
		);
		if ( ! $modern && 1 !== preg_match( '/(?:^|\n)MCPAUDIT1 trap ([a-zA-Z0-9._+~-]{1,95}) ([a-f0-9]{1,16})(?:\r?\n|$)/', $private_log, $found ) ) {
			return $result;
		}

		$result['status'] = 'captured_unmapped';
		$module           = $found[1];
		$vma              = $found[2];
		$libraries        = $manifest['libraries'] ?? array();
		if ( ! is_array( $libraries ) ) {
			return $result;
		}

		if ( $modern ) {
			$result['signal_kind']      = $found[3];
			$result['registered_elves'] = min( 128, (int) hexdec( $found[4] ) );
			$result['capture_source']   = 'unknown' === $module ? 'no_tracked_elf_match' : 'mapped_unverified';

			$last = $found[5];
			if ( isset( $libraries[ $last ] ) && is_array( $libraries[ $last ] ) ) {
				// Loader registration order does NOT prove execution order.
				$result['last_registered_elf'] = $last;
			}
		}

		if ( $detail ) {
			$result['loader_milestone'] = 'preinit' === $found[9] ? 'program_preinit_reached' : 'before_program_preinit';
			$result['fault_map_type']   = $found[6];
			$result['fault_map_status'] = 'not_verified';
			if ( 'browser' === $found[6] && 'chrome-headless-shell' === $found[7] ) {
				// Fixed basename from /proc maps; main link_map must ALSO
				// agree before disclosing the unrelocated instruction VMA.
				$result['fault_map_status'] = 'browser_basename_only';
			}
			$mapped_name   = $found[7];
			$mapped_offset = $found[8];
			$mapped_meta   = $libraries[ $mapped_name ]['sha256'] ?? null;
			$mapped_file   = $libdir . '/' . $mapped_name;
			if ( in_array( $found[6], array( 'file', 'loader' ), true )
				&& is_string( $mapped_meta ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $mapped_meta )
				&& is_file( $mapped_file ) && ! is_link( $mapped_file )
			) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Verify only trusted packaged ELF, never paths from the signal or caller.
				$actual = @hash_file( 'sha256', $mapped_file );
				if ( is_string( $actual ) && hash_equals( $mapped_meta, $actual ) ) {
					$result['fault_map_status']      = 'packaged_candidate';
					$result['fault_map_module']      = $mapped_name;
					$result['fault_map_file_offset'] = '0x' . $mapped_offset;
					// Matching basename + manifest hash of the packaged file
					// does not prove the mapped image came from that path.
				} else {
					$result['fault_map_status'] = 'mismatch';
				}
			}
		}

		// GNU ld.so gives the program's base-namespace link_map an EMPTY
		// l_name. The audit module registers that PIE object as a role
		// marker instead of dropping it (the beta104 blind spot). A second
		// signal-time /proc/self/maps mapping must independently identify
		// the fixed browser basename, or we expose no instruction offset.
		if ( 'main-program' === $module ) {
			$result['capture_source'] = 'main_link_map_candidate';
			if ( $detail && 'browser' === $found[6] && 'chrome-headless-shell' === $found[7] ) {
				$result['status']                = 'captured_main_candidate';
				$result['module']                = 'chrome-headless-shell';
				$result['posttrap_elf_vma']      = '0x' . $vma;
				$result['fault_map_file_offset'] = '0x' . $found[8];
				$result['fault_map_status']      = 'main_link_map_and_browser_map_agree';
				$result['module_integrity']      = 'loader_runtime_identity_not_hash';
				$result['capture_source']        = 'main_program_elf';
			}
			return $result;
		}

		if ( 'chrome-headless-shell' === $module ) {
			$result['status']           = 'captured';
			$result['module']           = $module;
			$result['posttrap_elf_vma'] = '0x' . $vma;
			$result['module_integrity'] = 'runtime_binary';
			if ( $modern ) {
				$result['capture_source'] = 'browser_elf';
			}
			return $result;
		}

		$expected = $libraries[ $module ]['sha256'] ?? null;
		$target   = $libdir . '/' . $module;
		if ( ! is_string( $expected ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $expected )
			|| ! is_file( $target ) || is_link( $target )
		) {
			return $result;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Verify only trusted manifest-listed local SONAME.
		$actual = @hash_file( 'sha256', $target );
		if ( ! is_string( $actual ) || ! hash_equals( $expected, $actual ) ) {
			$result['module_integrity'] = 'mismatch';
			return $result;
		}

		$result['status']           = 'captured';
		$result['module']           = $module;
		$result['posttrap_elf_vma'] = '0x' . $vma;
		$result['module_integrity'] = 'verified';
		if ( $modern ) {
			$result['capture_source'] = 'bundled_verified';
		}
		return $result;
	}

	/**
	 * Bounded, ordered loader milestones immediately before the audited trap.
	 * Never return raw logs, paths, arguments or untrusted image names.
	 *
	 * @param string              $private_log Private capped stderr tail.
	 * @param array<string,mixed> $manifest Trusted package manifest.
	 * @return array<string,mixed>
	 */
	private static function public_audit_timeline( string $private_log, array $manifest ): array {
		$result    = array(
			'events'        => array(),
			'events_capped' => false,
		);
		$libraries = $manifest['libraries'] ?? array();
		if ( ! is_array( $libraries ) ) {
			return $result;
		}
		$count = preg_match_all(
			'/^MCPSTEP4 ([a-f0-9]{1,8}) (handler|objopen|activity|preinit) ([a-zA-Z0-9._+~-]{1,95})\r?$/m',
			$private_log,
			$matches,
			PREG_SET_ORDER
		);
		if ( ! is_int( $count ) || 0 === $count ) {
			return $result;
		}
		foreach ( array_slice( $matches, -24 ) as $match ) {
			$phase = $match[2];
			$name  = $match[3];
			if ( ( 'handler' === $phase && 'installed' !== $name )
				|| ( 'preinit' === $phase && 'reached' !== $name )
				|| ( 'activity' === $phase && ! in_array( $name, array( 'add', 'consistent', 'delete' ), true ) )
			) {
				continue;
			}
			if ( 'objopen' === $phase && ! isset( $libraries[ $name ] ) && 'chrome-headless-shell' !== $name && 'main-program' !== $name ) {
				$name = 'unverified';
			}
			$result['events'][] = array(
				'stage'  => $phase,
				'image'  => $name,
				'serial' => (int) hexdec( $match[1] ),
			);
		}
		$result['events_capped'] = 24 <= count( $result['events'] );
		return $result;
	}

	/**
	 * Reveal only build-time ELF DT_NEEDED requirements of bundled code.
	 * This data is NOT an observed function call or an error stack.
	 *
	 * @param array<string,mixed> $manifest Validated bundled manifest.
	 * @return array<string,mixed>
	 */
	private static function public_linkage( array $manifest ): array {
		$default = array(
			'source'                => 'not_available',
			'direct_requesters'     => array(),
			'chromium_static_chain' => array(),
		);
		$graph   = $manifest['diagnostic_linkage'] ?? null;
		$libs    = $manifest['libraries'] ?? null;
		if ( ! is_array( $graph ) || ! is_array( $libs )
			|| 'elf-dt-needed-v1' !== ( $graph['format'] ?? null )
			|| 'libgpg-error.so.0' !== ( $graph['target'] ?? null )
		) {
			return $default;
		}
		$allowed = array_fill_keys( array_keys( $libs ), true );

		$allowed['chrome-headless-shell'] = true;

		$result = array(
			'source'                => 'elf_dt_needed',
			'direct_requesters'     => array(),
			'chromium_static_chain' => array(),
		);
		foreach ( array( 'direct_requesters', 'chromium_static_chain' ) as $field ) {
			$names = $graph[ $field ] ?? array();
			if ( ! is_array( $names ) ) {
				continue;
			}
			foreach ( array_slice( $names, 0, 16 ) as $name ) {
				if ( ! is_string( $name )
					|| ( 'chrome-headless-shell' !== $name && 1 !== preg_match( '/^lib[A-Za-z0-9._+~-]{1,95}\\.so(?:\\.[0-9]{1,4}){0,4}$/D', $name ) )
					|| ! isset( $allowed[ $name ] )
				) {
					continue;
				}
				$result[ $field ][] = $name;
			}
		}
		$chain = $result['chromium_static_chain'];
		if ( ! empty( $chain ) && ( 'chrome-headless-shell' !== $chain[0] || 'libgpg-error.so.0' !== end( $chain ) ) ) {
			$result['chromium_static_chain'] = array();
		}
		return $result;
	}

	/**
	 * Read only fixed, local kernel capability indicators; never raw files.
	 * These describe the PHP worker, not necessarily Chromium's child sandbox,
	 * so they are observational hints and never interpreted as root cause.
	 *
	 * @return array<string,mixed>
	 */
	public static function hosting_constraints(): array {
		$result = array(
			'php_process_functions' => function_exists( 'proc_open' ) && function_exists( 'proc_get_status' ) && function_exists( 'proc_terminate' ),
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Only checks the fixed PHP system scratch directory, never a user path.
			'php_scratch_writable'  => is_writable( sys_get_temp_dir() ),
			'php_seccomp_mode'      => null,
			'php_no_new_privs'      => null,
			'kernel_userns_enabled' => null,
			'interpretation'        => 'Observed PHP worker indicators only, not a Chromium child diagnosis or evidence of any specific SIGTRAP root cause.',
		);
		if ( 'Linux' !== php_uname( 's' ) ) {
			return $result;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded, fixed local Linux procfs path only; no request-controlled path or raw output.
		$status = is_readable( '/proc/self/status' ) ? @file_get_contents( '/proc/self/status', false, null, 0, 8192 ) : false;
		if ( is_string( $status ) ) {
			$parsed                     = self::parse_proc_status( $status );
			$result['php_seccomp_mode'] = $parsed['seccomp'];
			$result['php_no_new_privs'] = $parsed['no_new_privs'];
		}
		// Linux optionally exposes this sysctl; no request data, writes, URL
		// access or process launch. Treat missing/unreadable as unknown.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Read only fixed kernel user-namespace toggle; never return contents.
		$userns = is_readable( '/proc/sys/kernel/unprivileged_userns_clone' ) ? @file_get_contents( '/proc/sys/kernel/unprivileged_userns_clone', false, null, 0, 16 ) : false;
		if ( is_string( $userns ) && in_array( trim( $userns ), array( '0', '1' ), true ) ) {
			$result['kernel_userns_enabled'] = '1' === trim( $userns );
		}
		return $result;
	}

	/**
	 * @return array{seccomp:?int,no_new_privs:?bool}
	 */
	private static function parse_proc_status( string $status ): array {
		$out = array(
			'seccomp'      => null,
			'no_new_privs' => null,
		);
		if ( 1 === preg_match( '/^Seccomp:\s*([012])\s*$/m', $status, $matches ) ) {
			$out['seccomp'] = (int) $matches[1];
		}
		if ( 1 === preg_match( '/^NoNewPrivs:\s*([01])\s*$/m', $status, $matches ) ) {
			$out['no_new_privs'] = '1' === $matches[1];
		}
		return $out;
	}

	/**
	 * @param array{success:bool,error_code:?string} $result Private probe result.
	 * @return array<string,mixed>
	 */
	private static function public_result( array $result ): array {
		$public = array(
			'status'                   => $result['success'] ? 'passed' : ( 'probe_not_run' === ( $result['error_code'] ?? null ) ? 'not_run' : 'failed' ),
			'error_code'     => $result['error_code'],
			'stderr_present' => isset( $result['stderr_present'] ) ? (bool) $result['stderr_present'] : null,
		);
		if ( isset( $result['loader_stage'] ) ) {
			// Defense in depth: no dynamically generated values leave the
			// private probe, even if a future trace parser changes behavior.
			$allowed                = array(
				'entrypoint_reached',
				'program_initialization',
				'shared_library_initialization',
				'no_loader_milestone',
			);
			$public['loader_stage'] = in_array( $result['loader_stage'], $allowed, true ) ? $result['loader_stage'] : 'no_loader_milestone';
		}
		if ( isset( $result['loader_details'] ) && is_array( $result['loader_details'] ) ) {
			$details = $result['loader_details'];
			$events  = array( 'none', 'library_init', 'program_init', 'handoff' );
			$origins = array( 'unknown', 'bundled', 'system_or_external' );
			$checks  = array( 'not_checked', 'verified', 'mismatch' );
			$name    = $details['last_library'] ?? 'unidentified';
			$name    = is_string( $name ) && ( 'unidentified' === $name || 1 === preg_match( '/^(?:lib|ld-linux-)[A-Za-z0-9._+~-]{1,95}\\.so(?:\\.[0-9]{1,4}){0,4}$/D', $name ) )
				? $name : 'unidentified';

			$public['loader_details'] = array(
				'last_event'         => in_array( $details['last_event'] ?? null, $events, true ) ? $details['last_event'] : 'none',
				'last_library'       => $name,
				'library_origin'     => in_array( $details['library_origin'] ?? null, $origins, true ) ? $details['library_origin'] : 'unknown',
				'library_integrity'  => in_array( $details['library_integrity'] ?? null, $checks, true ) ? $details['library_integrity'] : 'not_checked',
				'trace_tail_cropped' => true === ( $details['trace_tail_cropped'] ?? false ),
			);
		}
		return $public;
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
