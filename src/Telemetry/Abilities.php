<?php
/**
 * Administrator-only MCP diagnostics and synthetic telemetry test tools.
 *
 * The read tool returns no installation identifier, URL, token or payload.
 * The test tool sends a single fixed-category event only after the current
 * WordPress administrator explicitly calls it.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Telemetry;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Version;

final class Abilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		self::register(
			'telemetry-diagnostics',
			__( 'Inspect acknowledged MCP Bridge telemetry state', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Read the pending telemetry count, last HTTP-acknowledged delivery and next heartbeat without exposing any installation identifiers.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'diagnostics' ),
			true
		);

		self::register(
			'telemetry-test',
			__( 'Send one privacy-safe telemetry test event', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'With explicit admin permission, send a fixed anonymous test category to the configured Cloudflare Worker and report whether it acknowledged HTTP 2xx.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'test' ),
			false
		);
	}

	/**
	 * @param callable $callback Execute method.
	 */
	private static function register(
		string $name,
		string $label,
		string $description,
		callable $callback,
		bool $readonly
	): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/' . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'execute_callback'    => $callback,
				'permission_callback' => array( self::class, 'can_manage' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'expected_plugin_version' ),
					'properties'           => array(
						'expected_plugin_version' => array(
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 48,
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
						'readonly'    => $readonly,
						'destructive' => false,
						'idempotent'  => $readonly,
					),
				),
			)
		);
	}

	/**
	 * Requires live WordPress manage_options, the user's explicit MCP
	 * delegation policy, and a caller-supplied exact installed version.
	 *
	 * @param array<string, mixed> $input Current build guard.
	 */
	public static function can_manage( array $input = array() ): bool {
		$expected = $input['expected_plugin_version'] ?? null;
		return DelegatedPermissions::can( 'manage_options' ) &&
			is_string( $expected ) &&
			hash_equals( Version::NUMBER, $expected );
	}

	/**
	 * @param array<string, mixed> $input Exact-version guard.
	 * @return array<string, mixed>
	 */
	public static function diagnostics( array $input ): array {
		if ( ! self::can_manage( $input ) ) {
			return self::failure();
		}
		return array(
			'success'         => true,
			'plugin_version'  => Version::NUMBER,
			'diagnostics'     => Telemetry::diagnostics(),
			'performed_write' => false,
		);
	}

	/**
	 * Explicit MCP mutation, not a read-only ability.
	 *
	 * @param array<string, mixed> $input Exact-version guard.
	 * @return array<string, mixed>
	 */
	public static function test( array $input ): array {
		if ( ! self::can_manage( $input ) ) {
			return self::failure();
		}

		$accepted = EventQueue::send_manual_test();
		return array(
			'success'         => $accepted,
			'plugin_version'  => Version::NUMBER,
			'http_acknowledged'=> $accepted,
			'usage_enabled'   => Telemetry::diagnostics()['events']['enabled'],
			'performed_write' => $accepted,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure(): array {
		return array(
			'success'       => false,
			'error_code'    => 'forbidden_or_version_mismatch',
			'error_message' => 'The current WordPress user lacks delegated MCP administrator permission, or the plugin version changed.',
		);
	}

	private function __construct() {
	}
}
