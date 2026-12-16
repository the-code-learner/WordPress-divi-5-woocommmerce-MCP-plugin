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
				'description'         => __( 'Dry-runs schema/runtime-validated native mutations, including raw set/unset, responsive/state values, module presets, and semantic Custom Attributes, without persistence. Obtain current handles and token from divi-document-get, inspect divi-module-describe, and set include_blocks=false. Only proceed on valid=true.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'native_validate' ),
				'permission_callback' => array( self::class, 'can_read_document' ),
				'input_schema'        => self::native_batch_schema( true ),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-document-native-mutate',
			array(
				'label'               => __( 'Mutate generic Divi native attributes', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Atomically writes only runtime-proven or adapter-proven Divi native paths on draft/pending content, guarded by a snapshot token and block schema validation. Use divi-document-native-validate first with the same batch; refresh document after persistence, then divi-render and real screenshots.', 'mcp-bridge-for-divi-woocommerce' ),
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
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id'      => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'anchor'       => array(
							'type'        => 'string',
							'maxLength'   => 129,
							'pattern'     => '^(#?[A-Za-z0-9_.:-]{1,128})?$',
							'default'     => '',
							'description' => 'Optional local HTML ID, with or without #. Screen captures show the element; full-page captures begin at its scrolled viewport. Missing IDs fail explicitly.',
						),
						'preset'       => array(
							'type'        => 'string',
							'enum'        => ScreenshotPresets::NAMES,
							'default'     => 'custom',
							'description' => 'Named PNG geometry overrides width, height and full_page. Named full-page images are capped at 6000 pixels; custom requires width and keeps existing engine safety limits.',
						),
						'width'        => array(
							'type'    => 'integer',
							'minimum' => 240,
							'maximum' => 4096,
						),
						'full_page'    => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'height'       => array(
							'type'    => array( 'integer', 'null' ),
							'minimum' => 100,
							'maximum' => 8192,
							'default' => null,
						),
						'format'       => array(
							'type'    => 'string',
							'enum'    => array( 'png', 'jpeg' ),
							'default' => 'png',
						),
						'quality'      => array(
							'type'    => array( 'integer', 'null' ),
							'minimum' => 1,
							'maximum' => 100,
							'default' => null,
						),
						'javascript'   => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'capture_path' => array(
							'type'        => 'string',
							'enum'        => array( 'auto', 'surface', 'view', 'screencast', 'beginframe' ),
							'default'     => 'auto',
							'description' => 'Viewport capture method; full page supports auto or surface only.',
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
				'description'         => __( 'Queues one real Chromium screenshot outside the MCP request. Admin only; returns a job ID, not an image. Poll divi-screenshot-status and retrieve divi-screenshot-result after completion. For visual QA use matching viewport presets and verified anchors; inspect actual pixels, not just status. See divi-workflow-guide.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'screenshot_start' ),
				'permission_callback' => array( self::class, 'can_start_screenshot_job' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'anchor'        => array(
							'type'        => 'string',
							'maxLength'   => 129,
							'pattern'     => '^(#?[A-Za-z0-9_.:-]{1,128})?$',
							'default'     => '',
							'description' => 'Optional local HTML ID, with or without #. Screen captures show the element; full-page captures begin at its scrolled viewport. Missing IDs fail explicitly.',
						),
						'preset'        => array(
							'type'        => 'string',
							'enum'        => ScreenshotPresets::NAMES,
							'default'     => 'custom',
							'description' => 'Named PNG geometry overrides width, height and full_page. Named full-page images are capped at 6000 pixels; custom requires width and keeps existing engine safety limits.',
						),
						'width'         => array(
							'type'    => 'integer',
							'minimum' => 240,
							'maximum' => 4096,
						),
						'height'        => array(
							'type'    => array( 'integer', 'null' ),
							'minimum' => 100,
							'maximum' => 8192,
							'default' => null,
						),
						'full_page'     => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'format'        => array(
							'type'    => 'string',
							'enum'    => array( 'png' ),
							'default' => 'png',
						),
						'javascript'    => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'dispatch_mode' => array(
							'type'        => 'string',
							'enum'        => array( 'cron', 'local' ),
							'default'     => 'cron',
							'description' => 'Use local PHP CLI without scheduling a competing cron render.',
						),
						'capture_path'  => array(
							'type'        => 'string',
							'enum'        => array( 'auto', 'surface', 'view', 'screencast', 'beginframe' ),
							'default'     => 'auto',
							'description' => 'Viewport capture method; full page supports auto or surface only.',
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( false, false, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-screenshot-external-start',
			array(
				'label'               => __( 'Capture a public external HTTPS homepage', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Admin-only external reference PNG. No hostname allowlist or manual approval required; public HTTPS homepages only. DNS is checked and pinned to a public IPv4 address before each fetch. Private, reserved and local destinations are rejected. Public cross-origin HTTPS resources, CDN libraries and extensionless GET URLs are relayed through the isolated browser. No redirects, direct guest network, cookies or non-GET traffic. Poll divi-screenshot-status and retrieve divi-screenshot-result; history is shared with local captures. Missing external resources may affect fidelity.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'screenshot_external_start' ),
				'permission_callback' => array( self::class, 'can_run_async_preflight' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'url', 'preset' ),
					'additionalProperties' => false,
					'properties'           => array(
						'url'           => array(
							'type'      => 'string',
							'maxLength' => 2048,
						),
						'preset'        => array(
							'type' => 'string',
							'enum' => array( 'mobile_screen', 'laptop_screen', 'mobile_full_page', 'laptop_full_page' ),
						),
						'anchor'        => array(
							'type'      => 'string',
							'maxLength' => 129,
							'pattern'   => '^(#?[A-Za-z0-9_.:-]{1,128})?$',
						),
						'javascript'    => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'dispatch_mode' => array(
							'type'    => 'string',
							'enum'    => array( 'cron', 'local' ),
							'default' => 'local',
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( false, false, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-screenshot-history',
			array(
				'label'               => __( 'List retained Divi screenshots', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Lists the last ten successful PNG results, newest first, filtered to the current authorized owner. Retrieve a PNG using divi-screenshot-result and its job ID. No image bytes or private URLs are returned here.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'screenshot_history' ),
				'permission_callback' => array( self::class, 'can_run_async_preflight' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => (object) array(),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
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
					'description'         => __( 'Admin-only. Owner and current post permission are checked again. Status is lightweight; result returns validated base64 PNG only after completion (optional aligned offset and limit for large images). Active jobs expire after 15 minutes; the last ten successful PNG results remain retrievable by their job IDs.', 'mcp-bridge-for-divi-woocommerce' ),
					'category'            => self::CATEGORY,
					'execute_callback'    => array( self::class, 'screenshot_' . $action ),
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
						) + ( 'result' === $action ? array(
							'offset' => array(
								'type'    => 'integer',
								'minimum' => 0,
							),
							'limit'  => array(
								'type'    => 'integer',
								'minimum' => 4,
								'maximum' => 262144,
							),
						) : array() ),
					),
					'output_schema'       => self::generic_output_schema(),
					'meta'                => self::mcp_meta( true, false, true ),
				)
			);
		}

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-screenshot-dispatch-local',
			array(
				'label'               => __( 'Dispatch pending screenshot through local PHP CLI', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Admin and job owner only. Request one bounded local PHP worker for the same signed pending screenshot without relying on WP-Cron. No caller-supplied command or path, no second capture. Poll status for the actual worker outcome.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'screenshot_dispatch_local' ),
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
				'meta'                => self::mcp_meta( false, false, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-screenshot-requeue',
			array(
				'label'               => __( 'Recover missing screenshot job event', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Admin and job owner only. Requeues the same pending, never-started screenshot if its cron event disappeared and the cron lock is absent. Maximum two attempts, 15-second cooldown, original expiry unchanged. Does not clear locks or start another capture.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'screenshot_requeue' ),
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
				'meta'                => self::mcp_meta( false, false, false ),
			)
		);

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
				'description'         => __( 'Renders a Divi document server-side through WordPress block callbacks, returning HTML metadata, generated classes/IDs, inline CSS, warnings, and optional markup inspection. Browser computed styles are reported separately as unavailable. Use this to verify IDs and markup before divi-screenshot-start; it is not visual proof. See divi-workflow-guide.', 'mcp-bridge-for-divi-woocommerce' ),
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

		$result = RuntimeNativeWriter::validate( (int) $input['post_id'], (string) $input['document_token'], (array) $input['operations'] );
		if ( isset( $input['include_blocks'] ) && false === $input['include_blocks'] ) {
			unset( $result['blocks'] );
		}
		return $result;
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

		$input = ScreenshotPresets::resolve( $input );
		if ( null === $input ) {
			return array(
				'success'       => false,
				'error_code'    => 'capture_invalid_request',
				'error_message' => 'Choose a PNG preset or provide a custom width, and use only a local HTML ID for anchor.',
			);
		}

		return ScreenshotRenderer::render(
			(int) $input['post_id'],
			(int) $input['width'],
			! isset( $input['full_page'] ) || true === $input['full_page'],
			isset( $input['height'] ) && is_int( $input['height'] ) ? $input['height'] : null,
			isset( $input['format'] ) && is_string( $input['format'] ) ? $input['format'] : 'png',
			isset( $input['quality'] ) && is_int( $input['quality'] ) ? $input['quality'] : null,
			! isset( $input['javascript'] ) || true === $input['javascript'],
			isset( $input['capture_path'] ) && is_string( $input['capture_path'] ) ? $input['capture_path'] : 'auto',
			$input['preset'],
			$input['anchor']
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

	public static function screenshot_external_start( array $input ): array {
		return self::can_run_async_preflight()
			? QemuScreenshotJobs::start_external( $input ) : DelegatedPermissions::forbidden();
	}

	public static function screenshot_dispatch_local( array $input ): array {
		return self::can_run_async_preflight()
			? QemuScreenshotJobs::dispatch_local( (string) ( $input['job_id'] ?? '' ) ) : DelegatedPermissions::forbidden();
	}

	public static function screenshot_requeue( array $input ): array {
		return self::can_run_async_preflight()
			? QemuScreenshotJobs::requeue( (string) ( $input['job_id'] ?? '' ) ) : DelegatedPermissions::forbidden();
	}

	public static function screenshot_history(): array {
		return self::can_run_async_preflight()
			? QemuScreenshotJobs::history() : DelegatedPermissions::forbidden();
	}

	public static function screenshot_status( array $input ): array {
		return self::can_run_async_preflight()
			? QemuScreenshotJobs::status( (string) ( $input['job_id'] ?? '' ) ) : DelegatedPermissions::forbidden();
	}

	public static function screenshot_result( array $input ): array {
		return self::can_run_async_preflight()
			? QemuScreenshotJobs::result(
				(string) ( $input['job_id'] ?? '' ),
				isset( $input['offset'] ) && is_int( $input['offset'] ) ? $input['offset'] : null,
				isset( $input['limit'] ) && is_int( $input['limit'] ) ? $input['limit'] : null
			) : DelegatedPermissions::forbidden();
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
	private static function native_batch_schema( bool $validation = false ): array {
		$schema = array(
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
		if ( $validation ) {
			$schema['properties']['include_blocks'] = array(
				'type'        => 'boolean',
				'default'     => true,
				'description' => 'Include the planned raw WordPress block tree in the dry-run response. False omits only that field.',
			);
		}
		return $schema;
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
