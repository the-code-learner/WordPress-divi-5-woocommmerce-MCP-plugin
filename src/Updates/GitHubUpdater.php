<?php
/**
 * Temporary GitHub release updater.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Updates;

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use YahnisElsts\PluginUpdateChecker\v5\PucFactory;
use YahnisElsts\PluginUpdateChecker\v5p7\Vcs\Api;
use YahnisElsts\PluginUpdateChecker\v5p7\Vcs\Reference;

final class GitHubUpdater {
	private const REPOSITORY_URL = 'https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/';

	private const DISTRIBUTION_SLUG = 'mcp-bridge-for-divi-woocommerce';

	private const RELEASE_ASSET_PATTERN = '/^mcp-bridge-for-divi-woocommerce\.zip$/i';

	private const LATEST_RELEASE_STRATEGY = 'latest_release';

	private const REQUIRE_RELEASE_ASSETS = 2;

	private const RELEASES_TO_SCAN = 100;

	private const RELEASES_API_ENDPOINT = 'https://api.github.com/repos/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases?per_page=100';

	/**
	 * Keep the checker alive for the full request.
	 *
	 * @var object|null
	 */
	private static $checker = null;

	public static function boot(): void {
		if ( null !== self::$checker || ! self::is_enabled() ) {
			return;
		}

		if ( ! class_exists( PucFactory::class ) ) {
			add_action( 'admin_notices', array( self::class, 'render_missing_dependency_notice' ) );
			return;
		}

		$checker = PucFactory::buildUpdateChecker(
			self::REPOSITORY_URL,
			DIVI5_WC_MCP_FILE,
			self::DISTRIBUTION_SLUG
		);

		$checker->addFilter(
			'vcs_update_detection_strategies',
			array( self::class, 'filter_update_detection_strategies' )
		);

		$api = $checker->getVcsApi();

		if ( is_object( $api ) && method_exists( $api, 'setReleaseFilter' ) ) {
			$release_filter_type = Settings::RELEASE_CHANNEL_LATEST === Settings::get_release_channel()
				? Api::RELEASE_FILTER_ALL
				: Api::RELEASE_FILTER_SKIP_PRERELEASE;
			$api->setReleaseFilter(
				array( self::class, 'is_eligible_release' ),
				$release_filter_type,
				self::RELEASES_TO_SCAN
			);
		}

		if ( is_object( $api ) && method_exists( $api, 'enableReleaseAssets' ) ) {
			$api->enableReleaseAssets(
				self::RELEASE_ASSET_PATTERN,
				self::REQUIRE_RELEASE_ASSETS
			);
		}

		self::$checker = $checker;
	}

	/**
	 * Force a real remote update check through Plugin Update Checker.
	 *
	 * @return object|null Available update metadata, or null when no update is available.
	 */
	public static function force_check() {
		if ( ! self::is_enabled() ) {
			return null;
		}

		if ( null === self::$checker ) {
			self::boot();
		}

		if ( ! is_object( self::$checker ) || ! method_exists( self::$checker, 'checkForUpdates' ) ) {
			return null;
		}

		return self::$checker->checkForUpdates();
	}

	/**
	 * Return the request-scoped checker instance.
	 *
	 * @return object|null
	 */
	public static function get_checker() {
		return self::$checker;
	}

	/**
	 * Use only our versioned GitHub Releases and correctly named ZIP assets.
	 * Ignoring other releases also excludes the public Divi CI fixture.
	 *
	 * @param string $version Release version without the v prefix.
	 * @param object $release GitHub release API object.
	 */
	public static function is_eligible_release( string $version, $release ): bool {
		if ( ! self::is_supported_version( $version ) || ! is_object( $release ) ) {
			return false;
		}

		$expected_tag = 'v' . $version;
		if ( ! isset( $release->tag_name ) || $release->tag_name !== $expected_tag || ! empty( $release->draft ) ) {
			return false;
		}

		$is_beta = false !== strpos( $version, '-beta.' );
		if ( ( $is_beta && empty( $release->prerelease ) ) || ( ! $is_beta && ! empty( $release->prerelease ) ) ) {
			return false;
		}

		if ( ! isset( $release->assets ) || ! is_array( $release->assets ) ) {
			return false;
		}

		foreach ( $release->assets as $asset ) {
			if ( is_object( $asset ) && isset( $asset->name, $asset->browser_download_url )
				&& 'mcp-bridge-for-divi-woocommerce.zip' === $asset->name
				&& self::is_release_asset_url( (string) $asset->browser_download_url, $version ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sort eligible official GitHub releases by semantic version, not GitHub's
	 * list order. In some responses beta.10 appears after beta.2, so simply
	 * taking the first release can prevent all two-digit beta upgrades.
	 *
	 * @param array<int,mixed> $releases Release API entries.
	 * @param string           $channel  Stable-only or latest-including-beta.
	 * @return object|null
	 */
	public static function select_highest_eligible_release( array $releases, string $channel ): ?object {
		$best         = null;
		$best_version = '';
		foreach ( $releases as $release ) {
			if ( ! is_object( $release ) || ! isset( $release->tag_name ) || ! is_string( $release->tag_name ) ) {
				continue;
			}
			$tag = $release->tag_name;
			if ( 0 !== strpos( $tag, 'v' ) ) {
				continue;
			}
			$version = substr( $tag, 1 );
			if ( Settings::RELEASE_CHANNEL_LATEST !== $channel && false !== strpos( $version, '-beta.' ) ) {
				continue;
			}
			if ( ! self::is_eligible_release( $version, $release ) ) {
				continue;
			}
			if ( null === $best || version_compare( $version, $best_version, '>' ) ) {
				$best         = $release;
				$best_version = $version;
			}
		}
		return $best;
	}

	/**
	 * PUC-compatible release strategy that selects the greatest allowed SemVer
	 * instead of the first GitHub list item. The only remote URL is the fixed
	 * official GitHub API endpoint; return null on errors, without tag fallback.
	 *
	 * @return Reference|null
	 */
	public static function get_highest_version_release(): ?Reference {
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return null;
		}
		$response = wp_remote_get(
			self::RELEASES_API_ENDPOINT,
			array(
				'timeout' => 8,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$releases = json_decode( (string) wp_remote_retrieve_body( $response ) );
		if ( ! is_array( $releases ) ) {
			return null;
		}
		$release = self::select_highest_eligible_release( $releases, Settings::get_release_channel() );
		if ( null === $release ) {
			return null;
		}
		$version = substr( (string) $release->tag_name, 1 );
		foreach ( $release->assets as $asset ) {
			if ( ! is_object( $asset ) || ! isset( $asset->name, $asset->browser_download_url )
				|| self::DISTRIBUTION_SLUG . '.zip' !== $asset->name
				|| ! is_string( $asset->browser_download_url )
				|| ! self::is_release_asset_url( $asset->browser_download_url, $version )
			) {
				continue;
			}
			return new Reference(
				array(
					'name'        => $release->tag_name,
					'version'     => $version,
					'downloadUrl' => $asset->browser_download_url,
					'updated'     => isset( $release->published_at ) ? (string) $release->published_at : (string) ( $release->created_at ?? '' ),
					'apiResponse' => $release,
				)
			);
		}
		return null;
	}

	public static function is_supported_version( string $version ): bool {
		return 1 === preg_match( '/^\d+\.\d+\.\d+(?:-beta\.[1-9]\d*)?$/D', $version );
	}

	/**
	 * Accept only the official release asset URL, including its exact tag.
	 * Never accept a similarly named ZIP on an attacker-controlled host.
	 */
	public static function is_release_asset_url( string $url, string $version = '' ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure URL validator also used in WordPress-free unit tests.
		$parsed = parse_url( $url );
		if ( ! is_array( $parsed ) || 'https' !== ( $parsed['scheme'] ?? null )
			|| 'github.com' !== ( $parsed['host'] ?? null )
			|| isset( $parsed['user'] ) || isset( $parsed['pass'] ) || isset( $parsed['port'] )
			|| isset( $parsed['query'] ) || isset( $parsed['fragment'] ) ) {
			return false;
		}

		$path = $parsed['path'] ?? '';
		if ( ! is_string( $path ) || 1 !== preg_match( '~^/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/download/v(\d+\.\d+\.\d+(?:-beta\.[1-9]\d*)?)/mcp-bridge-for-divi-woocommerce\.zip$~D', $path, $matches ) ) {
			return false;
		}

		return '' === $version || $version === $matches[1];
	}

	/**
	 * Restrict PUC to GitHub Releases only; the selected release filter controls beta eligibility.
	 *
	 * PUC's GitHub latest-release strategy skips releases marked as prerelease.
	 * Removing the tag and branch strategies prevents fallback to non-release
	 * sources when no suitable release is available.
	 *
	 * @param array<string, callable> $strategies Update detection strategies.
	 * @return array<string, callable>
	 */
	public static function filter_update_detection_strategies( array $strategies ): array {
		if ( ! isset( $strategies[ self::LATEST_RELEASE_STRATEGY ] ) ) {
			return array();
		}

		return array(
			self::LATEST_RELEASE_STRATEGY => array( self::class, 'get_highest_version_release' ),
		);
	}

	public static function is_enabled(): bool {
		/**
		 * Filters whether the temporary GitHub release updater is enabled.
		 *
		 * The saved setting defaults to true. Returning false prevents the
		 * GitHub update checker from being initialized for the request.
		 *
		 * @param bool $enabled Whether GitHub update checks are enabled.
		 */
		return (bool) apply_filters(
			'mcp_bridge_github_updates_enabled',
			Settings::is_github_updates_enabled()
		);
	}

	public static function render_missing_dependency_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__(
				'MCP Bridge could not initialize its GitHub update checker. Install a complete production build with Composer dependencies.',
				'mcp-bridge-for-divi-woocommerce'
			)
		);
	}

	private function __construct() {
	}
}
