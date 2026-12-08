<?php
/**
 * Site-bound, administrator-only MCP audit reader.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Audit;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

final class Abilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/audit-list',
			array(
				'label'               => __( 'List sanitized MCP audit events', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Read a bounded page of local MCP audit metadata with an exact site ID and current WordPress administrator permissions. Does not expose tokens or raw operation payloads.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'list_events' ),
				'permission_callback' => array( self::class, 'can_read' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'expected_site_id' ),
					'properties'           => array(
						'expected_site_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
						'before_id'        => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'limit'            => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 25,
						),
					),
				),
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
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $input Exact site fingerprint.
	 */
	public static function can_read( array $input = array() ): bool {
		return DelegatedPermissions::can( 'manage_options' ) &&
			SiteIdentity::matches( $input['expected_site_id'] ?? null );
	}

	/**
	 * @param array<string, mixed> $input Read parameters.
	 * @return array<string, mixed>
	 */
	public static function list_events( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return DelegatedPermissions::forbidden();
		}

		$before = $input['before_id'] ?? PHP_INT_MAX;
		$limit  = $input['limit'] ?? 25;

		if ( ! is_int( $before ) || $before < 1 || ! is_int( $limit ) || $limit < 1 || $limit > 100 ) {
			return array(
				'success'       => false,
				'error_code'    => 'invalid_audit_pagination',
				'error_message' => 'A bounded integer audit cursor and page size are required.',
			);
		}

		return Store::page( $input['expected_site_id'], $before, $limit );
	}

	private function __construct() {
	}
}
