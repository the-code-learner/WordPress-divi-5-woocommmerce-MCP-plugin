<?php
/**
 * Site-bound, explicitly enabled MCP Base64 media upload Abilities.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Filesystem;

final class UploadAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
		ManagedUpload::hooks();
	}

	public static function register_abilities(): void {
		self::register(
			'fs-upload-start',
			__( 'Start a managed media upload', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Begin a 15-minute site-bound image upload for the current authorized WordPress administrator; requires explicit uploads opt-in.', 'mcp-bridge-for-divi-woocommerce' ),
			array( ManagedUpload::class, 'start' ),
			self::start_schema()
		);
		self::register(
			'fs-upload-chunk',
			__( 'Append a managed media upload chunk', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Append a Base64 chunk up to 64 KiB to the current user’s own session with exact byte offset and SHA-256.', 'mcp-bridge-for-divi-woocommerce' ),
			array( ManagedUpload::class, 'append' ),
			self::chunk_schema()
		);
		self::register(
			'fs-upload-commit',
			__( 'Commit a verified managed image upload', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Verify total length, SHA-256 and actual image format before creating a new public media file without overwriting existing files.', 'mcp-bridge-for-divi-woocommerce' ),
			array( ManagedUpload::class, 'commit' ),
			self::session_schema()
		);
		self::register(
			'fs-upload-abort',
			__( 'Abort a managed image upload', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Discard only the current authenticated WordPress user’s uncommitted managed media upload session.', 'mcp-bridge-for-divi-woocommerce' ),
			array( ManagedUpload::class, 'abort' ),
			self::session_schema()
		);
	}

	/**
	 * @param array<string, mixed> $schema Required input schema.
	 */
	private static function register(
		string $name,
		string $label,
		string $description,
		callable $execute,
		array $schema
	): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/' . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'execute_callback'    => $execute,
				'permission_callback' => array( ManagedUpload::class, 'can_upload' ),
				'input_schema'        => $schema,
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'required'             => array( 'success' ),
					'properties'           => array(
						'success' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'mcp'          => array(
						'public' => true,
						'type'   => 'tool',
					),
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => false,
					),
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $properties Additional fields.
	 * @param array<int, string>   $required   Additional required fields.
	 * @return array<string, mixed>
	 */
	private static function schema( array $properties, array $required ): array {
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
				$properties
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function start_schema(): array {
		return self::schema(
			array(
				'filename'        => array(
					'type'      => 'string',
					'maxLength' => 66,
				),
				'total_bytes'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => ManagedUpload::MAX_FILE_BYTES,
				),
				'expected_sha256' => array(
					'type'    => 'string',
					'pattern' => '^[a-f0-9]{64}$',
				),
			),
			array( 'filename', 'total_bytes', 'expected_sha256' )
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function chunk_schema(): array {
		return self::schema(
			array(
				'upload_id'     => array(
					'type'    => 'string',
					'pattern' => '^[a-f0-9]{32}$',
				),
				'offset'        => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => ManagedUpload::MAX_FILE_BYTES,
				),
				'data_base64'   => array(
					'type'      => 'string',
					'minLength' => 4,
					'maxLength' => 87384,
				),
				'chunk_sha256'  => array(
					'type'    => 'string',
					'pattern' => '^[a-f0-9]{64}$',
				),
			),
			array( 'upload_id', 'offset', 'data_base64', 'chunk_sha256' )
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function session_schema(): array {
		return self::schema(
			array(
				'upload_id' => array(
					'type'    => 'string',
					'pattern' => '^[a-f0-9]{32}$',
				),
			),
			array( 'upload_id' )
		);
	}

	private function __construct() {
	}
}
