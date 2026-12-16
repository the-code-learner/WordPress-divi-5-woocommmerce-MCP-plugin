<?php
/**
 * Clean-break schema-driven Divi MCP abilities.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;

final class CleanBreakAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/divi-workflow-guide',
			array(
				'label'               => __( 'Get recommended Divi agent workflows', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Start here for multi-step Divi tasks: recommended tool sequences for creating native landing pages, safe semantic or native edits, real screenshot comparison, and version restoration. Advisory only; does not execute or grant access.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'workflow_guide' ),
				'permission_callback' => array( self::class, 'can_read_runtime' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'goal' => array(
							'type' => 'string',
							'enum' => WorkflowGuide::GOALS,
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-runtime-describe',
			array(
				'label'               => __( 'Describe Divi runtime', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Describes the active Divi runtime, discovered modules, providers, compatibility modes, and proven or unknown authoring capabilities. For multi-step tasks call divi-workflow-guide first; then divi-module-describe for the relevant module.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'runtime_describe' ),
				'permission_callback' => array( self::class, 'can_read_runtime' ),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-module-describe',
			array(
				'label'               => __( 'Describe Divi module', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Returns a normalized parameter graph plus raw runtime schema for one compatible module registered by the active Divi runtime.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'module_describe' ),
				'permission_callback' => array( self::class, 'can_read_runtime' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'module_name' ),
					'additionalProperties' => false,
					'properties'           => array(
						'module_name' => array(
							'type'    => 'string',
							'pattern' => '^[a-z0-9-]+/[a-z0-9-]+$',
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-document-get',
			array(
				'label'               => __( 'Get normalized Divi document', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Returns a normalized Divi document AST with snapshot-scoped stable handles, current numeric paths, runtime provenance, and optional raw native attributes. Read before every mutation batch and after each persisted write; old handles and tokens are snapshot-scoped.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'document_get' ),
				'permission_callback' => array( self::class, 'can_read_document' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'post_id'        => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'include_native' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-document-validate',
			array(
				'label'               => __( 'Validate Divi document mutations', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Dry-runs an atomic semantic mutation batch against one exact Divi document snapshot without persistence. First read divi-document-get; use include_blocks=false for compact dry-runs. Only submit the same token and valid operations to divi-document-mutate when valid=true.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'document_validate' ),
				'permission_callback' => array( self::class, 'can_read_document' ),
				'input_schema'        => self::document_batch_schema( true ),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/divi-document-mutate',
			array(
				'label'               => __( 'Mutate Divi document atomically', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Validates a semantic mutation batch against one exact Divi document snapshot and persists it with one native block write only when the full batch is valid. Validate first, require persisted=true, refresh the document, then render and verify real PNGs. See divi-workflow-guide.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'document_mutate' ),
				'permission_callback' => array( self::class, 'can_read_document' ),
				'input_schema'        => self::document_batch_schema(),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( false, true, false ),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function workflow_guide( array $input = array() ): array {
		if ( ! self::can_read_runtime() ) {
			return DelegatedPermissions::forbidden();
		}
		return WorkflowGuide::describe( (string) ( $input['goal'] ?? '' ) );
	}

	public static function runtime_describe(): array {
		if ( ! self::can_read_runtime() ) {
			return DelegatedPermissions::forbidden();
		}

		return RuntimeDescriptor::describe();
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function module_describe( array $input ): array {
		if ( ! self::can_read_runtime() ) {
			return DelegatedPermissions::forbidden();
		}

		return RuntimeModuleRegistry::describe( (string) $input['module_name'] );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function document_get( array $input ): array {
		if ( ! self::can_read_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return DocumentModel::get(
			(int) $input['post_id'],
			isset( $input['include_native'] ) && true === $input['include_native']
		);
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function document_validate( array $input ): array {
		if ( ! self::can_read_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		$result = DocumentMutationEngine::validate(
			(int) $input['post_id'],
			(string) $input['document_token'],
			(array) $input['operations']
		);
		if ( isset( $input['include_blocks'] ) && false === $input['include_blocks'] ) {
			unset( $result['blocks'] );
		}
		return $result;
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function document_mutate( array $input ): array {
		if ( ! self::can_read_document( $input ) ) {
			return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
		}

		return DocumentMutationEngine::mutate(
			(int) $input['post_id'],
			(string) $input['document_token'],
			(array) $input['operations']
		);
	}

	public static function can_read_runtime(): bool {
		return DelegatedPermissions::can( 'edit_posts' );
	}

	/**
	 * @param array<string, mixed> $input Ability input.
	 */
	public static function can_read_document( array $input ): bool {
		return DelegatedPermissions::can_edit_post( $input );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function document_batch_schema( bool $validation = false ): array {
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
						'required'             => array( 'op' ),
						'additionalProperties' => true,
						'properties'           => array(
							'op' => array(
								'type' => 'string',
								'enum' => array( 'insert', 'set', 'delete', 'move', 'duplicate', 'responsive', 'state', 'preset' ),
							),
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
