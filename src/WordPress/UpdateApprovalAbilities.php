<?php
/**
 * Two-phase MCP update approval Abilities.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\WordPress;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\Security\UpdateApproval;
use CodeLearner\Divi5WooCommerceMCP\Updates\SelfUpdater;
use CodeLearner\Divi5WooCommerceMCP\Version;

final class UpdateApprovalAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/request-self-update-approval',
			array(
				'label'               => __( 'Request WordPress administrator approval for a plugin update', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Creates a 10-minute pending update request for the connected WordPress user and site. The MCP client cannot approve it; the same user must approve it in the WordPress admin settings.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'request_update' ),
				'permission_callback' => array( self::class, 'can_update' ),
				'input_schema'        => self::update_input_schema( false ),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( false, false, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/get-self-update-approval',
			array(
				'label'               => __( 'Check my pending plugin update approval', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Read the status of the current authenticated WordPress user’s matching update approval request.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'get_approval' ),
				'permission_callback' => array( self::class, 'can_update' ),
				'input_schema'        => self::approval_status_schema(),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/update-self-approved',
			array(
				'label'               => __( 'Update this MCP plugin after one-time WordPress approval', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Atomically consumes an approved, unexpired, user/site/version-bound request before running the existing verified self-updater.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'update_approved' ),
				'permission_callback' => array( self::class, 'can_update' ),
				'input_schema'        => self::update_input_schema( true ),
				'output_schema'       => self::generic_output_schema(),
				'meta'                => self::mcp_meta( false, true, false ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $input Input fields.
	 * @return array<string, mixed>
	 */
	public static function request_update( array $input ): array {
		if ( ! self::can_update() ) {
			return DelegatedPermissions::forbidden();
		}

		$site_id = $input['expected_site_id'] ?? null;
		$version = $input['expected_version'] ?? null;
		if ( ! is_string( $site_id ) || ! is_string( $version ) ) {
			return self::failure( 'invalid_input' );
		}

		return UpdateApproval::request( $site_id, $version );
	}

	/**
	 * @param array<string, mixed> $input Status lookup.
	 * @return array<string, mixed>
	 */
	public static function get_approval( array $input ): array {
		if ( ! self::can_update() ) {
			return DelegatedPermissions::forbidden();
		}

		$id = $input['approval_id'] ?? null;
		return is_string( $id ) ? UpdateApproval::status( $id ) : self::failure( 'invalid_input' );
	}

	/**
	 * Convenience MCP endpoint. The central SelfUpdater enforces and
	 * consumes the one-time approval for both modern and legacy Ability IDs.
	 *
	 * @param array<string, mixed> $input Approved update details.
	 * @return array<string, mixed>
	 */
	public static function update_approved( array $input ): array {
		if ( ! self::can_update() ) {
			return self::failure( 'forbidden' );
		}

		$site_id = $input['expected_site_id'] ?? null;
		$version = $input['expected_version'] ?? null;
		$id      = $input['approval_id'] ?? null;
		if ( ! is_string( $site_id ) || ! SiteIdentity::matches( $site_id ) ||
			! is_string( $version ) || ! is_string( $id ) ) {
			return self::failure( 'approval_required_or_invalid' );
		}

		// SelfUpdater performs the atomic one-time consume; doing that here
		// would allow a future caller to bypass the core security boundary.
		return SelfUpdater::update_self(
			array(
				'expected_site_id' => $site_id,
				'expected_version' => $version,
				'approval_id'      => $id,
			)
		);
	}

	public static function can_update(): bool {
		return DelegatedPermissions::can( 'update_plugins' );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function update_input_schema( bool $require_approval ): array {
		$required   = array( 'expected_site_id', 'expected_version' );
		$properties = array(
			'expected_site_id' => array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			),
			'expected_version' => array(
				'type'      => 'string',
				'pattern'   => '^\d+\.\d+\.\d+(?:-beta\.[1-9]\d*)?$',
				'minLength' => 5,
				'maxLength' => 32,
			),
		);

		if ( $require_approval ) {
			$required[]                = 'approval_id';
			$properties['approval_id'] = array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{32}$',
			);
		}

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => $required,
			'properties'           => $properties,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function approval_status_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'approval_id' ),
			'properties'           => array(
				'approval_id' => array(
					'type'    => 'string',
					'pattern' => '^[a-f0-9]{32}$',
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
			'additionalProperties' => true,
			'required'             => array( 'success' ),
			'properties'           => array(
				'success' => array( 'type' => 'boolean' ),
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

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code ): array {
		return array(
			'success'           => false,
			'from_version'      => Version::NUMBER,
			'installed_version' => Version::NUMBER,
			'error_code'        => $code,
			'error_message'     => 'The update cannot proceed without a matching, single-use WordPress administrator approval.',
		);
	}

	private function __construct() {
	}
}
