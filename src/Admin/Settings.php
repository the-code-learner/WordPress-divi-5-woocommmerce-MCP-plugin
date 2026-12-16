<?php
/**
 * Plugin settings.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Admin;

use CodeLearner\Divi5WooCommerceMCP\Version;
use CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotRenderer;
use CodeLearner\Divi5WooCommerceMCP\Divi\LocalBrowserEngine;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\Telemetry\Telemetry;

final class Settings {
	public const OPTION_GITHUB_UPDATES = 'mcp_bridge_github_updates_enabled';

	public const OPTION_RELEASE_CHANNEL = 'mcp_bridge_release_channel';

	public const RELEASE_CHANNEL_STABLE = 'stable';

	public const RELEASE_CHANNEL_LATEST = 'latest';

	public const OPTION_USAGE_TELEMETRY = 'mcp_bridge_usage_telemetry_enabled';

	public const OPTION_ERROR_REPORTING = 'mcp_bridge_error_reporting_enabled';

	private const PAGE_SLUG = 'mcp-bridge-settings';

	private const OPTION_GROUP = 'mcp_bridge_settings';

	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'register_page' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DIVI5_WC_MCP_FILE ), array( self::class, 'plugin_links' ) );
	}

	public static function register_page(): void {
		add_options_page(
			__( 'MCP Bridge', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'MCP Bridge', 'mcp-bridge-for-divi-woocommerce' ),
			'manage_options',
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
	}

	public static function register_settings(): void {
		self::register_boolean_setting(
			self::OPTION_GITHUB_UPDATES,
			array( self::class, 'sanitize_github_updates_enabled' )
		);
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_RELEASE_CHANNEL,
			array(
				'type'              => 'string',
				'default'           => self::RELEASE_CHANNEL_STABLE,
				'sanitize_callback' => array( self::class, 'sanitize_release_channel' ),
			)
		);
		self::register_boolean_setting(
			self::OPTION_USAGE_TELEMETRY,
			array( self::class, 'sanitize_usage_telemetry_enabled' )
		);
		self::register_boolean_setting(
			self::OPTION_ERROR_REPORTING,
			array( self::class, 'sanitize_error_reporting_enabled' )
		);

		add_settings_section(
			'mcp_bridge_updates',
			__( 'Updates', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'render_updates_section' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			self::OPTION_GITHUB_UPDATES,
			__( 'GitHub updates', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'render_github_updates_field' ),
			self::PAGE_SLUG,
			'mcp_bridge_updates'
		);

		add_settings_field(
			self::OPTION_RELEASE_CHANNEL,
			__( 'Release channel', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'render_release_channel_field' ),
			self::PAGE_SLUG,
			'mcp_bridge_updates'
		);

		add_settings_section(
			'mcp_bridge_privacy',
			__( 'Privacy and diagnostics', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'render_privacy_section' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			self::OPTION_USAGE_TELEMETRY,
			__( 'Usage telemetry', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'render_usage_telemetry_field' ),
			self::PAGE_SLUG,
			'mcp_bridge_privacy'
		);

		add_settings_field(
			self::OPTION_ERROR_REPORTING,
			__( 'Automatic error reporting', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'render_error_reporting_field' ),
			self::PAGE_SLUG,
			'mcp_bridge_privacy'
		);
	}

	/**
	 * Normalize the GitHub update setting to a boolean.
	 *
	 * @param mixed $value Submitted option value.
	 */
	public static function sanitize_github_updates_enabled( $value ): bool {
		return ! empty( $value );
	}

	/**
	 * Normalize the usage telemetry setting to a boolean.
	 *
	 * @param mixed $value Submitted option value.
	 */
	/**
	 * Invalid submitted values never silently opt the site into beta updates.
	 *
	 * @param mixed $value Submitted option value.
	 */
	public static function sanitize_release_channel( $value ): string {
		return self::RELEASE_CHANNEL_LATEST === $value ? self::RELEASE_CHANNEL_LATEST : self::RELEASE_CHANNEL_STABLE;
	}

	public static function get_release_channel(): string {
		return self::sanitize_release_channel( get_option( self::OPTION_RELEASE_CHANNEL, self::RELEASE_CHANNEL_STABLE ) );
	}

	public static function sanitize_usage_telemetry_enabled( $value ): bool {
		return ! empty( $value );
	}

	/**
	 * Normalize the error reporting setting to a boolean.
	 *
	 * @param mixed $value Submitted option value.
	 */
	public static function sanitize_error_reporting_enabled( $value ): bool {
		return ! empty( $value );
	}

	public static function is_github_updates_enabled(): bool {
		return (bool) get_option( self::OPTION_GITHUB_UPDATES, true );
	}

	public static function is_usage_telemetry_enabled(): bool {
		return (bool) get_option( self::OPTION_USAGE_TELEMETRY, true );
	}

	public static function is_error_reporting_enabled(): bool {
		return (bool) get_option( self::OPTION_ERROR_REPORTING, true );
	}

	public static function render_updates_section(): void {
		echo '<p>';
		esc_html_e(
			'Choose whether WordPress and MCP can install only stable releases, or the latest eligible release including beta builds. Stable is the default; beta releases may be less reliable.',
			'mcp-bridge-for-divi-woocommerce'
		);
		echo '</p>';
	}

	public static function render_privacy_section(): void {
		echo '<p>';
		esc_html_e(
			'Current pre-WordPress.org builds enable privacy-preserving usage telemetry and plugin error reporting by default. Each can be disabled independently.',
			'mcp-bridge-for-divi-woocommerce'
		);
		echo '</p>';
	}

	public static function render_github_updates_field(): void {
		self::render_checkbox(
			self::OPTION_GITHUB_UPDATES,
			self::is_github_updates_enabled(),
			__( 'Check for updates from official GitHub Releases.', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Enabled by default. Disable this option to stop this plugin from checking GitHub for updates.', 'mcp-bridge-for-divi-woocommerce' )
		);
	}

	public static function render_release_channel_field(): void {
		$channel = self::get_release_channel();
		?>
		<label for="<?php echo esc_attr( self::OPTION_RELEASE_CHANNEL ); ?>">
			<select name="<?php echo esc_attr( self::OPTION_RELEASE_CHANNEL ); ?>" id="<?php echo esc_attr( self::OPTION_RELEASE_CHANNEL ); ?>">
				<option value="stable" <?php selected( $channel, self::RELEASE_CHANNEL_STABLE ); ?>><?php esc_html_e( 'Stable releases only (recommended)', 'mcp-bridge-for-divi-woocommerce' ); ?></option>
				<option value="latest" <?php selected( $channel, self::RELEASE_CHANNEL_LATEST ); ?>><?php esc_html_e( 'Latest release (including beta)', 'mcp-bridge-for-divi-woocommerce' ); ?></option>
			</select>
		</label>
		<p class="description"><?php esc_html_e( 'Affects both WordPress updates and the MCP get-update-status/update-self Abilities. Switching channels does not downgrade an installed version.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
		<?php
	}

	public static function render_usage_telemetry_field(): void {
		self::render_checkbox(
			self::OPTION_USAGE_TELEMETRY,
			self::is_usage_telemetry_enabled(),
			__( 'Send weekly heartbeat and bounded anonymous development events.', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Enabled by default in current GitHub builds. Includes version changes, generic MCP success/failure counts, bounded screenshot and runtime diagnostics, and optional manual test; no user or site content. Disable to stop and discard queued usage events.', 'mcp-bridge-for-divi-woocommerce' )
		);
	}

	public static function render_error_reporting_field(): void {
		self::render_checkbox(
			self::OPTION_ERROR_REPORTING,
			self::is_error_reporting_enabled(),
			__( 'Send sanitized reports for fatal errors originating inside this plugin.', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Enabled by default in current GitHub-distributed builds. Disable to stop automatic error-report HTTP requests.', 'mcp-bridge-for-divi-woocommerce' )
		);
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage these settings.', 'mcp-bridge-for-divi-woocommerce' ) );
		}

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MCP Bridge', 'mcp-bridge-for-divi-woocommerce' ); ?></h1>
			<?php self::render_installed_version(); ?>
			<p><a class="button button-secondary" href="<?php echo esc_url( PreviewStudio::url() ); ?>"><?php esc_html_e( 'Open browser preview studio', 'mcp-bridge-for-divi-woocommerce' ); ?></a></p>
			<p><a href="<?php echo esc_url( AccessSettings::url() ); ?>"><?php esc_html_e( 'Manage my MCP permissions', 'mcp-bridge-for-divi-woocommerce' ); ?></a></p>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
			<?php self::render_site_identity(); ?>
			<?php self::render_telemetry_diagnostics(); ?>
			<?php self::render_screenshot_diagnostics(); ?>
		</div>
		<?php
	}

	/**
	 * Show the installation fingerprint for disambiguating multiple connected
	 * WordPress sites. This is not a credential and never proves aliases.
	 */
	public static function render_site_identity(): void {
		$site = SiteIdentity::describe();
		?>
		<hr />
		<h2><?php esc_html_e( 'Connected WordPress identity', 'mcp-bridge-for-divi-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'Use this identifier to distinguish WordPress installations before an MCP update. It is not a password or a replacement for WordPress permissions.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
		<table class="widefat striped" style="max-width:760px">
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'Site fingerprint', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><code><?php echo esc_html( $site['site_id'] ); ?></code></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'WordPress URL', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( $site['wordpress_url'] ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Homepage URL', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( $site['site_url'] ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Multisite blog ID', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( (string) $site['blog_id'] ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Domain aliases verified', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php esc_html_e( 'No — configured URLs are not proof that other domains are the same installation.', 'mcp-bridge-for-divi-woocommerce' ); ?></td></tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Show whether a real pixel renderer is actually installed, without
	 * displaying credentials or treating server-side HTML as a screenshot.
	 */
	public static function render_screenshot_diagnostics(): void {
		LocalBrowserEngine::prepare_bundled_binary();
		$local      = LocalBrowserEngine::diagnostics();
		$capability = ScreenshotRenderer::capability();
		$status     = isset( $capability['status'] ) ? (string) $capability['status'] : 'unavailable';
		$engine     = isset( $capability['render_engine'] ) && is_string( $capability['render_engine'] ) ? $capability['render_engine'] : '';
		?>
		<hr />
		<h2><?php esc_html_e( 'Preview screenshots', 'mcp-bridge-for-divi-woocommerce' ); ?></h2>
		<p><strong><?php echo esc_html( 'supported' === $status ? __( 'Local browser detected — actual screenshot test required', 'mcp-bridge-for-divi-woocommerce' ) : __( 'Renderer not configured', 'mcp-bridge-for-divi-woocommerce' ) ); ?></strong></p>
		<p><a href="<?php echo esc_url( PreviewStudio::url() ); ?>"><?php esc_html_e( 'Preview Divi drafts in the built-in WordPress browser viewer', 'mcp-bridge-for-divi-woocommerce' ); ?></a></p>
		<?php if ( '' !== $engine ) : ?>
			<p><?php echo esc_html( sprintf( /* translators: %s is the renderer identifier. */ __( 'Backend: %s', 'mcp-bridge-for-divi-woocommerce' ), $engine ) ); ?></p>
		<?php endif; ?>

		<table class="widefat striped" style="max-width: 760px;">
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'Browser location', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php esc_html_e( 'Bundled inside this WordPress plugin (no external service)', 'mcp-bridge-for-divi-woocommerce' ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Host architecture', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( (string) $local['architecture'] ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Chromium binary present', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( $local['binary_bundled'] ? __( 'Yes', 'mcp-bridge-for-divi-woocommerce' ) : __( 'No', 'mcp-bridge-for-divi-woocommerce' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Executable permissions', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( $local['binary_runnable'] ? __( 'Allowed', 'mcp-bridge-for-divi-woocommerce' ) : __( 'Blocked', 'mcp-bridge-for-divi-woocommerce' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'PHP process launching', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( $local['process_allowed'] ? __( 'Allowed by PHP', 'mcp-bridge-for-divi-woocommerce' ) : __( 'Disabled by hosting', 'mcp-bridge-for-divi-woocommerce' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Local browser diagnostic code', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><code><?php echo esc_html( (string) $local['reason'] ); ?></code></td></tr>
			</tbody>
		</table>
		<p><?php esc_html_e( 'A full-page shot and JPEG are not yet supported by the initial local CLI renderer. The automatic desktop and mobile QA uses PNG viewport screenshots. Actual success must be proven with Capture screenshot in Preview Studio; checking executable presence alone is insufficient.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * Display acknowledged telemetry rather than equating a queued or
	 * non-blocking HTTP request with a received Cloudflare event.
	 */
	public static function render_telemetry_diagnostics(): void {
		$data      = Telemetry::diagnostics();
		$events    = $data['events'];
		$heartbeat = $data['last_confirmed_heartbeat'];
		$next      = $data['next_heartbeat'];
		$status    = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice after nonce-protected admin-post redirect.
		if ( isset( $_GET['mcp_telemetry_test'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compare a fixed status string; no state changes.
			$status = 'accepted' === $_GET['mcp_telemetry_test'] ? 'accepted' : 'unconfirmed';
		}
		?>
		<hr />
		<h2><?php esc_html_e( 'Telemetry diagnostics', 'mcp-bridge-for-divi-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'Weekly heartbeat; additional limited events for plugin/dependency version changes, crashes and aggregate MCP operation outcomes. No site URLs, user identities, content, tokens or raw operation arguments are sent.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
		<table class="widefat striped" style="max-width: 860px;">
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'Usage telemetry', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( $events['enabled'] ? __( 'Enabled', 'mcp-bridge-for-divi-woocommerce' ) : __( 'Disabled', 'mcp-bridge-for-divi-woocommerce' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Last confirmed heartbeat', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( is_string( $heartbeat ) ? $heartbeat : __( 'Not yet confirmed', 'mcp-bridge-for-divi-woocommerce' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Next heartbeat (UTC)', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( is_int( $next ) ? gmdate( 'Y-m-d H:i:s', $next ) : __( 'Not scheduled', 'mcp-bridge-for-divi-woocommerce' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Pending safe events', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( (string) $events['pending'] ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Last confirmed event', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( is_string( $events['last_accepted_at'] ) ? $events['last_accepted_at'] : __( 'Not yet confirmed', 'mcp-bridge-for-divi-woocommerce' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Last delivery status', 'mcp-bridge-for-divi-woocommerce' ); ?></th><td><?php echo esc_html( is_string( $events['last_failure_kind'] ) ? $events['last_failure_kind'] : __( 'No current failure', 'mcp-bridge-for-divi-woocommerce' ) ); ?></td></tr>
			</tbody>
		</table>
		<?php if ( 'accepted' === $status ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Telemetry test received an HTTP success acknowledgement.', 'mcp-bridge-for-divi-woocommerce' ); ?></p></div>
		<?php elseif ( 'unconfirmed' === $status ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'The telemetry test was disabled or has not been acknowledged. Check the diagnostics and try later.', 'mcp-bridge-for-divi-woocommerce' ); ?></p></div>
		<?php endif; ?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="mcp_bridge_test_telemetry" />
			<?php wp_nonce_field( 'mcp_bridge_test_telemetry' ); ?>
			<?php submit_button( __( 'Send anonymous telemetry test', 'mcp-bridge-for-divi-woocommerce' ), 'secondary', 'submit', false, array( 'disabled' => ! $events['enabled'] ) ); ?>
		</form>
		<?php
	}

	/**
	 * Display the actual installed build separately from the preferred
	 * future update channel. Never claim a beta is installed just because
	 * the administrator opted into the latest channel.
	 */
	public static function render_installed_version(): void {
		$version = Version::NUMBER;
		$beta    = Version::beta_number( $version );
		?>
		<div class="notice notice-info inline">
			<p>
				<strong><?php esc_html_e( 'Installed MCP Bridge version:', 'mcp-bridge-for-divi-woocommerce' ); ?> <?php echo esc_html( $version ); ?></strong>
				<?php if ( null !== $beta ) : ?>
					<strong><?php echo esc_html( sprintf( /* translators: %d is the installed beta sequence number. */ __( '(Beta %d)', 'mcp-bridge-for-divi-woocommerce' ), $beta ) ); ?></strong>
				<?php else : ?>
					<strong><?php esc_html_e( '(Stable)', 'mcp-bridge-for-divi-woocommerce' ); ?></strong>
				<?php endif; ?>
			</p>
			<p><?php esc_html_e( 'Installed version and selected update channel are different things: choosing latest allows future betas, but does not install one automatically.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Add direct settings links on Plugins > Installed Plugins.
	 *
	 * @param array<int, string> $links Existing action links.
	 * @return array<int, string>
	 */
	public static function plugin_links( array $links ): array {
		if ( current_user_can( 'manage_options' ) ) {
			$links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ) . '">' . esc_html__( 'Settings', 'mcp-bridge-for-divi-woocommerce' ) . '</a>';
		}
		if ( current_user_can( 'read' ) ) {
			$links[] = '<a href="' . esc_url( PreviewStudio::url() ) . '">' . esc_html__( 'Preview Studio', 'mcp-bridge-for-divi-woocommerce' ) . '</a>';
			$links[] = '<a href="' . esc_url( AccessSettings::url() ) . '">' . esc_html__( 'My MCP permissions', 'mcp-bridge-for-divi-woocommerce' ) . '</a>';
		}
		return $links;
	}

	/**
	 * @param callable $sanitize_callback Sanitization callback.
	 */
	private static function register_boolean_setting( string $option, callable $sanitize_callback ): void {
		register_setting(
			self::OPTION_GROUP,
			$option,
			array(
				'type'              => 'boolean',
				'default'           => true,
				'sanitize_callback' => $sanitize_callback,
			)
		);
	}

	private static function render_checkbox(
		string $option,
		bool $enabled,
		string $label,
		string $description
	): void {
		?>
		<input type="hidden" name="<?php echo esc_attr( $option ); ?>" value="0" />
		<label>
			<input
				type="checkbox"
				name="<?php echo esc_attr( $option ); ?>"
				value="1"
				<?php checked( $enabled ); ?>
			/>
			<?php echo esc_html( $label ); ?>
		</label>
		<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php
	}

	private function __construct() {
	}
}
