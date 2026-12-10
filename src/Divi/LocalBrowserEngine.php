<?php
/**
 * Local, bundled Chromium headless screenshot engine.
 *
 * The browser process executes on the same host as this WordPress plugin.
 * There are no SaaS endpoints, browser API keys, external screenshots, or
 * browser-side screen-sharing permissions. If the host forbids local process
 * execution, the engine truthfully remains unavailable.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class LocalBrowserEngine implements ScreenshotEngineInterface {
	/** @var string */
	private $binary;

	/**
	 * @param string|null $binary An absolute path for test injection only.
	 */
	public function __construct( ?string $binary = null ) {
		$this->binary = null !== $binary ? $binary : self::bundled_binary_path();
	}

	/**
	 * Do not replace an explicitly installed on-host custom engine.
	 *
	 * @param mixed                $existing Existing screenshot engine.
	 * @param array<string, mixed> $context  WordPress post metadata.
	 * @return ScreenshotEngineInterface|null
	 */
	public static function register( $existing, array $context = array() ): ?ScreenshotEngineInterface {
		if ( $existing instanceof ScreenshotEngineInterface ) {
			return $existing;
		}
		// WordPress ZIP extraction can strip executable bits. Repair the
		// fixed, trusted bundled executable on first use, without admin setup.
		self::prepare_bundled_binary();
		$engine = new self();
		return ( '' !== $engine->binary && ! is_link( $engine->binary ) && $engine->is_available() ) ? $engine : null;
	}

	public function id(): string {
		return 'wordpress-bundled-chromium';
	}

	public function is_available(): bool {
		return function_exists( 'proc_open' )
			&& function_exists( 'proc_get_status' )
			&& function_exists( 'proc_terminate' )
			&& '' !== $this->binary
			&& is_file( $this->binary )
			&& is_executable( $this->binary )
			&& ( self::bundled_binary_path() !== $this->binary || LocalElfInterpreter::matches( $this->binary, self::bundled_loader_path() ) );
	}

	/**
	 * A Chrome for Testing headless-shell binary is bundled in the *official*
	 * release ZIP. Never search PATH, accept an MCP-supplied executable, or
	 * download runnable code at screenshot request time.
	 */
	public static function bundled_binary_path(): string {
		if ( ! defined( 'DIVI5_WC_MCP_FILE' ) || ! function_exists( 'plugin_dir_path' ) ) {
			return '';
		}
		$os   = php_uname( 's' );
		$arch = php_uname( 'm' );
		if ( 'Linux' !== $os ) {
			return '';
		}
		if ( in_array( $arch, array( 'x86_64', 'amd64' ), true ) ) {
			return plugin_dir_path( DIVI5_WC_MCP_FILE ) . 'browser/chrome-headless-shell-linux64/chrome-headless-shell';
		}
		if ( in_array( $arch, array( 'aarch64', 'arm64' ), true ) ) {
			return plugin_dir_path( DIVI5_WC_MCP_FILE ) . 'browser/chrome-headless-shell-linux-arm64/chrome-headless-shell';
		}
		return '';
	}

	/**
	 * Absolute on-host directory containing the build-time-packaged libraries.
	 * The path is derived exclusively from the trusted bundled executable.
	 */
	public static function bundled_library_path(): string {
		$binary = self::bundled_binary_path();
		return '' !== $binary ? dirname( $binary ) . '/runtime-libs' : '';
	}

	/**
	 * Matching Ubuntu 22.04 GNU ELF interpreter packaged with Chromium.
	 * This interpreter is run only in a child process; WordPress itself
	 * continues using the hosting system's loader and glibc.
	 */
	public static function bundled_loader_path(): string {
		$library_dir = self::bundled_library_path();
		return '' !== $library_dir ? $library_dir . '/ld-linux-x86-64.so.2' : '';
	}

	/**
	 * Supply the ELF loader with trusted bundled system libraries for Chromium
	 * only. Do not change the PHP/WordPress process environment using putenv().
	 * Without the directory, return the native host environment (beta5
	 * compatibility) so the engine still classifies startup failures.
	 *
	 * @return array<string,string>|null
	 */
	private function runtime_environment( string $scratch_dir ): ?array {
		$library_dir = dirname( $this->binary ) . '/runtime-libs';
		if ( self::bundled_binary_path() !== $this->binary
			|| ! is_dir( $library_dir )
			|| is_link( $library_dir )
			|| ! is_file( $library_dir . '/manifest.json' )
		) {
			return null;
		}
		return array(
			'LD_LIBRARY_PATH' => $library_dir,
			'PATH'            => '/usr/bin:/bin',
			'HOME'            => $scratch_dir,
			'TMPDIR'          => $scratch_dir,
			'LANG'            => 'C',
		);
	}

	/**
	 * WordPress archive extraction can clear executable bits. Restore only the
	 * fixed, trusted browser binary bundled inside this plugin; never chmod a
	 * path supplied by a user, an MCP request, or a plugin filter.
	 */
	public static function prepare_bundled_binary(): bool {
		$binary = self::bundled_binary_path();
		$loader = self::bundled_loader_path();
		if ( ! self::ensure_bundled_executable( $binary ) || ! self::ensure_bundled_executable( $loader )
			|| ( ! LocalElfInterpreter::matches( $binary, $loader ) && ! LocalElfInterpreter::bind( $binary, $loader ) )
		) {
			return false;
		}
		// A previously bound executable can already be in use; avoid reopening
		// it for writing (Linux ETXTBSY). Crashpad is its own ELF executable.
		// Patch only its
		// trusted interpreter slot, never paths provided by an MCP request.
		$helper = dirname( $binary ) . '/chrome_crashpad_handler';
		return ! is_file( $helper ) || ( self::ensure_bundled_executable( $helper ) && ( LocalElfInterpreter::matches( $helper, $loader ) || LocalElfInterpreter::bind( $helper, $loader ) ) );
	}

	/**
	 * Restore executable permissions only for two fixed, trusted files inside
	 * this plugin package. Never accept a path from an MCP caller or filter.
	 */
	private static function ensure_bundled_executable( string $path ): bool {
		if ( '' === $path || ! is_file( $path ) || is_link( $path ) ) {
			return false;
		}
		if ( is_executable( $path ) ) {
			return true;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Only checks trusted installed plugin binaries.
		if ( ! function_exists( 'chmod' ) || ! is_writable( $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Re-enable executable bit only for the two fixed trusted local Chromium/loader files.
		@chmod( $path, 0755 );
		clearstatcache( true, $path );
		return is_executable( $path );
	}

	/**
	 * Diagnostics are data-only; never reveal filesystem paths or page URLs.
	 *
	 * @return array<string, mixed>
	 */
	public static function diagnostics(): array {
		$binary          = self::bundled_binary_path();
		$process_allowed = function_exists( 'proc_open' ) && function_exists( 'proc_get_status' ) && function_exists( 'proc_terminate' );
		$binary_bundled  = '' !== $binary && is_file( $binary ) && ! is_link( $binary );
		$binary_runnable = $binary_bundled && is_executable( $binary );
		$libdir          = self::bundled_library_path();
		$portable        = '' !== $libdir && ! is_link( $libdir ) && is_file( $libdir . '/manifest.json' ) && is_file( $libdir . '/libnss3.so' );
		$loader          = self::bundled_loader_path();
		$private_loader  = '' !== $loader && ! is_link( $loader ) && is_file( $loader );
		$loader_runnable = $private_loader && is_executable( $loader );
		$private_glibc   = $portable && is_file( $libdir . '/libc.so.6' ) && is_file( $libdir . '/libm.so.6' );
		$interpreter_set = $binary_bundled && $loader_runnable && LocalElfInterpreter::matches( $binary, $loader );
		$reason          = ! $process_allowed ? 'php_process_disabled' : ( ! $binary_bundled ? 'bundled_binary_missing' : ( ! $binary_runnable ? 'executable_permission_denied' : ( ! $private_loader ? 'private_glibc_loader_missing' : ( ! $loader_runnable ? 'private_glibc_loader_not_executable' : ( ! $private_glibc ? 'private_glibc_missing' : ( ! $interpreter_set ? 'elf_interpreter_unbound' : 'ready_for_render_test' ) ) ) ) ) );
		return array(
			'local_only'         => true,
			'reason'             => $reason,
			'platform'           => PHP_OS_FAMILY,
			'architecture'       => php_uname( 'm' ),
			'process_allowed'    => $process_allowed,
			'binary_bundled'     => $binary_bundled,
			'binary_runnable'    => $binary_runnable,
			'portable_libraries' => $portable,
			'private_glibc'      => $private_glibc,
			'private_loader'     => $private_loader,
			'interpreter_bound'  => $interpreter_set,
			'loader_runnable'    => $loader_runnable,
			'supports_png'       => true,
			'supports_jpeg'      => false,
			'supports_full_page' => false,
		);
	}

	/**
	 * Map private Chromium stderr to a small, non-sensitive failure category.
	 * Raw stderr may contain the signed draft-preview URL, so never return,
	 * log, persist or echo it. Pattern matches never become output fields.
	 *
	 * @param string   $stderr    At most the first 8 KiB of a private log.
	 * @param int|null $exit_code Browser process exit status, if known.
	 * @return array{code:string,message:string}
	 */
	/**
	 * Classify locally observed browser startup failures using only fixed,
	 * privacy-safe enums. Never return stdout, stderr, URL, paths or filenames.
	 *
	 * @param string   $stderr    Private bounded browser stderr prefix.
	 * @param int|null $exit_code Browser child process exit code.
	 * @param int|null $signal    Kernel signal from proc_get_status, if any.
	 * @return array{code:string,message:string}
	 */
	public static function classify_startup_failure( string $stderr, ?int $exit_code = null, ?int $signal = null ): array {
		$error = strtolower( substr( $stderr, 0, 8192 ) );
		if ( false !== strpos( $error, 'no usable sandbox' )
			|| false !== strpos( $error, 'failed to move to new namespace' )
			|| false !== strpos( $error, 'failed to enter new namespace' )
			|| false !== strpos( $error, 'namespace sandbox' )
			|| false !== strpos( $error, 'sandbox_linux.cc' )
			|| ( false !== strpos( $error, 'running as root without' ) && false !== strpos( $error, 'sandbox' ) )
			|| ( false !== strpos( $error, 'operation not permitted' ) && ( false !== strpos( $error, 'namespace' ) || false !== strpos( $error, 'sandbox' ) || false !== strpos( $error, 'zygote' ) ) )
		) {
			return array(
				'code'    => 'local_sandbox_blocked',
				'message' => 'The hosting kernel blocked Chromium sandbox or user namespaces. Screenshot capture remains disabled; no unsafe sandbox bypass was attempted.',
			);
		}
		if ( ( false !== strpos( $error, 'seccomp' ) && ( false !== strpos( $error, 'denied' ) || false !== strpos( $error, 'blocked' ) || false !== strpos( $error, 'operation not permitted' ) ) )
			|| false !== strpos( $error, 'bad system call' )
			|| false !== strpos( $error, 'sigsys' ) ) {
			return array(
				'code'    => 'local_seccomp_blocked',
				'message' => 'The Chromium process encountered a system-call restriction on this host. Its sandbox was not disabled.',
			);
		}
		if ( false !== strpos( $error, 'error while loading shared libraries' )
			|| false !== strpos( $error, 'cannot open shared object file' )
			|| false !== strpos( $error, 'shared library not found' )
		) {
			return array(
				'code'    => 'local_shared_library_missing',
				'message' => self::missing_library_message( $stderr ),
			);
		}
		if ( false !== strpos( $error, 'glibc_' ) && false !== strpos( $error, 'not found' ) ) {
			return array(
				'code'    => 'local_libc_incompatible',
				'message' => 'The hosting operating system provides an older GLIBC runtime than the bundled Chromium binary requires.',
			);
		}
		if ( false !== strpos( $error, 'invalid file descriptor to icu data' ) || false !== strpos( $error, 'icudtl.dat' ) ) {
			return array(
				'code'    => 'local_icu_initialization_failed',
				'message' => 'Chromium could not initialize its bundled ICU data in the local server process.',
			);
		}
		if ( false !== strpos( $error, 'exec format error' ) || false !== strpos( $error, 'cannot execute binary file' ) ) {
			return array(
				'code'    => 'local_binary_incompatible',
				'message' => 'The bundled Chromium executable is incompatible with the hosting architecture or executable format.',
			);
		}
		if ( false !== strpos( $error, 'permission denied' ) && ( false !== strpos( $error, 'chrome' ) || false !== strpos( $error, 'headless' ) ) ) {
			return array(
				'code'    => 'local_execution_denied',
				'message' => 'The host denied execution of the bundled browser or access to a required local resource.',
			);
		}
		if ( false !== strpos( $error, 'chrome_crashpad_handler' ) || false !== strpos( $error, 'crashpad' ) ) {
			return array(
				'code'    => 'local_crashpad_failed',
				'message' => 'The bundled Chromium crash handler could not initialize on the WordPress host.',
			);
		}
		if ( false !== strpos( $error, 'failed to create a thread' ) || false !== strpos( $error, 'pthread_create' ) || false !== strpos( $error, 'resource temporarily unavailable' ) ) {
			return array(
				'code'    => 'local_process_limit',
				'message' => 'The hosting account blocked Chromium from creating the processes or threads needed to render.',
			);
		}
		if ( false !== strpos( $error, 'check failed:' ) || false !== strpos( $error, 'fatal:' ) ) {
			return array(
				'code'    => 'local_browser_assertion_failed',
				'message' => 'The local Chromium program reported a fatal internal assertion before producing an image.',
			);
		}

		// Prefer the actual process signal to an encoded exit status. These
		// numbers are POSIX/Linux signal identifiers, never user-controlled.
		// A signal alone does not establish a definitive root cause.
		if ( null !== $signal && $signal >= 1 && $signal <= 64 ) {
			$signals = array(
				4  => array( 'local_browser_sigill', 'Chromium terminated with SIGILL (illegal CPU instruction); check processor compatibility.' ),
				5  => array( 'local_browser_sigtrap', 'Chromium terminated with SIGTRAP (trace/breakpoint trap); the precise internal cause is not available.' ),
				6  => array( 'local_browser_sigabrt', 'Chromium terminated with SIGABRT after a process abort.' ),
				7  => array( 'local_browser_sigbus', 'Chromium terminated with SIGBUS (memory access failure).' ),
				9  => array( 'local_browser_sigkill', 'Chromium was terminated by SIGKILL; host resource or process limits may be involved.' ),
				11 => array( 'local_browser_sigsegv', 'Chromium terminated with SIGSEGV (memory access failure).' ),
				31 => array( 'local_seccomp_blocked', 'Chromium received SIGSYS; this can indicate a system-call sandbox or seccomp restriction.' ),
			);
			if ( isset( $signals[ $signal ] ) ) {
				return array(
					'code'    => $signals[ $signal ][0],
					'message' => $signals[ $signal ][1],
				);
			}
			return array(
				'code'    => 'local_browser_signaled',
				'message' => sprintf( 'The on-host Chromium process terminated with POSIX signal %d; no raw private logs were exposed.', $signal ),
			);
		}

		// Exit status 128+signal is a useful diagnostic only when PHP did
		// not provide a direct signal. Do not interpret an arbitrary status
		// outside this narrowly defined set as a kernel signal.
		if ( null !== $exit_code && $exit_code >= 132 && $exit_code <= 159 ) {
			$encoded_signal = $exit_code - 128;
			if ( in_array( $encoded_signal, array( 4, 5, 6, 7, 9, 11, 31 ), true ) ) {
				return self::classify_startup_failure( '', null, $encoded_signal );
			}
		}

		$stderr_state = '' === trim( $error ) ? 'empty' : 'present';
		return array(
			'code'    => 'local_browser_failed',
			'message' => ( null !== $exit_code && $exit_code >= 0 && $exit_code <= 255 )
				? sprintf( 'The on-host browser exited without a PNG (exit status %d; private stderr: %s but unclassified).', $exit_code, $stderr_state )
				: sprintf( 'The on-host browser exited without a PNG (exit status unavailable; private stderr: %s but unclassified).', $stderr_state ),
		);
	}

	/**
	 * Expose a safe SONAME from the ELF loader (e.g. libnss3.so), never a
	 * filesystem path or the raw stderr, which can include a signed preview.
	 */
	public static function missing_library_message( string $stderr ): string {
		$default = 'The local Chromium browser could not load a required Linux shared library; bundled dependency compatibility needs inspection.';
		if ( 1 !== preg_match(
			'/error while loading shared libraries:\s*(lib[A-Za-z0-9._+~-]{1,60}\.so(?:\.[0-9]{1,3}){0,3}):/i',
			substr( $stderr, 0, 8192 ),
			$matches
		) ) {
			return $default;
		}
		// Defense in depth: a legitimate ELF SONAME never contains an URL,
		// query string, directory separator, whitespace or control characters.
		return sprintf( 'The on-host browser needs %s; the bundled runtime or host does not provide it.', $matches[1] );
	}

	/**
	 * Execute local headless Chromium and return real CSS/JS-rendered PNG bytes.
	 * This first implementation supports fixed viewport PNGs. Unsupported
	 * JPEG/full-page requests return a truthful machine-readable error.
	 *
	 * @param array<string, mixed> $request Validated WordPress-renderer request.
	 * @return array<string, mixed>
	 */
	public function render( array $request ): array {
		if ( ! $this->is_available() ) {
			return self::failure( 'render_engine_unavailable', 'The on-host Chromium binary is absent or PHP cannot launch local processes.' );
		}
		if ( ! empty( $request['full_page'] ) ) {
			return self::failure( 'full_page_not_supported', 'The bundled local Chromium CLI currently supports fixed-viewport screenshots only.' );
		}
		if ( 'png' !== ( $request['format'] ?? 'png' ) ) {
			return self::failure( 'image_format_not_supported', 'The bundled local Chromium CLI currently supports PNG output only.' );
		}
		$url = isset( $request['url'] ) && is_string( $request['url'] ) ? $request['url'] : '';
		if ( ! self::is_same_site_url( $url ) ) {
			return self::failure( 'invalid_internal_page_url', 'Only HTTPS URLs from this WordPress site are accepted.' );
		}
		$width   = isset( $request['width'] ) ? (int) $request['width'] : 0;
		$height  = isset( $request['height'] ) ? (int) $request['height'] : 0;
		$timeout = isset( $request['timeout_seconds'] ) ? (int) $request['timeout_seconds'] : 30;
		$limit   = isset( $request['max_bytes'] ) ? (int) $request['max_bytes'] : 26214400;
		if ( $width < 240 || $width > 4096 || $height < 100 || $height > 8192 || $timeout < 1 || $timeout > 60 || $limit < 100 || $limit > 26214400 ) {
			return self::failure( 'invalid_renderer_request', 'Screenshot viewport or execution limits are invalid.' );
		}

		$parent = rtrim( sys_get_temp_dir(), DIRECTORY_SEPARATOR );
		try {
			$random = bin2hex( random_bytes( 12 ) );
		} catch ( \Throwable $throwable ) {
			return self::failure( 'render_failed', 'Unable to create isolated screenshot temporary files.' );
		}
		$dir = $parent . DIRECTORY_SEPARATOR . 'mcp-chromium-' . $random;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private 0700 scratch directory must be created atomically without WordPress filesystem credentials.
		if ( ! mkdir( $dir, 0700 ) ) {
			return self::failure( 'render_failed', 'Unable to create an isolated browser working directory.' );
		}

		$png     = $dir . '/shot.png';
		$profile = $dir . '/profile';
		$stdout  = $dir . '/stdout.log';
		$stderr  = $dir . '/stderr.log';
		$argv    = array(
			$this->binary,
			'--headless',
			'--disable-gpu',
			'--disable-dev-shm-usage',
			'--disable-background-networking',
			'--disable-extensions',
			'--no-first-run',
			'--no-default-browser-check',
			'--hide-scrollbars',
			'--force-device-scale-factor=1',
			'--window-size=' . $width . ',' . $height,
			'--virtual-time-budget=2000',
			'--user-data-dir=' . $profile,
			'--screenshot=' . $png,
			$url,
		);
		// The ELF PT_INTERP was safely bound to our private loader at plugin
		// installation/startup. Launch the REAL Chromium program so all
		// child processes, ICU data and /proc/self/exe resolve correctly.
		$descriptors = array(
			0 => array( 'file', '/dev/null', 'r' ),
			1 => array( 'file', $stdout, 'w' ),
			2 => array( 'file', $stderr, 'w' ),
		);

		$process = false;
		try {
			// PHP 7.4+ array argv: never invoke the shell or interpolate a URL.
			$process = @proc_open( $argv, $descriptors, $pipes, $dir, $this->runtime_environment( $dir ), array( 'bypass_shell' => true ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Required only to run bundled on-host Chromium with safe argv.
			if ( ! is_resource( $process ) ) {
				return self::failure( 'local_process_blocked', 'This hosting account does not allow the bundled browser to start.' );
			}
			$started   = microtime( true );
			$timed_out = false;
			$exit_code = null;
			$signal    = null;
			while ( true ) {
				$status = proc_get_status( $process );
				if ( ! $status['running'] ) {
					$exit_code = isset( $status['exitcode'] ) ? (int) $status['exitcode'] : null;
					$signal    = ! empty( $status['signaled'] ) && isset( $status['termsig'] ) ? (int) $status['termsig'] : null;
					break;
				}
				if ( microtime( true ) - $started > $timeout ) {
					$timed_out = true;
					proc_terminate( $process );
					break;
				}
				usleep( 100000 );
			}
			proc_close( $process );
			$process = false;

			if ( $timed_out ) {
				return self::failure( 'render_timeout', 'The locally running browser exceeded the screenshot time limit.' );
			}
			if ( ! is_file( $png ) || ! is_readable( $png ) ) {
				// Chromium stderr contains a signed draft-preview URL and private
				// file paths. Read only a bounded prefix in memory, classify it
				// using fixed enums and delete the log in the finally block.
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Private bounded local diagnostic file, never returned as text.
				$private_stderr = is_file( $stderr ) ? file_get_contents( $stderr, false, null, 0, 8192 ) : '';
				$diagnostic     = self::classify_startup_failure( is_string( $private_stderr ) ? $private_stderr : '', $exit_code, $signal );
				return self::failure( $diagnostic['code'], $diagnostic['message'] );
			}
			$size = filesize( $png );
			if ( ! is_int( $size ) || $size < 24 || $size > $limit ) {
				return self::failure( 'render_output_invalid', 'The on-host browser returned missing or oversized image data.' );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- This is a private local PNG file, not a remote URL.
			$image = file_get_contents( $png );
			if ( ! is_string( $image ) || 0 !== strpos( $image, "\x89PNG\r\n\x1a\n" ) ) {
				return self::failure( 'render_output_invalid', 'The locally rendered file is not a PNG image.' );
			}
			return array(
				'success'       => true,
				'image_data'    => $image,
				'render_method' => $this->id(),
			);
		} catch ( \Throwable $throwable ) {
			return self::failure( 'render_failed', 'The local Chromium process encountered a rendering error.' );
		} finally {
			if ( is_resource( $process ) ) {
				proc_terminate( $process );
				proc_close( $process );
			}
			foreach ( array( $png, $stdout, $stderr ) as $file ) {
				if ( is_file( $file ) ) {
					@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Best effort cleanup of private short-lived browser files.
				}
			}
			self::remove_tree( $profile );
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Best effort private scratch cleanup.
		}
	}

	/**
	 * @param array<int,string>    $argv Local fixed executable and flags.
	 * @param array<string,string> $env  Child-only fixed environment.
	 * @param bool                 $trace_loader Only for the fixed, admin-only GNU loader trace; never returns raw trace text.
	 * @return array<string,mixed>
	 */
	public static function run_probe_process( array $argv, string $dir, array $env, int $timeout, string $label, bool $trace_loader = false ): array {
		$stderr      = $dir . '/' . $label . '.stderr';
		$stdout      = $dir . '/' . $label . '.stdout';
		$descriptors = array(
			0 => array( 'file', '/dev/null', 'r' ),
			1 => array( 'file', $stdout, 'w' ),
			2 => array( 'file', $stderr, 'w' ),
		);
		$process     = false;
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
			$process        = false;
			$loader_stage   = null;
			$loader_details = null;
			if ( $trace_loader && is_file( $stderr ) ) {
				// ld.so LD_DEBUG logs can contain local paths. Inspect only the
				// private last 32 KiB and expose a fixed milestone enum.
				$log_size   = filesize( $stderr );
				$log_offset = is_int( $log_size ) ? max( 0, $log_size - 32768 ) : 0;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded private ld.so trace, redacted to fixed enums.
				$log_tail       = @file_get_contents( $stderr, false, null, $log_offset, 32768 );
				$trace          = is_string( $log_tail ) ? $log_tail : '';
				$loader_stage   = self::classify_loader_trace( $trace );
				$loader_details = self::inspect_trusted_loader_trace( $trace, is_int( $log_size ) && $log_size > 32768 );
			}
			if ( $timed_out ) {
				$result = array(
					'success'    => false,
					'error_code' => 'local_probe_timeout',
				);
				if ( null !== $loader_stage ) {
					$result['loader_stage']   = $loader_stage;
					$result['loader_details'] = $loader_details;
				}
				return $result;
			}
			if ( 0 === $exit_code ) {
				$result = array(
					'success'    => true,
					'error_code' => null,
				);
				if ( null !== $loader_stage ) {
					$result['loader_stage']   = $loader_stage;
					$result['loader_details'] = $loader_details;
				}
				return $result;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Private bounded stderr is only classified in memory, never disclosed or stored.
			$private_stderr = is_file( $stderr ) ? @file_get_contents( $stderr, false, null, 0, 8192 ) : '';
			$safe_stderr    = is_string( $private_stderr ) ? $private_stderr : '';
			$failure        = self::classify_startup_failure( $safe_stderr, $exit_code, $signal );
			$result         = array(
				'success'        => false,
				'error_code'     => $failure['code'],
				'stderr_present' => '' !== trim( $safe_stderr ),
			);
			if ( null !== $loader_stage ) {
				$result['loader_stage']   = $loader_stage;
				$result['loader_details'] = $loader_details;
			}
			return $result;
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
	 * Inspect GNU ld.so LD_DEBUG=libs output without exposing paths, process
	 * arguments or any raw trace content. A handoff proves that ld.so finished
	 * initialization; it does not prove Chrome's sandbox can run.
	 */
	public static function classify_loader_trace( string $private_log ): string {
		if ( false !== strpos( $private_log, 'transferring control:' ) ) {
			return 'entrypoint_reached';
		}
		if ( false !== strpos( $private_log, 'initialize program:' ) ) {
			return 'program_initialization';
		}
		if ( false !== strpos( $private_log, 'calling init:' ) ) {
			return 'shared_library_initialization';
		}
		return 'no_loader_milestone';
	}


	/**
	 * Find the last shared-library initialization marker emitted by GNU ld.so.
	 * Return a library name ONLY if it appears in the trusted, packaged
	 * manifest, and explicitly distinguish bundled from host library origins.
	 *
	 * The last "calling init:" line is a timing clue, NOT proof that the
	 * named library caused SIGTRAP. Never expose the original paths or logs.
	 *
	 * @param string $log        Private bounded LD_DEBUG trace tail.
	 * @param bool   $truncated  Whether older log lines were discarded.
	 * @return array<string,mixed>
	 */
	public static function inspect_trusted_loader_trace( string $log, bool $truncated = false ): array {
		$libdir        = self::bundled_library_path();
		$manifest_path = '' === $libdir ? '' : $libdir . '/manifest.json';
		$manifest      = array();
		if ( '' !== $manifest_path && ! is_link( $manifest_path ) && is_file( $manifest_path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded trusted on-disk release manifest, not an external source.
			$json = @file_get_contents( $manifest_path, false, null, 0, 262144 );
			$data = is_string( $json ) ? json_decode( $json, true ) : null;
			if ( is_array( $data ) && isset( $data['libraries'] ) && is_array( $data['libraries'] ) ) {
				$manifest = $data['libraries'];
			}
		}

		$last_event = 'none';
		$markers    = array(
			'library_init' => strrpos( $log, 'calling init:' ),
			'program_init' => strrpos( $log, 'initialize program:' ),
			'handoff'      => strrpos( $log, 'transferring control:' ),
		);
		$position   = -1;
		foreach ( $markers as $event => $offset ) {
			if ( false !== $offset && $offset > $position ) {
				$position   = $offset;
				$last_event = $event;
			}
		}
		$result = array(
			'last_event'         => $last_event,
			'last_library'       => 'unidentified',
			'library_origin'     => 'unknown',
			'library_integrity'  => 'not_checked',
			'trace_tail_cropped' => $truncated,
		);
		// Accept only the fixed GNU loader prefix and a basename from the
		// CI-packaged manifest. Unknown paths/SONAMEs never leave the process.
		if ( 0 === preg_match_all( '/(?:^|\\n)[^\\r\\n]*calling init:\\s+([^\\r\\n]+)/', $log, $matches ) || empty( $matches[1] ) ) {
			return $result;
		}
		$path = trim( (string) end( $matches[1] ) );
		$name = basename( $path );
		if ( 1 !== preg_match( '/^(?:lib|ld-linux-)[A-Za-z0-9._+~-]{1,95}\\.so(?:\\.[0-9]{1,4}){0,4}$/D', $name )
			|| ! array_key_exists( $name, $manifest ) || ! is_array( $manifest[ $name ] )
		) {
			return $result;
		}
		$result['last_library']   = $name;
		$result['library_origin'] = $path === $libdir . '/' . $name ? 'bundled' : 'system_or_external';
		if ( 'bundled' !== $result['library_origin'] ) {
			return $result;
		}
		$expected     = $manifest[ $name ]['sha256'] ?? null;
		$trusted_file = $libdir . '/' . $name;
		if ( ! is_string( $expected ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $expected )
			|| ! is_file( $trusted_file ) || is_link( $trusted_file )
		) {
			return $result;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Hash only one pinned bundled library to diagnose damaged extraction, never user-supplied paths.
		$actual = @hash_file( 'sha256', $trusted_file );

		$result['library_integrity'] = is_string( $actual ) && hash_equals( $expected, $actual ) ? 'verified' : 'mismatch';
		return $result;
	}

	private static function is_same_site_url( string $url ): bool {
		if ( ! function_exists( 'wp_parse_url' ) || ! function_exists( 'home_url' ) ) {
			return false;
		}
		$target = wp_parse_url( $url );
		$home   = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $target ) || ! is_array( $home ) ) {
			return false;
		}
		return 'https' === ( $target['scheme'] ?? null )
			&& 'https' === ( $home['scheme'] ?? null )
			&& isset( $target['host'], $home['host'] )
			&& strtolower( (string) $target['host'] ) === strtolower( (string) $home['host'] )
			&& (int) ( $target['port'] ?? 443 ) === (int) ( $home['port'] ?? 443 )
			&& ! isset( $target['user'] )
			&& ! isset( $target['pass'] )
			&& ! isset( $target['fragment'] );
	}

	private static function remove_tree( string $path ): void {
		if ( ! is_dir( $path ) ) {
			return;
		}
		$root = realpath( $path );
		if ( false === $root || false === strpos( basename( dirname( $root ) ), 'mcp-chromium-' ) ) {
			return;
		}
		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $files as $item ) {
			$name = $item->getPathname();
			if ( $item->isLink() ) {
				@unlink( $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only isolated scratch links.
			} elseif ( $item->isDir() ) {
				@rmdir( $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Delete only isolated scratch dirs.
			} else {
				@unlink( $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only isolated scratch files.
			}
		}
		@rmdir( $root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Delete only isolated scratch root.
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code, string $message ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => $message,
		);
	}
}
