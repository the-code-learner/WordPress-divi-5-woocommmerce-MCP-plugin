<?php
/**
 * MCP-scoped self-update operations.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Updates;

use CodeLearner\Divi5WooCommerceMCP\Audit\Logger;
use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\Version;

final class SelfUpdater {
	private const STATUS_ACTION = 'divi5-woocommerce-mcp/get-update-status';

	private const UPDATE_ACTION = 'divi5-woocommerce-mcp/update-self';

	private const SOURCE = 'github-release';

	/**
	 * Force an update check and return status for this plugin only.
	 *
	 * @return array<string, bool|string|null>
	 */
	public static function get_status(): array {
		$enabled           = GitHubUpdater::is_enabled();
		$channel           = Settings::get_release_channel();
		$current_version   = Version::NUMBER;
		$available_version = null;
		$plugin_basename   = plugin_basename( DIVI5_WC_MCP_FILE );

		if ( $enabled ) {
			$update = GitHubUpdater::force_check();

			if ( '' === self::validate_candidate( $update, $current_version, $plugin_basename, $channel ) ) {
				$available_version = (string) $update->version;
			}
		}

		$result = array(
			'current_version'        => $current_version,
			'available_version'      => $available_version,
			'update_available'       => null !== $available_version,
			'source'                 => self::SOURCE,
			'release_channel'        => $channel,
			'checked_at'             => gmdate( 'c' ),
			'github_updates_enabled' => $enabled,
		);

		Logger::record(
			self::STATUS_ACTION,
			array(
				'user_id'                => get_current_user_id(),
				'current_version'        => $current_version,
				'available_version'      => $available_version,
				'update_available'       => null !== $available_version,
				'github_updates_enabled' => $enabled,
			)
		);

		return $result;
	}

	/**
	 * Update this plugin to the exact expected stable GitHub release.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, bool|string|null>
	 */
	public static function update_self( array $input ): array {
		$from_version = Version::NUMBER;
		$expected     = isset( $input['expected_version'] ) && is_string( $input['expected_version'] )
			? trim( $input['expected_version'] )
			: '';

		// Optional for legacy update-self callers, mandatory for new
		// cross-site-sensitive Abilities. Preserve the existing updater path.
		if ( '' === SiteIdentity::id() ) {
			return self::failure( $from_version, null, 'site_identity_unavailable', 'WordPress site identity could not be established.' );
		}
		if ( array_key_exists( 'expected_site_id', $input ) && ! SiteIdentity::matches( $input['expected_site_id'] ) ) {
			return self::failure( $from_version, null, 'site_identity_mismatch', 'The expected WordPress site does not match the current installation.' );
		}

		if ( ! DelegatedPermissions::can( 'update_plugins' ) ) {
			return self::failure( $from_version, null, 'forbidden', 'The current WordPress user cannot update plugins.' );
		}

		if ( ! GitHubUpdater::is_enabled() ) {
			return self::failure( $from_version, null, 'github_updates_disabled', 'GitHub updates are disabled.' );
		}

		$channel         = Settings::get_release_channel();
		$plugin_basename = plugin_basename( DIVI5_WC_MCP_FILE );
		$update          = GitHubUpdater::force_check();
		$candidate_error = self::validate_candidate( $update, $from_version, $plugin_basename, $channel );

		if ( '' !== $candidate_error ) {
			return self::failure( $from_version, null, $candidate_error, self::candidate_error_message( $candidate_error ) );
		}

		$target_version = (string) $update->version;

		if ( ! self::expected_version_matches( $expected, $target_version ) ) {
			return self::failure(
				$from_version,
				$target_version,
				'expected_version_mismatch',
				'The available version does not match expected_version.'
			);
		}

		if ( ! defined( 'ABSPATH' ) ) {
			return self::failure( $from_version, $target_version, 'wordpress_runtime_unavailable', 'WordPress update runtime is unavailable.' );
		}

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		if ( ! class_exists( '\Plugin_Upgrader' ) || ! class_exists( '\Automatic_Upgrader_Skin' ) ) {
			return self::failure( $from_version, $target_version, 'upgrader_unavailable', 'WordPress plugin upgrader is unavailable.' );
		}

		$activation_state = PluginActivationState::capture( $plugin_basename );
		$skin             = new \Automatic_Upgrader_Skin();
		$upgrader         = new \Plugin_Upgrader( $skin );
		// A single-plugin upgrade keeps WordPress maintenance mode confined
		// to the actual install hooks, after the potentially slow package
		// download/unpack. bulk_upgrade() enables site-wide maintenance
		// before those steps, which is unsafe for the ~195 MiB browser ZIP
		// on resource-constrained PHP hosting.
		$result            = $upgrader->upgrade(
			$plugin_basename,
			array(
				'clear_update_cache' => false,
			)
		);
		$activation_error  = $activation_state->restore( $plugin_basename );
		$installed_version = self::read_installed_version();

		if ( '' !== $activation_error ) {
			return self::failure(
				$from_version,
				$target_version,
				$activation_error,
				'WordPress could not restore the plugin activation state after the update attempt.',
				$installed_version
			);
		}

		if ( is_wp_error( $result ) ) {
			$error_code = sanitize_key( (string) $result->get_error_code() );

			return self::failure(
				$from_version,
				$target_version,
				'' !== $error_code ? 'upgrade_' . $error_code : 'upgrade_failed',
				'WordPress could not update the plugin.',
				$installed_version
			);
		}

		if ( ! self::single_plugin_upgrade_succeeded( $result ) ) {
			return self::failure(
				$from_version,
				$target_version,
				'upgrade_failed',
				'WordPress could not update the plugin.',
				$installed_version
			);
		}

		$success = $target_version === $installed_version;

		if ( ! $success ) {
			return self::failure(
				$from_version,
				$target_version,
				'installed_version_mismatch',
				'The installed plugin version could not be verified after the update.',
				$installed_version
			);
		}

		$output = array(
			'from_version'      => $from_version,
			'target_version'    => $target_version,
			'success'           => true,
			'installed_version' => $installed_version,
			'error_code'        => null,
			'error_message'     => null,
		);

		Logger::record(
			self::UPDATE_ACTION,
			array(
				'user_id'            => get_current_user_id(),
				'from_version'       => $from_version,
				'target_version'     => $target_version,
				'installed_version'  => $installed_version,
				'success'            => true,
				'was_active'         => $activation_state->was_active(),
				'was_network_active' => $activation_state->was_network_active(),
			)
		);

		return $output;
	}

	/**
	 * The WordPress single-plugin upgrader reports true only on success;
	 * null, false, a WP_Error or any other value must never be accepted.
	 *
	 * @param mixed $result WordPress Plugin_Upgrader::upgrade() return value.
	 */
	private static function single_plugin_upgrade_succeeded( $result ): bool {
		return true === $result;
	}

	/**
	 * Validate update metadata without accepting arbitrary sources or plugin paths.
	 *
	 * @param mixed  $update          Update metadata.
	 * @param string $current_version Current plugin version.
	 * @param string $plugin_basename Current plugin basename.
	 */
	public static function validate_candidate( $update, string $current_version, string $plugin_basename, string $release_channel = Settings::RELEASE_CHANNEL_STABLE ): string {
		if ( ! is_object( $update ) || ! isset( $update->version ) || ! is_string( $update->version ) ) {
			return 'no_update_available';
		}

		if ( ! GitHubUpdater::is_supported_version( $update->version ) ) {
			return 'invalid_release_version';
		}

		if ( Settings::RELEASE_CHANNEL_LATEST !== $release_channel && false !== strpos( $update->version, '-beta.' ) ) {
			return 'prerelease_not_allowed';
		}

		if ( ! version_compare( $update->version, $current_version, '>' ) ) {
			return 'no_update_available';
		}

		if ( isset( $update->filename ) && (string) $update->filename !== $plugin_basename ) {
			return 'invalid_plugin_target';
		}

		if ( ! isset( $update->download_url ) || ! is_string( $update->download_url ) || ! GitHubUpdater::is_release_asset_url( $update->download_url, $update->version ) ) {
			return 'invalid_update_source';
		}

		return '';
	}

	public static function expected_version_matches( string $expected_version, string $available_version ): bool {
		if ( '' === $expected_version || ! GitHubUpdater::is_supported_version( $expected_version ) ) {
			return false;
		}

		return hash_equals( $available_version, $expected_version );
	}

	private static function read_installed_version(): string {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$data = get_plugin_data( DIVI5_WC_MCP_FILE, false, false );

		return isset( $data['Version'] ) && is_string( $data['Version'] ) ? $data['Version'] : '';
	}

	private static function candidate_error_message( string $error_code ): string {
		$messages = array(
			'no_update_available'     => 'No newer eligible GitHub release is available on the selected update channel.',
			'invalid_release_version' => 'The detected release version is not an accepted stable/beta version.',
			'prerelease_not_allowed'  => 'Beta updates are disabled by the selected release channel.',
			'invalid_plugin_target'   => 'The detected update does not target this plugin.',
			'invalid_update_source'   => 'The detected update package is not the allowed release asset.',
		);

		return isset( $messages[ $error_code ] ) ? $messages[ $error_code ] : 'The update candidate was rejected.';
	}

	/**
	 * Build a sanitized failure result and audit event.
	 *
	 * @return array<string, bool|string|null>
	 */
	private static function failure(
		string $from_version,
		?string $target_version,
		string $error_code,
		string $error_message,
		string $installed_version = ''
	): array {
		$output = array(
			'from_version'      => $from_version,
			'target_version'    => $target_version,
			'success'           => false,
			'installed_version' => '' !== $installed_version ? $installed_version : $from_version,
			'error_code'        => $error_code,
			'error_message'     => $error_message,
		);

		Logger::record(
			self::UPDATE_ACTION,
			array(
				'user_id'           => get_current_user_id(),
				'from_version'      => $from_version,
				'target_version'    => $target_version,
				'installed_version' => $output['installed_version'],
				'success'           => false,
				'error_code'        => $error_code,
			)
		);

		return $output;
	}

	private function __construct() {
	}
}
