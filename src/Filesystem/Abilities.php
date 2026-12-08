<?php
/**
 * Read-only, uploads-scoped WordPress filesystem MCP abilities.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Filesystem;

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

final class Abilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	private const MAX_FILES = 10000;

	private const MAX_FILE_BYTES = 26214400;

	private const MAX_TEXT_CHUNK = 65536;

	private const MAX_BINARY_CHUNK = 262144;

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		self::register_ability(
			'fs-capabilities',
			__( 'Describe permitted filesystem access', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Read-only description of the protected local uploads file scope; other WordPress paths and write operations are not exposed.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'capabilities' ),
			array( self::class, 'can_inspect' ),
			null
		);
		self::register_ability(
			'fs-list',
			__( 'List safe uploaded files', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Paginated listing under the local WordPress uploads root. Requires manage_options and an exact site ID.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'list_files' ),
			array( self::class, 'can_read_files' ),
			self::input_schema(
				array(
					'path'   => array(
						'type'      => 'string',
						'maxLength' => 512,
						'default'   => '',
					),
					'offset' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'maximum' => 10000,
						'default' => 0,
					),
					'limit'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 50,
					),
				),
				array()
			)
		);
		self::register_ability(
			'fs-stat',
			__( 'Inspect safe uploaded file metadata', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Returns safe file metadata and a bounded SHA-256 for permitted uploads; never follows symlinks.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'stat_file' ),
			array( self::class, 'can_read_files' ),
			self::input_schema(
				array(
					'path' => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 512,
					),
				),
				array( 'path' )
			)
		);
		self::register_ability(
			'fs-read-text',
			__( 'Read a safe uploaded text-file chunk', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Bounded UTF-8 read of approved uploads file types only. Requires exact site ID and manage_options.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'read_text' ),
			array( self::class, 'can_read_files' ),
			self::input_schema(
				array(
					'path'   => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 512,
					),
					'offset' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'length' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_TEXT_CHUNK,
						'default' => 16384,
					),
				),
				array( 'path' )
			)
		);
		self::register_ability(
			'fs-read-chunk',
			__( 'Read a safe uploaded binary chunk', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Base64-encoded bounded binary read of approved media types under local WordPress uploads only.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'read_chunk' ),
			array( self::class, 'can_read_files' ),
			self::input_schema(
				array(
					'path'   => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 512,
					),
					'offset' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'length' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_BINARY_CHUNK,
						'default' => 65536,
					),
				),
				array( 'path' )
			)
		);
	}

	/**
	 * @param array<string, mixed>|null $schema Optional input schema.
	 */
	private static function register_ability(
		string $suffix,
		string $label,
		string $description,
		callable $execute,
		callable $permission,
		?array $schema
	): void {
		$definition = array(
			'label'               => $label,
			'description'         => $description,
			'category'            => self::CATEGORY,
			'execute_callback'    => $execute,
			'permission_callback' => $permission,
			'output_schema'       => array(
				'type'                 => 'object',
				'additionalProperties' => true,
			),
			'meta'                => array(
				'public'       => true,
				'show_in_rest' => false,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool',
				),
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		);

		if ( null !== $schema ) {
			$definition['input_schema'] = $schema;
		}

		wp_register_ability( 'divi5-woocommerce-mcp/' . $suffix, $definition );
	}

	/**
	 * @param array<string, mixed> $additional Extra properties.
	 * @param array<int, string>   $required   Extra required fields.
	 * @return array<string, mixed>
	 */
	private static function input_schema( array $additional, array $required ): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array_merge( array( 'expected_site_id' ), $required ),
			'properties'           => array_merge(
				array(
					'expected_site_id' => array(
						'type'    => 'string',
						'pattern' => '^[a-f0-9]{64}$',
					),
				),
				$additional
			),
		);
	}

	/**
	 * Inspect only the current authenticated user's available access.
	 */
	public static function can_inspect(): bool {
		return DelegatedPermissions::can( 'read' );
	}

	/**
	 * @param array<string, mixed> $input Input including exact target site ID.
	 */
	public static function can_read_files( array $input = array() ): bool {
		return Settings::is_filesystem_reads_enabled() &&
			DelegatedPermissions::can( 'manage_options' ) &&
			SiteIdentity::matches( $input['expected_site_id'] ?? null );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function capabilities(): array {
		if ( ! self::can_inspect() ) {
			return DelegatedPermissions::forbidden();
		}

		$root = SafePaths::uploads_root();

		return array(
			'success'                => true,
			'site_id'                => SiteIdentity::id(),
			'root'                   => 'uploads',
			'root_available'         => null !== $root,
			'feature_enabled'       => Settings::is_filesystem_reads_enabled(),
			'read_allowed'           => null !== $root && Settings::is_filesystem_reads_enabled() && DelegatedPermissions::can( 'manage_options' ),
			'write_allowed'          => false,
			'restricted_to'          => 'local uploads directory inside WordPress root; no symlinks or sensitive paths',
			'max_file_bytes'         => self::MAX_FILE_BYTES,
			'max_text_chunk_bytes'   => self::MAX_TEXT_CHUNK,
			'max_binary_chunk_bytes' => self::MAX_BINARY_CHUNK,
		);
	}

	/**
	 * @param array<string, mixed> $input List options.
	 * @return array<string, mixed>
	 */
	public static function list_files( array $input ): array {
		if ( ! self::can_read_files( $input ) ) {
			return self::denied();
		}

		$relative = isset( $input['path'] ) ? $input['path'] : '';
		$path     = SafePaths::resolve( $relative, 'directory' );
		if ( null === $path ) {
			return self::error( 'invalid_path' );
		}

		$offset = isset( $input['offset'] ) && is_int( $input['offset'] ) ? $input['offset'] : 0;
		$limit  = isset( $input['limit'] ) && is_int( $input['limit'] ) ? $input['limit'] : 50;
		if ( $offset < 0 || $offset > self::MAX_FILES || $limit < 1 || $limit > 100 ) {
			return self::error( 'invalid_pagination' );
		}

		$names = array();
		try {
			$iterator = new \FilesystemIterator( $path, \FilesystemIterator::SKIP_DOTS );
			foreach ( $iterator as $item ) {
				if ( $item->isLink() || SafePaths::sensitive_name( $item->getFilename() ) ) {
					continue;
				}

				$child = (string) $relative;
				$child = '' === $child ? $item->getFilename() : $child . '/' . $item->getFilename();

				if ( ! $item->isDir() && ( ! $item->isFile() ||
					( ! SafePaths::allowed_file( $child, 'text' ) && ! SafePaths::allowed_file( $child, 'binary' ) ) ) ) {
					continue;
				}

				$names[] = $item->getFilename();
				if ( count( $names ) > self::MAX_FILES ) {
					return self::error( 'directory_too_large' );
				}
			}
		} catch ( \Throwable $exception ) {
			return self::error( 'directory_unreadable' );
		}

		sort( $names, SORT_STRING );
		$subset  = array_slice( $names, $offset, $limit );
		$entries = array();

		foreach ( $subset as $name ) {
			$child = '' === $relative ? $name : $relative . '/' . $name;
			$full  = SafePaths::resolve( $child );
			if ( null === $full ) {
				continue;
			}

			$entries[] = array(
				'path' => $child,
				'type' => is_dir( $full ) ? 'directory' : 'file',
				'size' => is_file( $full ) ? (int) filesize( $full ) : null,
			);
		}

		return array(
			'success'     => true,
			'root'        => 'uploads',
			'path'        => $relative,
			'entries'     => $entries,
			'offset'      => $offset,
			'next_offset' => $offset + $limit < count( $names ) ? $offset + $limit : null,
		);
	}

	/**
	 * @param array<string, mixed> $input File path.
	 * @return array<string, mixed>
	 */
	public static function stat_file( array $input ): array {
		if ( ! self::can_read_files( $input ) ) {
			return self::denied();
		}

		$relative = $input['path'] ?? null;
		$full     = SafePaths::resolve( $relative );
		if ( null === $full || ! is_string( $relative ) || '' === $relative ) {
			return self::error( 'invalid_path' );
		}

		$is_directory = is_dir( $full );
		if ( ! $is_directory && ! SafePaths::allowed_file( $relative, 'text' ) && ! SafePaths::allowed_file( $relative, 'binary' ) ) {
			return self::error( 'filetype_denied' );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
		$size = $is_directory ? null : @filesize( $full );
		if ( false === $size ) {
			return self::error( 'file_unreadable' );
		}

		if ( ! $is_directory && $size > self::MAX_FILE_BYTES ) {
			return self::error( 'file_too_large' );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
		$sha = $is_directory ? null : @hash_file( 'sha256', $full );
		if ( ! $is_directory && false === $sha ) {
			return self::error( 'file_unreadable' );
		}

		return array(
			'success' => true,
			'path'    => $relative,
			'type'    => $is_directory ? 'directory' : 'file',
			'size'    => $is_directory ? null : (int) $size,
			'sha256'  => $sha,
		);
	}

	/**
	 * @param array<string, mixed> $input Text chunk arguments.
	 * @return array<string, mixed>
	 */
	public static function read_text( array $input ): array {
		return self::read_file( $input, 'text' );
	}

	/**
	 * @param array<string, mixed> $input Binary chunk arguments.
	 * @return array<string, mixed>
	 */
	public static function read_chunk( array $input ): array {
		return self::read_file( $input, 'binary' );
	}

	/**
	 * @param array<string, mixed> $input Read arguments.
	 * @return array<string, mixed>
	 */
	private static function read_file( array $input, string $kind ): array {
		if ( ! self::can_read_files( $input ) ) {
			return self::denied();
		}

		$relative = $input['path'] ?? null;
		$offset   = $input['offset'] ?? 0;
		$length   = $input['length'] ?? ( 'text' === $kind ? 16384 : 65536 );
		$max      = 'text' === $kind ? self::MAX_TEXT_CHUNK : self::MAX_BINARY_CHUNK;

		if ( ! is_string( $relative ) || ! SafePaths::allowed_file( $relative, $kind ) ||
			! is_int( $offset ) || $offset < 0 || ! is_int( $length ) || $length < 1 || $length > $max ) {
			return self::error( 'invalid_input' );
		}

		$full = SafePaths::resolve( $relative, 'file' );
		if ( null === $full || ! is_readable( $full ) ) {
			return self::error( 'invalid_path' );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
		$size = @filesize( $full );
		if ( false === $size || $size > self::MAX_FILE_BYTES ) {
			return self::error( 'file_too_large_or_unreadable' );
		}

		if ( $offset > $size ) {
			return self::error( 'offset_out_of_range' );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
		$before = @hash_file( 'sha256', $full );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
		$handle = @fopen( $full, 'rb' );
		if ( false === $before || false === $handle ) {
			return self::error( 'file_unreadable' );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
		$original = @stat( $full );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
		$opened   = @fstat( $handle );
		if ( ! is_array( $original ) || ! is_array( $opened ) ||
			$original['dev'] !== $opened['dev'] || $original['ino'] !== $opened['ino'] ||
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
			0 !== @fseek( $handle, $offset, SEEK_SET ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
			fclose( $handle );
			return self::error( 'file_changed' );
		}

		$data = stream_get_contents( $handle, min( $length, $size - $offset ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
		fclose( $handle );

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
		$after = @hash_file( 'sha256', $full );
		if ( false === $data || false === $after || ! hash_equals( $before, $after ) ||
			null === SafePaths::resolve( $relative, 'file' ) ) {
			return self::error( 'file_changed' );
		}

		if ( 'text' === $kind && 1 !== preg_match( '//u', $data ) ) {
			return self::error( 'invalid_utf8_chunk' );
		}

		$next   = $offset + strlen( $data );
		$result = array(
			'success'      => true,
			'path'         => $relative,
			'size'         => (int) $size,
			'offset'       => $offset,
			'next_offset'  => $next,
			'eof'          => $next >= $size,
			'file_sha256'  => $after,
			'chunk_sha256' => hash( 'sha256', $data ),
		);

		if ( 'text' === $kind ) {
			$result['encoding'] = 'utf-8';
			$result['text']     = $data;
		} else {
			$result['encoding']    = 'base64';
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Bounded binary transport and explicit failure handling require PHP file stream primitives.
			$result['data_base64'] = base64_encode( $data );
		}

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function denied(): array {
		return array(
			'success'       => false,
			'error_code'    => 'forbidden_or_site_mismatch',
			'error_message' => 'The user is not authorized or the expected WordPress site identity does not match.',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function error( string $code ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'The filesystem request could not be completed within the permitted local uploads scope.',
		);
	}

	private function __construct() {
	}
}
