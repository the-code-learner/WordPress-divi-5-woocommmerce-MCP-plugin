<?php
/**
 * Divi 5 MCP abilities.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;

final class Abilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
        // phpcs:disable -- New experimental standalone diagnostic ability.
        wp_register_ability(
            'divi5-woocommerce-mcp/divi-qemu-host-preflight',
            array(
                'label' => __( 'Run bounded QEMU microVM host preflight', 'mcp-bridge-for-divi-woocommerce' ),
                'description' => __( 'Admin-only offline paused-CPU QEMU tests at fixed memory sizes and disk modes, returning only sanitized failure classes.', 'mcp-bridge-for-divi-woocommerce' ),
                'category' => self::CATEGORY,
                'execute_callback' => static function (): array {
                    return QemuBrowserProbe::preflight();
                },
                'permission_callback' => array( self::class, 'can_run_browser_diagnostics' ),
                'input_schema' => array('type'=>'object','additionalProperties'=>false),
                'output_schema' => array('type'=>'object','additionalProperties'=>true,
                    'properties'=>array('success'=>array('type'=>'boolean'))),
                'meta' => self::mcp_meta( true, false, false ),
            )
        );
        wp_register_ability(
            'divi5-woocommerce-mcp/divi-qemu-boot-isolation',
            array(
                'label' => __( 'Isolate real Linux boot phases inside QEMU on this host', 'mcp-bridge-for-divi-woocommerce' ),
                'description' => __( 'Admin-only bounded active-TCG boot of the packaged Linux guest, with no network or WordPress content. Reports fixed kernel, init, disk and host CPU quota evidence without guest logs.', 'mcp-bridge-for-divi-woocommerce' ),
                'category' => self::CATEGORY,
                'execute_callback' => static function (): array {
                    return QemuBrowserProbe::boot_isolation();
                },
                'permission_callback' => array( self::class, 'can_run_browser_diagnostics' ),
                'input_schema' => array('type'=>'object','additionalProperties'=>false),
                'output_schema' => array('type'=>'object','additionalProperties'=>true,
                    'properties'=>array('success'=>array('type'=>'boolean'))),
                'meta' => self::mcp_meta( true, false, false ),
            )
        );
        wp_register_ability(
            'divi5-woocommerce-mcp/divi-qemu-browser-diagnostics',
            array(
                'label' => __( 'Run fixed Chromium 159 inside bundled QEMU on this host', 'mcp-bridge-for-divi-woocommerce' ),
                'description' => __( 'Admin-only offline synthetic Chromium PNG and JavaScript acceptance test using an allowlisted prebuilt QEMU microvm. No page content, credentials, or external network access.', 'mcp-bridge-for-divi-woocommerce' ),
                'category' => self::CATEGORY,
                'execute_callback' => static function (): array {
                    return QemuBrowserProbe::run();
                },
                'permission_callback' => array( self::class, 'can_run_browser_diagnostics' ),
                'input_schema' => array('type'=>'object','additionalProperties'=>false),
                'output_schema' => array('type'=>'object','additionalProperties'=>true,
                    'properties'=>array('success'=>array('type'=>'boolean'))),
                'meta' => self::mcp_meta( true, false, false ),
            )
        );
        // phpcs:enable
		wp_register_ability(
			'divi5-woocommerce-mcp/divi-browser-diagnostics',
			array(
				'label'               => __( 'Run on-host QEMU Chromium diagnostics (legacy MCP alias)', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Backward-compatible alias for the offline QEMU Chromium probe. The discontinued native Chromium binary is not installed.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'browser_diagnostics' ),
				'permission_callback' => array( self::class, 'can_run_browser_diagnostics' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'properties'           => array( 'success' => array( 'type' => 'boolean' ) ),
				),
				'meta'                => self::mcp_meta( true, false, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-wireframe-preview',
			array(
				'label'               => __( 'Draw simplified PHP structure preview', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Returns a JSON-safe Base64 PNG diagram of native WordPress/Divi block hierarchy using PHP and zlib, with explicit structural-only metadata. It is NOT a CSS/JS frontend screenshot, and never replaces divi-screenshot.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'wireframe_preview' ),
				'permission_callback' => array( self::class, 'can_edit_post' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'width'   => array(
							'type'    => 'integer',
							'minimum' => 240,
							'maximum' => 1600,
							'default' => 390,
						),
						'height'  => array(
							'type'    => 'integer',
							'minimum' => 320,
							'maximum' => 1200,
							'default' => 800,
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'properties'           => array(
						'success' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-layout-approximation',
			array(
				'label'               => __( 'Draw approximate on-host PHP Divi layout', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'JSON-safe Base64 PNG approximating native Divi 5 sections, responsive row/column arrangement, selected plain text, backgrounds and text colors. PHP/zlib only. Does not evaluate CSS or media, execute JS, or supply real screenshot pixels.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'layout_approximation' ),
				'permission_callback' => array( self::class, 'can_edit_post' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'width'   => array(
							'type'    => 'integer',
							'minimum' => 240,
							'maximum' => 1600,
							'default' => 390,
						),
						'height'  => array(
							'type'    => 'integer',
							'minimum' => 320,
							'maximum' => 1200,
							'default' => 800,
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'properties'           => array( 'success' => array( 'type' => 'boolean' ) ),
				),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		foreach (
			array(
				'divi-php-css-preview' => array(
					__( 'Render native Divi as browserless PHP CSS subset PNG', 'mcp-bridge-for-divi-woocommerce' ),
					__( 'PHP and GD, no child process. Outputs a bounded offline CSS2.1 approximation, NOT a real browser screenshot.', 'mcp-bridge-for-divi-woocommerce' ),
					'php_css_preview',
				),
				'divi-go-css-preview'  => array(
					__( 'Render native Divi with independent on-host Go CSS engine', 'mcp-bridge-for-divi-woocommerce' ),
					__( 'Requires a verified bundled Go executable and host process permissions. Renders a bounded offline CSS subset, NOT actual Chromium pixels.', 'mcp-bridge-for-divi-woocommerce' ),
					'go_css_preview',
				),
			) as $name => $definition
		) {
			wp_register_ability(
				'divi5-woocommerce-mcp/' . $name,
				array(
					'label'               => $definition[0],
					'description'         => $definition[1],
					'category'            => self::CATEGORY,
					'execute_callback'    => array( self::class, $definition[2] ),
					'permission_callback' => array( self::class, 'can_edit_post' ),
					'input_schema'        => self::css_preview_input_schema(),
					'output_schema'       => array(
						'type'                 => 'object',
						'additionalProperties' => true,
						'properties'           => array( 'success' => array( 'type' => 'boolean' ) ),
					),
					'meta'                => self::mcp_meta( true, false, true ),
				)
			);
		}

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-get-layout',
			array(
				'label'               => __( 'Inspect native Divi 5 layout', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Returns the editable Divi 5 block tree for a page or post, including stable block paths that can be used by the module update ability.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'get_layout' ),
				'permission_callback' => array( self::class, 'can_edit_post' ),
				'input_schema'        => self::post_id_input_schema(),
				'output_schema'       => self::layout_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-save-layout',
			array(
				'label'               => __( 'Save semantic layout as native Divi 5 modules', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Replaces draft content with a constrained semantic Divi layout. The official Divi 5 converter is used first; unsupported shortcode fallbacks are rejected and replaced with validated native Visual Builder blocks. Use only for authorized draft replacement or initial seed; for rich native designs follow divi-workflow-guide and divi-insert-native-module.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'save_layout' ),
				'permission_callback' => array( self::class, 'can_edit_post' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id', 'layout' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'layout'  => array(
							'type'     => 'array',
							'minItems' => 1,
							'items'    => array(
								'type'                 => 'object',
								'required'             => array( 'type' ),
								'additionalProperties' => true,
								'properties'           => array(
									'type'       => array( 'type' => 'string' ),
									'label'      => array( 'type' => 'string' ),
									'content'    => array( 'type' => 'string' ),
									'attributes' => array(
										'type' => 'object',
										'additionalProperties' => true,
									),
									'children'   => array(
										'type'  => 'array',
										'items' => array(
											'type' => 'object',
											'additionalProperties' => true,
										),
									),
								),
							),
						),
					),
				),
				'output_schema'       => self::layout_output_schema(),
				'meta'                => self::mcp_meta( false, true, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-update-module',
			array(
				'label'               => __( 'Update native Divi 5 module attributes', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Patches the native Divi 5 attribute object for one block in draft content. Call divi-get-layout first and pass the returned block path. This is the low-level path for typography, spacing, backgrounds, responsive values, presets, links, and other Divi 5 module settings.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'update_module' ),
				'permission_callback' => array( self::class, 'can_patch_native_module' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id', 'path', 'attributes' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'path'       => array(
							'type'    => 'string',
							'pattern' => '^\\d+(?:\\.\\d+)*$',
						),
						'attributes' => array(
							'type'                 => 'object',
							'minProperties'        => 1,
							'additionalProperties' => true,
						),
					),
				),
				'output_schema'       => self::layout_output_schema(),
				'meta'                => self::mcp_meta( false, true, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-list-modules',
			array(
				'label'               => __( 'List registered Divi 5 modules', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Lists the native Divi 5 block modules registered by the active Divi runtime, including attribute names and verified nested-module relationships.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'list_modules' ),
				'permission_callback' => array( self::class, 'can_read_modules' ),
				'output_schema'       => self::module_registry_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-get-module-schema',
			array(
				'label'               => __( 'Get a registered Divi 5 module schema', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Returns the runtime WordPress block attribute schema, Divi default attributes, supports, and nested-module constraints for one registered native Divi module.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'get_module_schema' ),
				'permission_callback' => array( self::class, 'can_read_modules' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'module_name' ),
					'additionalProperties' => false,
					'properties'           => array(
						'module_name' => array(
							'type'    => 'string',
							'pattern' => '^divi/[a-z0-9-]+$',
						),
					),
				),
				'output_schema'       => self::module_registry_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-insert-module',
			array(
				'label'               => __( 'Insert a native Divi 5 module', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Inserts one constrained semantic Section, Row, Column, Text, Button, Image, Code, or Divider node at a real parent path and child index returned by layout inspection.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'insert_module' ),
				'permission_callback' => array( self::class, 'can_edit_post' ),
				'input_schema'        => self::insert_module_input_schema(),
				'output_schema'       => self::layout_output_schema(),
				'meta'                => self::mcp_meta( false, true, false ),
			)
		);

		foreach (
			array(
				'divi-delete-module'    => array(
					__( 'Delete native Divi 5 module', 'mcp-bridge-for-divi-woocommerce' ),
					__( 'Deletes one native Divi 5 module identified by a real inspection path. The root placeholder and the last usable native layout cannot be removed.', 'mcp-bridge-for-divi-woocommerce' ),
					'delete_module',
					false,
				),
				'divi-move-module'      => array(
					__( 'Move native Divi 5 module', 'mcp-bridge-for-divi-woocommerce' ),
					__( 'Moves or reorders one native Divi 5 module to a validated parent path and final child index.', 'mcp-bridge-for-divi-woocommerce' ),
					'move_module',
					true,
				),
				'divi-duplicate-module' => array(
					__( 'Duplicate native Divi 5 module', 'mcp-bridge-for-divi-woocommerce' ),
					__( 'Deep-copies one native Divi 5 module, including nested child modules and design attributes, into a validated destination.', 'mcp-bridge-for-divi-woocommerce' ),
					'duplicate_module',
					true,
				),
			) as $ability_name => $definition
		) {
			wp_register_ability(
				'divi5-woocommerce-mcp/' . $ability_name,
				array(
					'label'               => $definition[0],
					'description'         => $definition[1],
					'category'            => self::CATEGORY,
					'execute_callback'    => array( self::class, $definition[2] ),
					'permission_callback' => array( self::class, 'can_edit_post' ),
					'input_schema'        => $definition[3] ? self::relocate_module_input_schema() : self::module_path_input_schema(),
					'output_schema'       => self::layout_output_schema(),
					'meta'                => self::mcp_meta( false, true, false ),
				)
			);
		}
	}

	/**
	 * Probe an inert document in the bundled on-host browser, without using a
	 * site preview or allowing MCP clients to supply executable arguments.
	 *
	 * @return array<string, mixed>
	 */
	public static function browser_diagnostics(): array {
		if ( ! self::can_run_browser_diagnostics() ) {
			return DelegatedPermissions::forbidden();
		}
		return QemuBrowserProbe::run();
	}

	/**
	 * The diagnostics execute a local process, so restrict them to a WordPress
	 * administrator and the user's optional MCP permission ceiling.
	 */
	public static function can_run_browser_diagnostics(): bool {
		return DelegatedPermissions::can( 'manage_options' );
	}

	/**
	 * @param array<string,mixed> $input Schema-validated preview request.
	 * @return array<string,mixed>
	 */
	public static function wireframe_preview( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}
		return PhpWireframePreview::render_mcp(
			(int) $input['post_id'],
			(int) ( $input['width'] ?? 390 ),
			(int) ( $input['height'] ?? 800 )
		);
	}

	/**
	 * @param array<string,mixed> $input Schema-validated layout hint request.
	 * @return array<string,mixed>
	 */
	public static function layout_approximation( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}
		return PhpWireframePreview::render_layout_mcp(
			(int) $input['post_id'],
			(int) ( $input['width'] ?? 390 ),
			(int) ( $input['height'] ?? 800 )
		);
	}

	/**
	 * Bounded renderer schema shared by explicit, non-screenshot CSS engines.
	 *
	 * @return array<string,mixed>
	 */
	private static function css_preview_input_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'post_id' ),
			'additionalProperties' => false,
			'properties'           => array(
				'post_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'width'   => array(
					'type'    => 'integer',
					'minimum' => 240,
					'maximum' => 1600,
					'default' => 390,
				),
				'height'  => array(
					'type'    => 'integer',
					'minimum' => 320,
					'maximum' => 1200,
					'default' => 800,
				),
			),
		);
	}

	/** @param array<string,mixed> $input Validated request. */
	public static function php_css_preview( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}
		return PhpCssRenderer::render_mcp( (int) $input['post_id'], (int) ( $input['width'] ?? 390 ), (int) ( $input['height'] ?? 800 ) );
	}

	/** @param array<string,mixed> $input Validated request. */
	public static function go_css_preview( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}
		return GoCssRenderer::render_mcp( (int) $input['post_id'], (int) ( $input['width'] ?? 390 ), (int) ( $input['height'] ?? 800 ) );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function get_layout( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return LayoutManager::inspect( (int) $input['post_id'] );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function save_layout( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		$layout = isset( $input['layout'] ) && is_array( $input['layout'] ) ? $input['layout'] : array();

		return LayoutManager::save_semantic_layout( (int) $input['post_id'], $layout );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function update_module( array $input ): array {
		if ( ! self::can_patch_native_module( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		$attributes = isset( $input['attributes'] ) && is_array( $input['attributes'] ) ? $input['attributes'] : array();

		return LayoutManager::update_module_attributes(
			(int) $input['post_id'],
			(string) $input['path'],
			$attributes
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function list_modules(): array {
		if ( ! self::can_read_modules() ) {
			return DelegatedPermissions::forbidden();
		}

		return ModuleRegistry::catalog();
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function get_module_schema( array $input ): array {
		if ( ! self::can_read_modules() ) {
			return DelegatedPermissions::forbidden();
		}

		return ModuleRegistry::schema( (string) $input['module_name'] );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function insert_module( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		$module = isset( $input['module'] ) && is_array( $input['module'] ) ? $input['module'] : array();

		return LayoutManager::insert_semantic_module(
			(int) $input['post_id'],
			(string) $input['parent_path'],
			(int) $input['index'],
			$module
		);
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function delete_module( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return LayoutManager::delete_module( (int) $input['post_id'], (string) $input['path'] );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function move_module( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return LayoutManager::move_module(
			(int) $input['post_id'],
			(string) $input['path'],
			(string) $input['parent_path'],
			(int) $input['index']
		);
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function duplicate_module( array $input ): array {
		if ( ! self::can_edit_post( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return LayoutManager::duplicate_module(
			(int) $input['post_id'],
			(string) $input['path'],
			(string) $input['parent_path'],
			(int) $input['index']
		);
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 */
	public static function can_edit_post( array $input ): bool {
		return DelegatedPermissions::can_edit_post( $input );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 */
	public static function can_patch_native_module( array $input ): bool {
		return DelegatedPermissions::can_edit_unfiltered_post( $input );
	}

	/**
	 * Check whether the current user may inspect installed Divi modules.
	 */
	public static function can_read_modules(): bool {
		return DelegatedPermissions::can( 'edit_posts' );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function post_id_input_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'post_id' ),
			'additionalProperties' => false,
			'properties'           => array(
				'post_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function module_path_input_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'post_id', 'path' ),
			'additionalProperties' => false,
			'properties'           => array(
				'post_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'path'    => self::path_schema(),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function relocate_module_input_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'post_id', 'path', 'parent_path', 'index' ),
			'additionalProperties' => false,
			'properties'           => array(
				'post_id'     => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'path'        => self::path_schema(),
				'parent_path' => self::path_schema(),
				'index'       => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function insert_module_input_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'post_id', 'parent_path', 'index', 'module' ),
			'additionalProperties' => false,
			'properties'           => array(
				'post_id'     => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'parent_path' => self::path_schema(),
				'index'       => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'module'      => array(
					'type'                 => 'object',
					'required'             => array( 'type' ),
					'additionalProperties' => false,
					'properties'           => array(
						'type'       => array(
							'type' => 'string',
							'enum' => array( 'section', 'row', 'column', 'text', 'button', 'image', 'code', 'divider' ),
						),
						'label'      => array( 'type' => 'string' ),
						'content'    => array( 'type' => 'string' ),
						'attributes' => array(
							'type'                 => 'object',
							'additionalProperties' => true,
						),
						'children'   => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'additionalProperties' => true,
							),
						),
					),
				),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function path_schema(): array {
		return array(
			'type'    => 'string',
			'pattern' => '^\\d+(?:\\.\\d+)*$',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function module_registry_output_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'success', 'error_code', 'error_message' ),
			'additionalProperties' => true,
			'properties'           => array(
				'success'       => array( 'type' => 'boolean' ),
				'module_count'  => array( 'type' => 'integer' ),
				'modules'       => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => true,
					),
				),
				'error_code'    => array( 'type' => array( 'string', 'null' ) ),
				'error_message' => array( 'type' => array( 'string', 'null' ) ),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function layout_output_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'success', 'post_id', 'error_code', 'error_message' ),
			'additionalProperties' => true,
			'properties'           => array(
				'success'            => array( 'type' => 'boolean' ),
				'post_id'            => array( 'type' => 'integer' ),
				'post_status'        => array( 'type' => 'string' ),
				'builder_enabled'    => array( 'type' => 'boolean' ),
				'native_authoring'   => array( 'type' => 'boolean' ),
				'source_format'      => array( 'type' => 'string' ),
				'native_block_count' => array( 'type' => 'integer' ),
				'layout'             => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => true,
					),
				),
				'revision_id'        => array( 'type' => array( 'integer', 'null' ) ),
				'write_method'       => array( 'type' => 'string' ),
				'operation'          => array( 'type' => 'string' ),
				'source_path'        => array( 'type' => 'string' ),
				'parent_path'        => array( 'type' => 'string' ),
				'updated_path'       => array( 'type' => 'string' ),
				'updated_block'      => array( 'type' => 'string' ),
				'error_code'         => array( 'type' => array( 'string', 'null' ) ),
				'error_message'      => array( 'type' => array( 'string', 'null' ) ),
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
