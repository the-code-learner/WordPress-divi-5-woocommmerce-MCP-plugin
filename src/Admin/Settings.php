<?php
/**
 * Plugin settings.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Admin;

final class Settings {
	public const OPTION_GITHUB_UPDATES = 'mcp_bridge_github_updates_enabled';

	public const OPTION_RELEASE_CHANNEL = 'mcp_bridge_release_channel';

	public const RELEASE_CHANNEL_STABLE = 'stable';

	public const RELEASE_CHANNEL_LATEST = 'latest';

	public const OPTION_USAGE_TELEMETRY = 'mcp_bridge_usage_telemetry_enabled';

	public const OPTION_ERROR_REPORTING = 'mcp_bridge_error_reporting_enabled';

	public const OPTION_FILESYSTEM_READS = 'mcp_bridge_filesystem_reads_enabled';

	public const OPTION_FILESYSTEM_UPLOADS = 'mcp_bridge_filesystem_uploads_enabled';

	private const PAGE_SLUG = 'mcp-bridge-settings';

	private const OPTION_GROUP = 'mcp_bridge_settings';

	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'register_page' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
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
		self::register_boolean_setting(
			self::OPTION_FILESYSTEM_READS,
			array( self::class, 'sanitize_filesystem_reads_enabled' ),
			false
		);
		self::register_boolean_setting(
			self::OPTION_FILESYSTEM_UPLOADS,
			array( self::class, 'sanitize_filesystem_uploads_enabled' ),
			false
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
			'mcp_bridge_filesystem',
			__( 'MCP filesystem', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'render_filesystem_section' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			self::OPTION_FILESYSTEM_READS,
			__( 'Protected filesystem reads', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'render_filesystem_reads_field' ),
			self::PAGE_SLUG,
			'mcp_bridge_filesystem'
		);
		add_settings_field(
			self::OPTION_FILESYSTEM_UPLOADS,
			__( 'Managed media uploads (experimental)', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'render_filesystem_uploads_field' ),
			self::PAGE_SLUG,
			'mcp_bridge_filesystem'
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

	/**
	 * Filesystem access is disabled until the administrator explicitly opts in.
	 *
	 * @param mixed $value Submitted option value.
	 */
	public static function sanitize_filesystem_reads_enabled( $value ): bool {
		return ! empty( $value );
	}

	public static function is_filesystem_reads_enabled(): bool {
		return (bool) get_option( self::OPTION_FILESYSTEM_READS, false );
	}

	/**
	 * Explicit opt-in; enabling reads does not enable writes.
	 *
	 * @param mixed $value Submitted option value.
	 */
	public static function sanitize_filesystem_uploads_enabled( $value ): bool {
		return ! empty( $value );
	}

	public static function is_filesystem_uploads_enabled(): bool {
		return (bool) get_option( self::OPTION_FILESYSTEM_UPLOADS, false );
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

	public static function render_filesystem_section(): void {
		echo '<p>';
		esc_html_e(
			'File inspection via MCP is off by default. When enabled, the reader is limited to safe local uploads and still requires WordPress administrator capability and an exact site ID.',
			'mcp-bridge-for-divi-woocommerce'
		);
		echo '</p>';
	}

	public static function render_filesystem_reads_field(): void {
		self::render_checkbox(
			self::OPTION_FILESYSTEM_READS,
			self::is_filesystem_reads_enabled(),
			__( 'Enable read-only MCP inspection of permitted local uploads.', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Disabled by default. Does not allow upload, file changes or reading WordPress Core, plugins or secrets.', 'mcp-bridge-for-divi-woocommerce' )
		);
	}

	public static function render_filesystem_uploads_field(): void {
		self::render_checkbox(
			self::OPTION_FILESYSTEM_UPLOADS,
			self::is_filesystem_uploads_enabled(),
			__( 'Enable experimental MCP uploads of new public PNG/JPEG/WebP files to a dedicated directory.', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'OFF by default and independent from read-only inspection. Administrator + upload_files and exact site fingerprint required. No file overwrite or code upload. Experimental: enable only on a test site.', 'mcp-bridge-for-divi-woocommerce' )
		);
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
			__( 'Send a low-frequency anonymous installation heartbeat.', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Enabled by default in current GitHub-distributed builds. Disable to stop usage telemetry HTTP requests.', 'mcp-bridge-for-divi-woocommerce' )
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
			<form action="options.php" method="post">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * @param callable $sanitize_callback Sanitization callback.
	 */
	private static function register_boolean_setting( string $option, callable $sanitize_callback, bool $default_value = true ): void {
		register_setting(
			self::OPTION_GROUP,
			$option,
			array(
				'type'              => 'boolean',
				'default'           => $default_value,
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
