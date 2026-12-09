<?php
/**
 * WordPress Abilities registration.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\WordPress;

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Divi\Detector as DiviDetector;
use CodeLearner\Divi5WooCommerceMCP\Divi\LayoutManager as DiviLayoutManager;
use CodeLearner\Divi5WooCommerceMCP\Divi\LocalBrowserEngine;
use CodeLearner\Divi5WooCommerceMCP\Updates\SelfUpdater;
use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\Version;
use CodeLearner\Divi5WooCommerceMCP\WooCommerce\Detector as WooCommerceDetector;

final class Abilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'MCP Bridge for Divi 5 and WooCommerce', 'mcp-bridge-for-divi-woocommerce' ),
				'description' => __( 'Capabilities exposed by MCP Bridge for Divi 5 and WooCommerce.', 'mcp-bridge-for-divi-woocommerce' ),
			)
		);
	}

	public static function register_abilities(): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/site-describe',
			array(
				'label'               => __( 'Describe the connected WordPress site identity', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Returns a persistent site fingerprint, configured hosts and MCP endpoint. An alias is never claimed verified without independent evidence.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'site_describe' ),
				'permission_callback' => array( self::class, 'can_get_status' ),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'properties'           => array(
						'site_id'          => array( 'type' => 'string' ),
						'site_url'         => array( 'type' => 'string' ),
						'wordpress_url'    => array( 'type' => 'string' ),
						'site_host'        => array( 'type' => 'string' ),
						'wordpress_host'   => array( 'type' => 'string' ),
						'mcp_endpoint'     => array( 'type' => 'string' ),
						'blog_id'          => array( 'type' => 'integer' ),
						'is_multisite'     => array( 'type' => 'boolean' ),
						'identity_status'  => array( 'type' => 'string' ),
						'aliases_verified' => array( 'type' => 'boolean' ),
						'success'          => array( 'type' => 'boolean' ),
						'error_code'       => array( 'type' => 'string' ),
						'error_message'    => array( 'type' => 'string' ),
					),
				),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/get-status',
			array(
				'label'               => __( 'Get integration status', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Returns the connected WordPress site URL, host, MCP endpoint, plugin version, Divi 5 and WooCommerce status without modifying the site.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'get_status' ),
				'permission_callback' => array( self::class, 'can_get_status' ),
				'output_schema'       => array(
					'type'       => 'object',
					'required'   => array( 'plugin_version', 'site_id', 'site_url', 'site_host', 'wordpress_url', 'mcp_endpoint', 'divi_detected', 'divi_native_authoring', 'woocommerce_detected' ),
					'properties' => array(
						'plugin_version'          => array( 'type' => 'string' ),
						'site_id'                 => array( 'type' => 'string' ),
						'installed_release_type'  => array( 'type' => 'string' ),
						'installed_beta_number'   => array( 'type' => array( 'integer', 'null' ) ),
						'selected_update_channel' => array( 'type' => 'string' ),
						'site_url'                => array( 'type' => 'string' ),
						'site_host'               => array( 'type' => 'string' ),
						'wordpress_url'           => array( 'type' => 'string' ),
						'mcp_endpoint'            => array( 'type' => 'string' ),
						'divi_detected'           => array( 'type' => 'boolean' ),
						'divi_native_authoring'   => array( 'type' => 'boolean' ),
						'woocommerce_detected'    => array( 'type' => 'boolean' ),
						'local_browser'           => array(
							'type'                 => 'object',
							'additionalProperties' => true,
						),
					),
				),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/get-access-profile',
			array(
				'label'               => __( 'Describe my WordPress MCP access', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Returns only the capabilities of the WordPress user who authorized this connection, evaluated now; it does not grant capabilities or reveal other users.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'get_access_profile' ),
				'permission_callback' => array( self::class, 'can_get_status' ),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'required'             => array( 'success', 'error_code', 'error_message' ),
					'properties'           => array(
						'success'       => array( 'type' => 'boolean' ),
						'user_id'       => array( 'type' => 'integer' ),
						'site_url'      => array( 'type' => 'string' ),
						'site_id'       => array( 'type' => 'string' ),
						'capabilities'  => array( 'type' => 'object' ),
						'error_code'    => array( 'type' => array( 'string', 'null' ) ),
						'error_message' => array( 'type' => array( 'string', 'null' ) ),
					),
				),
				'meta'                => self::mcp_meta( true, false, true ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/get-update-status',
			array(
				'label'               => __( 'Get plugin update status', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Checks the configured stable-only or latest-including-beta GitHub release channel for this plugin only.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'get_update_status' ),
				'permission_callback' => array( self::class, 'can_get_status' ),
				'output_schema'       => array(
					'type'       => 'object',
					'required'   => array(
						'current_version',
						'available_version',
						'update_available',
						'source',
						'release_channel',
						'checked_at',
						'github_updates_enabled',
					),
					'properties' => array(
						'current_version'        => array( 'type' => 'string' ),
						'available_version'      => array( 'type' => array( 'string', 'null' ) ),
						'update_available'       => array( 'type' => 'boolean' ),
						'source'                 => array( 'type' => 'string' ),
						'release_channel'        => array( 'type' => 'string' ),
						'checked_at'             => array( 'type' => 'string' ),
						'github_updates_enabled' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => self::mcp_meta( true, false, false ),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/update-self',
			array(
				'label'               => __( 'Update this plugin', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Updates only this plugin to the selected channel stable or beta GitHub release specified exactly by expected_version.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'update_self' ),
				'permission_callback' => array( self::class, 'can_update_self' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'expected_version' ),
					'additionalProperties' => false,
					'properties'           => array(
						'expected_version' => array(
							'type'      => 'string',
							'pattern'   => '^\\d+\\.\\d+\\.\\d+(?:-beta\\.[1-9]\\d*)?$',
							'minLength' => 5,
							'maxLength' => 32,
						),
						'expected_site_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'required'   => array(
						'from_version',
						'target_version',
						'success',
						'installed_version',
						'error_code',
						'error_message',
					),
					'properties' => array(
						'from_version'      => array( 'type' => 'string' ),
						'target_version'    => array( 'type' => array( 'string', 'null' ) ),
						'success'           => array( 'type' => 'boolean' ),
						'installed_version' => array( 'type' => 'string' ),
						'error_code'        => array( 'type' => array( 'string', 'null' ) ),
						'error_message'     => array( 'type' => array( 'string', 'null' ) ),
					),
				),
				'meta'                => self::mcp_meta( false, true, false ),
			)
		);
	}

	/**
	 * Describe the authenticated WordPress site identity without asserting unverified domain aliases.
	 *
	 * @return array<string, mixed>
	 */
	public static function site_describe(): array {
		if ( ! self::can_get_status() ) {
			return DelegatedPermissions::forbidden();
		}

		return SiteIdentity::describe();
	}

	/**
	 * Return current integration status, including safe on-host browser diagnostics.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_status(): array {
		if ( ! self::can_get_status() ) {
			return DelegatedPermissions::forbidden();
		}

		return array(
			'plugin_version'          => Version::NUMBER,
			'site_id'                 => SiteIdentity::id(),
			'installed_release_type'  => Version::release_type(),
			'installed_beta_number'   => Version::beta_number(),
			'selected_update_channel' => Settings::get_release_channel(),
			'site_url'                => home_url( '/' ),
			'site_host'               => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
			'wordpress_url'           => site_url( '/' ),
			'mcp_endpoint'            => rest_url( 'mcp/mcp-oauth-server' ),
			'divi_detected'           => DiviDetector::is_available(),
			'divi_native_authoring'   => DiviLayoutManager::is_native_authoring_available(),
			'woocommerce_detected'    => WooCommerceDetector::is_available(),
			'local_browser'           => LocalBrowserEngine::diagnostics(),
		);
	}

	/**
	 * Return a freshly checked update status for this plugin.
	 *
	 * @return array<string, bool|string|null>
	 */
	public static function get_update_status(): array {
		if ( ! self::can_get_status() ) {
			return DelegatedPermissions::forbidden();
		}

		return SelfUpdater::get_status();
	}

	/**
	 * Update only this plugin to the requested available version.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, bool|string|null>
	 */
	public static function update_self( array $input ): array {
		if ( ! self::can_update_self() ) {
			return array(
				'from_version'      => Version::NUMBER,
				'target_version'    => null,
				'success'           => false,
				'installed_version' => Version::NUMBER,
				'error_code'        => 'forbidden',
				'error_message'     => 'Only a WordPress user allowed to update plugins may update the MCP bridge.',
			);
		}

		return SelfUpdater::update_self( $input );
	}

	/**
	 * Return the live capabilities of the OAuth-authorizing WordPress user.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_access_profile(): array {
		return DelegatedPermissions::profile();
	}

	public static function can_get_status(): bool {
		return DelegatedPermissions::can( 'read' );
	}

	public static function can_update_self(): bool {
		return DelegatedPermissions::can( 'update_plugins' );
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
,
							'minLength' => 5,
							'maxLength' => 32,
						),
						'expected_site_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'required'   => array(
						'from_version',
						'target_version',
						'success',
						'installed_version',
						'error_code',
						'error_message',
					),
					'properties' => array(
						'from_version'      => array( 'type' => 'string' ),
						'target_version'    => array( 'type' => array( 'string', 'null' ) ),
						'success'           => array( 'type' => 'boolean' ),
						'installed_version' => array( 'type' => 'string' ),
						'error_code'        => array( 'type' => array( 'string', 'null' ) ),
						'error_message'     => array( 'type' => array( 'string', 'null' ) ),
					),
				),
				'meta'                => self::mcp_meta( false, true, false ),
			)
		);
	}

	/**
	 * Return current integration status, including safe on-host browser diagnostics.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_status(): array {
		if ( ! self::can_get_status() ) {
			return DelegatedPermissions::forbidden();
		}

		return array(
			'plugin_version'          => Version::NUMBER,
			'installed_release_type'  => Version::release_type(),
			'installed_beta_number'   => Version::beta_number(),
			'selected_update_channel' => Settings::get_release_channel(),
			'site_url'                => home_url( '/' ),
			'site_host'               => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
			'wordpress_url'           => site_url( '/' ),
			'mcp_endpoint'            => rest_url( 'mcp/mcp-oauth-server' ),
			'divi_detected'           => DiviDetector::is_available(),
			'divi_native_authoring'   => DiviLayoutManager::is_native_authoring_available(),
			'woocommerce_detected'    => WooCommerceDetector::is_available(),
			'local_browser'           => LocalBrowserEngine::diagnostics(),
		);
	}

	/**
	 * Return a freshly checked update status for this plugin.
	 *
	 * @return array<string, bool|string|null>
	 */
	public static function get_update_status(): array {
		if ( ! self::can_get_status() ) {
			return DelegatedPermissions::forbidden();
		}

		return SelfUpdater::get_status();
	}

	/**
	 * Update only this plugin to the requested available version.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, bool|string|null>
	 */
	public static function update_self( array $input ): array {
		if ( ! self::can_update_self() ) {
			return array(
				'from_version'      => Version::NUMBER,
				'target_version'    => null,
				'success'           => false,
				'installed_version' => Version::NUMBER,
				'error_code'        => 'forbidden',
				'error_message'     => 'Only a WordPress user allowed to update plugins may update the MCP bridge.',
			);
		}

		return SelfUpdater::update_self( $input );
	}

	/**
	 * Return the live capabilities of the OAuth-authorizing WordPress user.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_access_profile(): array {
		return DelegatedPermissions::profile();
	}

	public static function can_get_status(): bool {
		return DelegatedPermissions::can( 'read' );
	}

	public static function can_update_self(): bool {
		return DelegatedPermissions::can( 'update_plugins' );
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
,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'required'   => array(
						'from_version',
						'target_version',
						'success',
						'installed_version',
						'error_code',
						'error_message',
					),
					'properties' => array(
						'from_version'      => array( 'type' => 'string' ),
						'target_version'    => array( 'type' => array( 'string', 'null' ) ),
						'success'           => array( 'type' => 'boolean' ),
						'installed_version' => array( 'type' => 'string' ),
						'error_code'        => array( 'type' => array( 'string', 'null' ) ),
						'error_message'     => array( 'type' => array( 'string', 'null' ) ),
					),
				),
				'meta'                => self::mcp_meta( false, true, false ),
			)
		);
	}

	/**
	 * Return current integration status, including safe on-host browser diagnostics.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_status(): array {
		if ( ! self::can_get_status() ) {
			return DelegatedPermissions::forbidden();
		}

		return array(
			'plugin_version'          => Version::NUMBER,
			'installed_release_type'  => Version::release_type(),
			'installed_beta_number'   => Version::beta_number(),
			'selected_update_channel' => Settings::get_release_channel(),
			'site_url'                => home_url( '/' ),
			'site_host'               => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
			'wordpress_url'           => site_url( '/' ),
			'mcp_endpoint'            => rest_url( 'mcp/mcp-oauth-server' ),
			'divi_detected'           => DiviDetector::is_available(),
			'divi_native_authoring'   => DiviLayoutManager::is_native_authoring_available(),
			'woocommerce_detected'    => WooCommerceDetector::is_available(),
			'local_browser'           => LocalBrowserEngine::diagnostics(),
		);
	}

	/**
	 * Return a freshly checked update status for this plugin.
	 *
	 * @return array<string, bool|string|null>
	 */
	public static function get_update_status(): array {
		if ( ! self::can_get_status() ) {
			return DelegatedPermissions::forbidden();
		}

		return SelfUpdater::get_status();
	}

	/**
	 * Update only this plugin to the requested available version.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, bool|string|null>
	 */
	public static function update_self( array $input ): array {
		if ( ! self::can_update_self() ) {
			return array(
				'from_version'      => Version::NUMBER,
				'target_version'    => null,
				'success'           => false,
				'installed_version' => Version::NUMBER,
				'error_code'        => 'forbidden',
				'error_message'     => 'Only a WordPress user allowed to update plugins may update the MCP bridge.',
			);
		}

		return SelfUpdater::update_self( $input );
	}

	/**
	 * Return the live capabilities of the OAuth-authorizing WordPress user.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_access_profile(): array {
		return DelegatedPermissions::profile();
	}

	public static function can_get_status(): bool {
		return DelegatedPermissions::can( 'read' );
	}

	public static function can_update_self(): bool {
		return DelegatedPermissions::can( 'update_plugins' );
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
