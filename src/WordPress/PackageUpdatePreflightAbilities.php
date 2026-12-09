<?php
/**
 * Read-only package update preflights using cached WordPress release hints.
 *
 * These plans are evidence for a future, independently approved executor:
 * they never install, activate, upgrade, download or grant permission.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\WordPress;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

final class PackageUpdatePreflightAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	private const CACHE_MAX_AGE_SECONDS = 43200;

	private const MAX_VERSION_BYTES = 64;

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		self::register(
			'wp-plan-plugin-update',
			__( 'Preflight a specific WordPress plugin update', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Check a specific installed plugin and expected version against bounded cached WordPress update metadata; read-only, no download or installation.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'plan_plugin' ),
			array( self::class, 'can_plan_plugin' ),
			self::schema( 'plugin_file' )
		);
		self::register(
			'wp-plan-theme-update',
			__( 'Preflight a specific WordPress theme update', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Check an installed theme and expected version against cached WordPress update hints, with a matching site and current update_themes permission; no changes.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'plan_theme' ),
			array( self::class, 'can_plan_theme' ),
			self::schema( 'stylesheet' )
		);
		self::register(
			'wp-plan-core-update',
			__( 'Preflight a specific WordPress Core update', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Check cached WordPress Core upgrade recommendations against the exact site and expected from/to versions; never runs a Core update.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'plan_core' ),
			array( self::class, 'can_plan_core' ),
			self::schema( '' )
		);
	}

	/**
	 * @param array<string, mixed> $schema Required input schema.
	 */
	private static function register(
		string $suffix,
		string $label,
		string $description,
		callable $execute,
		callable $permission,
		array $schema
	): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/' . $suffix,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'execute_callback'    => $execute,
				'permission_callback' => $permission,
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
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $input Current site.
	 */
	public static function can_plan_plugin( array $input = array() ): bool {
		return self::can_plan( $input, 'update_plugins' );
	}

	/**
	 * @param array<string, mixed> $input Current site.
	 */
	public static function can_plan_theme( array $input = array() ): bool {
		return self::can_plan( $input, 'update_themes' );
	}

	/**
	 * @param array<string, mixed> $input Current site.
	 */
	public static function can_plan_core( array $input = array() ): bool {
		return self::can_plan( $input, 'update_core' );
	}

	/**
	 * @param array<string, mixed> $input Current site.
	 */
	private static function can_plan( array $input, string $update_capability ): bool {
		return DelegatedPermissions::can( 'manage_options' ) &&
			DelegatedPermissions::can( $update_capability ) &&
			SiteIdentity::matches( $input['expected_site_id'] ?? null );
	}

	/**
	 * @param array<string, mixed> $input Exact plugin and expected versions.
	 * @return array<string, mixed>
	 */
	public static function plan_plugin( array $input ): array {
		if ( ! self::can_plan_plugin( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$file = $input['plugin_file'] ?? null;
		if ( ! self::valid_plugin_file( $file ) || ! self::valid_versions( $input ) ) {
			return self::failure( 'invalid_resource_or_version' );
		}

		if ( ! defined( 'ABSPATH' ) ) {
			return self::failure( 'wordpress_runtime_unavailable' );
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		if ( ! is_array( $plugins ) || ! isset( $plugins[ $file ] ) ||
			! is_array( $plugins[ $file ] ) ) {
			return self::failure( 'plugin_not_installed' );
		}

		$installed = $plugins[ $file ]['Version'] ?? '';
		if ( ! is_string( $installed ) ||
			! hash_equals( $installed, $input['expected_installed_version'] ) ) {
			return self::failure( 'installed_version_changed' );
		}

		$transient = get_site_transient( 'update_plugins' );
		$age       = self::cache_age_seconds( $transient );
		if ( null === $age ) {
			return self::failure( 'update_cache_missing_or_stale' );
		}

		$record = isset( $transient->response ) && is_array( $transient->response ) ?
			( $transient->response[ $file ] ?? null ) : null;
		if ( ! is_object( $record ) || ! isset( $record->new_version ) ||
			! is_string( $record->new_version ) ) {
			return self::failure( 'no_matching_cached_update' );
		}

		if ( ! self::exact_upgrade( $installed, $record->new_version, $input['expected_target_version'] ) ) {
			return self::failure( 'target_version_mismatch_or_not_upgrade' );
		}

		return self::plan_result(
			'plugin',
			$file,
			$installed,
			$record->new_version,
			$age,
			array(
				'currently_active'         => function_exists( 'is_plugin_active' ) && is_plugin_active( $file ),
				'currently_network_active' => function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $file ),
				'route'                    => 'future_wordpress_plugin_upgrader',
			)
		);
	}

	/**
	 * @param array<string, mixed> $input Exact theme and expected versions.
	 * @return array<string, mixed>
	 */
	public static function plan_theme( array $input ): array {
		if ( ! self::can_plan_theme( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$stylesheet = $input['stylesheet'] ?? null;
		if ( ! self::valid_stylesheet( $stylesheet ) || ! self::valid_versions( $input ) ) {
			return self::failure( 'invalid_resource_or_version' );
		}

		$themes = wp_get_themes();
		if ( ! is_array( $themes ) || ! isset( $themes[ $stylesheet ] ) ||
			! ( $themes[ $stylesheet ] instanceof \WP_Theme ) ) {
			return self::failure( 'theme_not_installed' );
		}

		$theme     = $themes[ $stylesheet ];
		$installed = (string) $theme->get( 'Version' );
		if ( ! hash_equals( $installed, $input['expected_installed_version'] ) ) {
			return self::failure( 'installed_version_changed' );
		}

		$transient = get_site_transient( 'update_themes' );
		$age       = self::cache_age_seconds( $transient );
		if ( null === $age ) {
			return self::failure( 'update_cache_missing_or_stale' );
		}

		$record = isset( $transient->response ) && is_array( $transient->response ) ?
			( $transient->response[ $stylesheet ] ?? null ) : null;
		if ( ! is_array( $record ) || ! isset( $record['new_version'] ) ||
			! is_string( $record['new_version'] ) ) {
			return self::failure( 'no_matching_cached_update' );
		}

		if ( ! self::exact_upgrade( $installed, $record['new_version'], $input['expected_target_version'] ) ) {
			return self::failure( 'target_version_mismatch_or_not_upgrade' );
		}

		return self::plan_result(
			'theme',
			$stylesheet,
			$installed,
			$record['new_version'],
			$age,
			array(
				'currently_active' => get_stylesheet() === $stylesheet,
				'is_parent_theme'  => get_template() === $stylesheet,
				'route'            => 'future_wordpress_theme_upgrader',
			)
		);
	}

	/**
	 * @param array<string, mixed> $input Exact installed and recommended versions.
	 * @return array<string, mixed>
	 */
	public static function plan_core( array $input ): array {
		if ( ! self::can_plan_core( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		if ( ! self::valid_versions( $input ) ) {
			return self::failure( 'invalid_resource_or_version' );
		}

		$installed = (string) get_bloginfo( 'version' );
		if ( ! hash_equals( $installed, $input['expected_installed_version'] ) ) {
			return self::failure( 'installed_version_changed' );
		}

		$transient = get_site_transient( 'update_core' );
		$age       = self::cache_age_seconds( $transient );
		if ( null === $age ) {
			return self::failure( 'update_cache_missing_or_stale' );
		}

		$updates = isset( $transient->updates ) && is_array( $transient->updates ) ? $transient->updates : array();
		foreach ( $updates as $update ) {
			if ( ! is_object( $update ) ||
				! isset( $update->response, $update->current ) ||
				'upgrade' !== $update->response || ! is_string( $update->current ) ||
				! self::exact_upgrade( $installed, $update->current, $input['expected_target_version'] ) ) {
				continue;
			}

			return self::plan_result(
				'core',
				'wordpress-core',
				$installed,
				$update->current,
				$age,
				array(
					'route'         => 'future_wordpress_core_upgrader',
					'network_scope' => is_multisite(),
				)
			);
		}

		return self::failure( 'no_matching_cached_update' );
	}

	/**
	 * Freshness here is only for cached *advisory metadata*. It cannot
	 * authenticate a download source or prove availability on the network.
	 *
	 * @param mixed $transient WordPress update transient.
	 * @return int|null Cache age or null when missing/stale/clock-invalid.
	 */
	private static function cache_age_seconds( $transient ): ?int {
		if ( ! is_object( $transient ) || ! isset( $transient->last_checked ) ||
			! is_numeric( $transient->last_checked ) ) {
			return null;
		}

		$age = time() - (int) $transient->last_checked;
		return $age >= 0 && $age <= self::CACHE_MAX_AGE_SECONDS ? $age : null;
	}

	/**
	 * Strict equality also prevents a caller from substituting a cached
	 * update recommendation for a different version.
	 */
	private static function exact_upgrade( string $installed, string $available, string $expected ): bool {
		return self::valid_version( $installed ) && self::valid_version( $available ) &&
			hash_equals( $available, $expected ) &&
			version_compare( $available, $installed, '>' );
	}

	/**
	 * @param array<string, mixed> $input Expected versions.
	 */
	private static function valid_versions( array $input ): bool {
		return self::valid_version( $input['expected_installed_version'] ?? null ) &&
			self::valid_version( $input['expected_target_version'] ?? null );
	}

	/**
	 * WordPress plugin paths are identifiers here, never filesystem access.
	 *
	 * @param mixed $candidate Untrusted plugin key.
	 */
	private static function valid_plugin_file( $candidate ): bool {
		return is_string( $candidate ) && strlen( $candidate ) <= 255 &&
			1 === preg_match( '/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*(?:\/[a-zA-Z0-9_-][a-zA-Z0-9._-]*)*\.php$/D', $candidate ) &&
			false === strpos( $candidate, '..' );
	}

	/**
	 * @param mixed $candidate Theme stylesheet key.
	 */
	private static function valid_stylesheet( $candidate ): bool {
		return is_string( $candidate ) && strlen( $candidate ) <= 128 &&
			1 === preg_match( '/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*$/D', $candidate ) &&
			false === strpos( $candidate, '..' );
	}

	/**
	 * @param mixed $candidate WordPress version syntax.
	 */
	private static function valid_version( $candidate ): bool {
		return is_string( $candidate ) && strlen( $candidate ) <= self::MAX_VERSION_BYTES &&
			1 === preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9._+-]*$/D', $candidate );
	}

	/**
	 * @param array<string, mixed> $context Read-only flags.
	 * @return array<string, mixed>
	 */
	private static function plan_result(
		string $kind,
		string $resource_id,
		string $installed,
		string $target,
		int $age,
		array $context
	): array {
		return array_merge(
			array(
				'success'                       => true,
				'site_id'                       => SiteIdentity::id(),
				'kind'                          => $kind,
				'resource_id'                   => $resource_id,
				'installed_version'             => $installed,
				'target_version'                => $target,
				'cached_update_age_seconds'     => $age,
				'update_source'                 => 'wordpress_cached_update_transient',
				'candidate_matched'             => true,
				'performed_network_request'     => false,
				'downloaded_package'            => false,
				'modified_wordpress'            => false,
				'can_execute_from_this_ability' => false,
				'requires_backup'               => true,
				'requires_separate_approval'    => true,
				'requires_source_validation'    => true,
				'requires_live_recheck'         => true,
			),
			$context
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function schema( string $resource_field ): array {
		$properties = array(
			'expected_site_id'           => array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			),
			'expected_installed_version' => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => self::MAX_VERSION_BYTES,
			),
			'expected_target_version'    => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => self::MAX_VERSION_BYTES,
			),
		);

		$required = array( 'expected_site_id', 'expected_installed_version', 'expected_target_version' );
		if ( 'plugin_file' === $resource_field ) {
			$properties['plugin_file'] = array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 255,
			);
			$required[]                = 'plugin_file';
		} elseif ( 'stylesheet' === $resource_field ) {
			$properties['stylesheet'] = array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 128,
			);
			$required[]               = 'stylesheet';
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
	private static function failure( string $code ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'No executable update is authorized. The site, WordPress permissions, package version or cached advisory update metadata did not match.',
		);
	}

	private function __construct() {
	}
}
