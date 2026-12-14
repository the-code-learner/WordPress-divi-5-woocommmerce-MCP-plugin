<?php
/**
 * Generic Divi runtime bridge abilities.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;

final class RuntimeBridgeAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/divi-runtime-list-registries',
			array(
				'label'               => __( 'List Divi runtime registries', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Discovers runtime registries such as modules, field components, option groups, breakpoints, states, dynamic content capabilities, attribute roots, providers, and layout engines, with schema fingerprints.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'list_registries' ),
				'permission_callback' => array( self::class, 'can_read_runtime' ),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-runtime-describe-registry',
			array(
				'label'               => __( 'Describe Divi runtime registry', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Returns the current entries and evidence for one generic Divi runtime registry. Unknown registries remain explicitly unknown instead of being treated as unsupported.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'describe_registry' ),
				'permission_callback' => array( self::class, 'can_read_runtime' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'registry' ),
					'additionalProperties' => false,
					'properties'           => array(
						'registry' => array(
							'type'    => 'string',
							'pattern' => '^[a-z0-9-]+$',
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-document-native-validate',
			array(
				'label'               => __( 'Validate generic Divi native mutations', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Dry-runs schema/runtime-validated native mutations, including raw set/unset, responsive/state values, module presets, and semantic Custom Attributes, without persistence.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'native_validate' ),
				'permission_callback' => array( self::class, 'can_read_document' ),
				'input_schema'        => self::native_batch_schema(),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-document-native-mutate',
			array(
				'label'               => __( 'Mutate generic Divi native attributes', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Atomically writes only runtime-proven or adapter-proven Divi native paths on draft/pending content, guarded by a snapshot token and block schema validation.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'native_mutate' ),
				'permission_callback' => array( self::class, 'can_mutate_native_document' ),
				'input_schema'        => self::native_batch_schema(),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( false, true, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-screenshot',
			array(
				'label'               => __( 'Capture Divi page screenshot', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Captures real frontend pixels for a WordPress/Divi page at an arbitrary viewport width through a compatible backend raster renderer. It never approximates CSS layout from server-side markup and returns render_engine_unavailable when no real renderer is available.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'screenshot' ),
				'permission_callback' => array( self::class, 'can_read_document' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id', 'width' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'width'      => array(
							'type'    => 'integer',
							'minimum' => 240,
							'maximum' => 4096,
						),
						'full_page'  => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'height'     => array(
							'type'    => array( 'integer', 'null' ),
							'minimum' => 100,
							'maximum' => 8192,
							'default' => null,
						),
						'format'     => array(
							'type'    => 'string',
							'enum'    => array( 'png', 'jpeg' ),
							'default' => 'png',
						),
						'quality'    => array(
							'type'    => array( 'integer', 'null' ),
							'minimum' => 1,
							'maximum' => 100,
							'default' => null,
						),
						'javascript' => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		// First production async capture path: admin only, fixed PNG options.
		wp_register_ability(
			'divi5-woocommerce-mcp/divi-screenshot-start',
			array(
				'label'               => __( 'Start asynchronous Divi PNG capture', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Queues one real Chromium screenshot outside the MCP request. Admin only; returns a job ID, not an image. Poll divi-screenshot-status and retrieve divi-screenshot-result after completion.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'screenshot_start' ),
				'permission_callback' => array( self::class, 'can_start_screenshot_job' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id', 'width' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id'    => array( 'type' => 'integer', 'minimum' => 1 ),
						'width'      => array( 'type' => 'integer', 'minimum' => 240, 'maximum' => 4096 ),
						'height'     => array( 'type' => array( 'integer', 'null' ), 'minimum' => 100, 'maximum' => 8192, 'default' => null ),
						'full_page'  => array( 'type' => 'boolean', 'default' => true ),
						'format'     => array( 'type' => 'string', 'enum' => array( 'png' ), 'default' => 'png' ),
						'javascript' => array( 'type' => 'boolean', 'default' => true ),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( false, false, false ),
			)
		);

		foreach ( array(
			'status' => __( 'Inspect asynchronous PNG capture', 'mcp-bridge-for-divi-woocommerce' ),
			'result' => __( 'Retrieve asynchronous PNG capture', 'mcp-bridge-for-divi-woocommerce' ),
		) as $action => $label ) {
			wp_register_ability(
				'divi5-woocommerce-mcp/divi-screenshot-' . $action,
				array(
					'label'               => $label,
					'description'         => 'Admin-only. Owner and current post permission are checked again. Status is lightweight; result returns validated base64 PNG only after completion. Jobs expire after 15 minutes; the next job replaces the previous result.',
					'category'            => self::CATEGORY,
					'execute_callback'    => array( self::class, 'screenshot_' . $action ),
					'permission_callback' => array( self::class, 'can_run_async_preflight' ),
					'input_schema'        => array(
						'type'                 => 'object',
						'required'             => array( 'job_id' ),
						'additionalProperties' => false,
						'properties'           => array(
							'job_id' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{32}
			array(
				'label'               => __( 'Test detached worker persistence', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Admin-only: start a harmless local detached 3-second worker to test whether Hostinger permits work after the MCP response. Does not launch QEMU or access any page.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'async_preflight_start' ),
				'permission_callback' => array( self::class, 'can_run_async_preflight' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( false, false, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-qemu-async-preflight-status',
			array(
				'label'               => __( 'Inspect detached worker persistence', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Admin-only: check a single opaque detached-worker probe ID. Reports only pending, completed or failure, never process output or local paths.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'async_preflight_status' ),
				'permission_callback' => array( self::class, 'can_run_async_preflight' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'job_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'job_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{32}$',
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-render',
			array(
				'label'               => __( 'Render and inspect Divi document', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Renders a Divi document server-side through WordPress block callbacks, returning HTML metadata, generated classes/IDs, inline CSS, warnings, and optional markup inspection. Browser computed styles are reported separately as unavailable.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'render' ),
				'permission_callback' => array( self::class, 'can_read_document' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id'      => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'include_html' => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'selector'     => array(
							'type'      => 'string',
							'maxLength' => 255,
							'default'   => '',
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function list_registries(): array {
		if ( ! self::can_read_runtime() ) {
			return DelegatedPermissions::forbidden();
		}

		return RuntimeRegistryDiscovery::list_registries();
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function describe_registry( array $input ): array {
		if ( ! self::can_read_runtime() ) {
			return DelegatedPermissions::forbidden();
		}

		return RuntimeRegistryDiscovery::describe_registry( (string) $input['registry'] );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function native_validate( array $input ): array {
		if ( ! self::can_read_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return RuntimeNativeWriter::validate( (int) $input['post_id'], (string) $input['document_token'], (array) $input['operations'] );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function native_mutate( array $input ): array {
		if ( ! self::can_mutate_native_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return RuntimeNativeWriter::mutate( (int) $input['post_id'], (string) $input['document_token'], (array) $input['operations'] );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function screenshot( array $input ): array {
		if ( ! self::can_read_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return ScreenshotRenderer::render(
			(int) $input['post_id'],
			(int) $input['width'],
			! isset( $input['full_page'] ) || true === $input['full_page'],
			isset( $input['height'] ) && is_int( $input['height'] ) ? $input['height'] : null,
			isset( $input['format'] ) && is_string( $input['format'] ) ? $input['format'] : 'png',
			isset( $input['quality'] ) && is_int( $input['quality'] ) ? $input['quality'] : null,
			! isset( $input['javascript'] ) || true === $input['javascript']
		);
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function render( array $input ): array {
		if ( ! self::can_read_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return RuntimeRenderer::render(
			(int) $input['post_id'],
			! isset( $input['include_html'] ) || true === $input['include_html'],
			isset( $input['selector'] ) && is_string( $input['selector'] ) ? $input['selector'] : ''
		);
	}

	/**
	 * Check the delegated MCP permission ceiling and live WordPress privilege.
	 */
	public static function can_start_screenshot_job( array $input ): bool {
		return self::can_run_async_preflight() && self::can_read_document( $input );
	}

	public static function screenshot_start( array $input ): array {
		return self::can_start_screenshot_job( $input )
			? QemuScreenshotJobs::start( $input ) : DelegatedPermissions::forbidden();
	}

	public static function screenshot_status( array $input ): array {
		return self::can_run_async_preflight()
			? QemuScreenshotJobs::status( (string) ( $input['job_id'] ?? '' ) ) : DelegatedPermissions::forbidden();
	}

	public static function screenshot_result( array $input ): array {
		return self::can_run_async_preflight()
			? QemuScreenshotJobs::result( (string) ( $input['job_id'] ?? '' ) ) : DelegatedPermissions::forbidden();
	}

	public static function can_run_async_preflight(): bool {
		return DelegatedPermissions::can( 'manage_options' ) && current_user_can( 'manage_options' );
	}

	public static function async_preflight_start(): array {
		if ( ! self::can_run_async_preflight() ) {
			return DelegatedPermissions::forbidden();
		}
		return QemuAsyncWorkerPreflight::start();
	}

	public static function async_preflight_status( array $input ): array {
		if ( ! self::can_run_async_preflight() ) {
			return DelegatedPermissions::forbidden();
		}
		return QemuAsyncWorkerPreflight::status( (string) ( $input['job_id'] ?? '' ) );
	}

	public static function can_read_runtime(): bool {
		return DelegatedPermissions::can( 'edit_posts' );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 */
	public static function can_read_document( array $input ): bool {
		return DelegatedPermissions::can_edit_post( $input );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 */
	public static function can_mutate_native_document( array $input ): bool {
		return DelegatedPermissions::can_edit_unfiltered_post( $input );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function native_batch_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'post_id', 'document_token', 'operations' ),
			'additionalProperties' => false,
			'properties'           => array(
				'post_id'        => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'document_token' => array(
					'type'    => 'string',
					'pattern' => '^[a-f0-9]{64}$',
				),
				'operations'     => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => 100,
					'items'    => array(
						'type'                 => 'object',
						'required'             => array( 'op', 'handle' ),
						'additionalProperties' => true,
						'properties'           => array(
							'op'          => array(
								'type' => 'string',
								'enum' => array( 'set', 'unset', 'attribute', 'responsive', 'state', 'preset' ),
							),
							'handle'      => array(
								'type'      => 'string',
								'minLength' => 1,
							),
							'native_path' => array( 'type' => 'string' ),
							'property'    => array( 'type' => 'string' ),
							'breakpoint'  => array( 'type' => 'string' ),
							'state'       => array( 'type' => 'string' ),
							'target'      => array( 'type' => 'string' ),
							'name'        => array( 'type' => 'string' ),
							'preset_id'   => array( 'type' => 'string' ),
						),
					),
				),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function generic_output_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'success', 'error_code', 'error_message' ),
			'additionalProperties' => true,
			'properties'           => array(
				'success'       => array( 'type' => 'boolean' ),
				'error_code'    => array( 'type' => array( 'string', 'null' ) ),
				'error_message' => array( 'type' => array( 'string', 'null' ) ),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function mcp_meta( bool $is_readonly, bool $destructive, bool $idempotent ): array {
		return array(
			'public'       => true,
			'show_in_rest' => false,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
			'annotations'  => array(
				'readonly'    => $is_readonly,
				'destructive' => $destructive,
				'idempotent'  => $idempotent,
			),
		);
	}

	private function __construct() {
	}
}
 ),
						),
					),
					'output_schema'       => self::generic_output_schema(),
					'meta'                => self::mcp_meta( true, false, true ),
				)
			);
		}

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-qemu-async-preflight-start',
			array(
				'label'               => __( 'Test detached worker persistence', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Admin-only: start a harmless local detached 3-second worker to test whether Hostinger permits work after the MCP response. Does not launch QEMU or access any page.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'async_preflight_start' ),
				'permission_callback' => array( self::class, 'can_run_async_preflight' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( false, false, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-qemu-async-preflight-status',
			array(
				'label'               => __( 'Inspect detached worker persistence', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Admin-only: check a single opaque detached-worker probe ID. Reports only pending, completed or failure, never process output or local paths.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'async_preflight_status' ),
				'permission_callback' => array( self::class, 'can_run_async_preflight' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'job_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'job_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{32}$',
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-render',
			array(
				'label'               => __( 'Render and inspect Divi document', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Renders a Divi document server-side through WordPress block callbacks, returning HTML metadata, generated classes/IDs, inline CSS, warnings, and optional markup inspection. Browser computed styles are reported separately as unavailable.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'render' ),
				'permission_callback' => array( self::class, 'can_read_document' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id'      => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'include_html' => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'selector'     => array(
							'type'      => 'string',
							'maxLength' => 255,
							'default'   => '',
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function list_registries(): array {
		if ( ! self::can_read_runtime() ) {
			return DelegatedPermissions::forbidden();
		}

		return RuntimeRegistryDiscovery::list_registries();
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function describe_registry( array $input ): array {
		if ( ! self::can_read_runtime() ) {
			return DelegatedPermissions::forbidden();
		}

		return RuntimeRegistryDiscovery::describe_registry( (string) $input['registry'] );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function native_validate( array $input ): array {
		if ( ! self::can_read_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return RuntimeNativeWriter::validate( (int) $input['post_id'], (string) $input['document_token'], (array) $input['operations'] );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function native_mutate( array $input ): array {
		if ( ! self::can_mutate_native_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return RuntimeNativeWriter::mutate( (int) $input['post_id'], (string) $input['document_token'], (array) $input['operations'] );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function screenshot( array $input ): array {
		if ( ! self::can_read_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return ScreenshotRenderer::render(
			(int) $input['post_id'],
			(int) $input['width'],
			! isset( $input['full_page'] ) || true === $input['full_page'],
			isset( $input['height'] ) && is_int( $input['height'] ) ? $input['height'] : null,
			isset( $input['format'] ) && is_string( $input['format'] ) ? $input['format'] : 'png',
			isset( $input['quality'] ) && is_int( $input['quality'] ) ? $input['quality'] : null,
			! isset( $input['javascript'] ) || true === $input['javascript']
		);
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function render( array $input ): array {
		if ( ! self::can_read_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return RuntimeRenderer::render(
			(int) $input['post_id'],
			! isset( $input['include_html'] ) || true === $input['include_html'],
			isset( $input['selector'] ) && is_string( $input['selector'] ) ? $input['selector'] : ''
		);
	}

	/**
	 * Check the delegated MCP permission ceiling and live WordPress privilege.
	 */
	public static function can_run_async_preflight(): bool {
		return DelegatedPermissions::can( 'manage_options' ) && current_user_can( 'manage_options' );
	}

	public static function async_preflight_start(): array {
		if ( ! self::can_run_async_preflight() ) {
			return DelegatedPermissions::forbidden();
		}
		return QemuAsyncWorkerPreflight::start();
	}

	public static function async_preflight_status( array $input ): array {
		if ( ! self::can_run_async_preflight() ) {
			return DelegatedPermissions::forbidden();
		}
		return QemuAsyncWorkerPreflight::status( (string) ( $input['job_id'] ?? '' ) );
	}

	public static function can_read_runtime(): bool {
		return DelegatedPermissions::can( 'edit_posts' );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 */
	public static function can_read_document( array $input ): bool {
		return DelegatedPermissions::can_edit_post( $input );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 */
	public static function can_mutate_native_document( array $input ): bool {
		return DelegatedPermissions::can_edit_unfiltered_post( $input );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function native_batch_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'post_id', 'document_token', 'operations' ),
			'additionalProperties' => false,
			'properties'           => array(
				'post_id'        => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'document_token' => array(
					'type'    => 'string',
					'pattern' => '^[a-f0-9]{64}$',
				),
				'operations'     => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => 100,
					'items'    => array(
						'type'                 => 'object',
						'required'             => array( 'op', 'handle' ),
						'additionalProperties' => true,
						'properties'           => array(
							'op'          => array(
								'type' => 'string',
								'enum' => array( 'set', 'unset', 'attribute', 'responsive', 'state', 'preset' ),
							),
							'handle'      => array(
								'type'      => 'string',
								'minLength' => 1,
							),
							'native_path' => array( 'type' => 'string' ),
							'property'    => array( 'type' => 'string' ),
							'breakpoint'  => array( 'type' => 'string' ),
							'state'       => array( 'type' => 'string' ),
							'target'      => array( 'type' => 'string' ),
							'name'        => array( 'type' => 'string' ),
							'preset_id'   => array( 'type' => 'string' ),
						),
					),
				),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function generic_output_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'success', 'error_code', 'error_message' ),
			'additionalProperties' => true,
			'properties'           => array(
				'success'       => array( 'type' => 'boolean' ),
				'error_code'    => array( 'type' => array( 'string', 'null' ) ),
				'error_message' => array( 'type' => array( 'string', 'null' ) ),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function mcp_meta( bool $is_readonly, bool $destructive, bool $idempotent ): array {
		return array(
			'public'       => true,
			'show_in_rest' => false,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
			'annotations'  => array(
				'readonly'    => $is_readonly,
				'destructive' => $destructive,
				'idempotent'  => $idempotent,
			),
		);
	}

	private function __construct() {
	}
}
