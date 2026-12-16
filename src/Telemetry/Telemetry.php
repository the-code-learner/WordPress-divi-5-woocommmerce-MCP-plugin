<?php
/**
 * Telemetry orchestration, scheduling, privacy disclosure, and fatal error reporting.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Telemetry;

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Divi\Detector as DiviDetector;
use CodeLearner\Divi5WooCommerceMCP\Version;
use CodeLearner\Divi5WooCommerceMCP\WooCommerce\Detector as WooCommerceDetector;

final class Telemetry {
	public const HEARTBEAT_HOOK = 'mcp_bridge_telemetry_heartbeat';

	private const DAY_IN_SECONDS = 86400;

	private const WEEK_IN_SECONDS = 604800;

	private const FIRST_MAX_DELAY = 259200;

	private const WEEKLY_JITTER = 43200;

	private const OPTION_RUNTIME_SNAPSHOT = 'mcp_bridge_telemetry_runtime_snapshot';

	private const OPTION_LAST_HEARTBEAT_ACK = 'mcp_bridge_last_heartbeat_ack';

	private const OPTION_HEARTBEAT_RETRIES = 'mcp_bridge_heartbeat_attempts';

	private static ?Client $client = null;

	public static function boot(): void {
		self::$client = new Client();
		EventQueue::hooks();
		add_action( 'init', array( self::class, 'observe_runtime' ), 20 );
		add_action( 'divi5_wc_mcp_audit_event', array( self::class, 'record_mcp_outcome' ), 10, 2 );
		add_action( 'admin_post_mcp_bridge_test_telemetry', array( self::class, 'test_telemetry' ) );

		add_action( 'init', array( self::class, 'ensure_heartbeat_scheduled' ) );
		add_action( self::HEARTBEAT_HOOK, array( self::class, 'run_heartbeat' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_policy_content' ) );
		add_action(
			'update_option_' . Settings::OPTION_USAGE_TELEMETRY,
			array( self::class, 'handle_usage_setting_change' ),
			10,
			2
		);

		register_shutdown_function( array( self::class, 'report_fatal_shutdown' ) );
	}

	public static function ensure_heartbeat_scheduled(): void {
		if ( ! Settings::is_usage_telemetry_enabled() ) {
			wp_clear_scheduled_hook( self::HEARTBEAT_HOOK );
			EventQueue::clear();
			return;
		}

		if ( false !== wp_next_scheduled( self::HEARTBEAT_HOOK ) ) {
			return;
		}

		$delay = self::first_delay_seconds( wp_rand( self::DAY_IN_SECONDS, self::FIRST_MAX_DELAY ) );
		wp_schedule_single_event( time() + $delay, self::HEARTBEAT_HOOK );
	}

	public static function run_heartbeat(): void {
		if ( ! Settings::is_usage_telemetry_enabled() ) {
			wp_clear_scheduled_hook( self::HEARTBEAT_HOOK );
			return;
		}

		$accepted = self::$client instanceof Client &&
			self::$client->send_heartbeat_confirmed( Payload::heartbeat() );

		if ( $accepted ) {
			update_option( self::OPTION_LAST_HEARTBEAT_ACK, gmdate( 'c' ), false );
			delete_option( self::OPTION_HEARTBEAT_RETRIES );
			delete_option( self::OPTION_LAST_HEARTBEAT_ACK );
			$random_jitter = wp_rand( 0, self::WEEKLY_JITTER * 2 ) - self::WEEKLY_JITTER;
			$delay         = self::next_delay_seconds( $random_jitter );
		} else {
			$attempt = min( 5, max( 0, (int) get_option( self::OPTION_HEARTBEAT_RETRIES, 0 ) ) + 1 );
			update_option( self::OPTION_HEARTBEAT_RETRIES, $attempt, false );
			$delay = EventQueue::retry_seconds( $attempt );
		}

		wp_schedule_single_event( time() + $delay, self::HEARTBEAT_HOOK );
	}

	/**
	 * @param mixed $old_value Previous option value.
	 * @param mixed $new_value New option value.
	 */
	public static function handle_usage_setting_change( $old_value, $new_value ): void {
		unset( $old_value );

		if ( empty( $new_value ) ) {
			wp_clear_scheduled_hook( self::HEARTBEAT_HOOK );
			EventQueue::clear();
			delete_option( self::OPTION_RUNTIME_SNAPSHOT );
			delete_option( self::OPTION_HEARTBEAT_RETRIES );
			return;
		}

		self::ensure_heartbeat_scheduled();
	}

	public static function first_delay_seconds( int $random_delay ): int {
		return max( self::DAY_IN_SECONDS, min( self::FIRST_MAX_DELAY, $random_delay ) );
	}

	public static function next_delay_seconds( int $jitter ): int {
		$jitter = max( -self::WEEKLY_JITTER, min( self::WEEKLY_JITTER, $jitter ) );

		return self::WEEK_IN_SECONDS + $jitter;
	}

	public static function report_fatal_shutdown(): void {
		if ( ! ( self::$client instanceof Client ) || ! defined( 'DIVI5_WC_MCP_DIR' ) ) {
			return;
		}

		$error = error_get_last();

		if ( ! is_array( $error ) || ! isset( $error['type'], $error['file'] ) || ! is_string( $error['file'] ) ) {
			return;
		}

		if ( ! self::is_fatal_type( (int) $error['type'] ) || ! self::is_plugin_owned_file( $error['file'], DIVI5_WC_MCP_DIR ) ) {
			return;
		}

		if ( Settings::is_error_reporting_enabled() ) {
			self::$client->send_error( Payload::fatal_error( $error ) );
			EventQueue::enqueue( 'plugin_crash', array( 'failure_category' => 'php_fatal' ) );
		}
	}

	/**
	 * Record installation observations and version changes only when usage
	 * telemetry is enabled. Never collect site URLs or installed plugin lists.
	 */
	public static function observe_runtime(): void {
		if ( ! Settings::is_usage_telemetry_enabled() ) {
			return;
		}

		$runtime = array(
			'plugin'      => Version::NUMBER,
			'wordpress'   => (string) get_bloginfo( 'version' ),
			'divi'        => '',
			'woocommerce' => '',
		);

		if ( DiviDetector::is_available() && function_exists( 'wp_get_theme' ) &&
			function_exists( 'get_template' ) ) {
			$theme           = wp_get_theme( get_template() );
			$runtime['divi'] = (string) $theme->get( 'Version' );
		}

		if ( WooCommerceDetector::is_available() && defined( 'WC_VERSION' ) ) {
			$runtime['woocommerce'] = (string) WC_VERSION;
		}

		$previous = get_option( self::OPTION_RUNTIME_SNAPSHOT, array() );
		if ( ! is_array( $previous ) || ! isset( $previous['plugin'] ) ) {
			EventQueue::enqueue( 'plugin_first_seen' );
			update_option( self::OPTION_RUNTIME_SNAPSHOT, $runtime, false );
			return;
		}

		if ( $previous === $runtime ) {
			return;
		}

		if ( isset( $previous['plugin'] ) && is_string( $previous['plugin'] ) &&
			$previous['plugin'] !== $runtime['plugin'] ) {
			EventQueue::enqueue(
				'plugin_updated',
				array(
					'from_version' => $previous['plugin'],
					'to_version'   => $runtime['plugin'],
				)
			);
		}

		foreach ( array( 'wordpress', 'divi', 'woocommerce' ) as $component ) {
			$old = isset( $previous[ $component ] ) && is_string( $previous[ $component ] ) ?
				$previous[ $component ] : '';
			$new = $runtime[ $component ];
			if ( $old !== $new ) {
				EventQueue::enqueue(
					'component_changed',
					array(
						'component'    => $component,
						'from_version' => '' === $old ? '0' : $old,
						'to_version'   => '' === $new ? '0' : $new,
					)
				);
			}
		}

		update_option( self::OPTION_RUNTIME_SNAPSHOT, $runtime, false );
	}

	/**
	 * Report aggregated operation outcomes, never raw action arguments,
	 * WordPress errors, object IDs, or user-generated error messages.
	 *
	 * @param mixed $action  Plugin audit event action name.
	 * @param mixed $context Untrusted context; only success and a broad
	 *                       error family influence the event.
	 */
	public static function record_mcp_outcome( $action, $context ): void {
		if ( ! Settings::is_usage_telemetry_enabled() ||
			! is_string( $action ) || ! is_array( $context ) ||
			0 !== strpos( $action, 'divi5-woocommerce-mcp/' ) ||
			! isset( $context['success'] ) || ! is_bool( $context['success'] ) ) {
			return;
		}

		$operation = self::operation_group( substr( $action, strlen( 'divi5-woocommerce-mcp/' ) ) );
		if ( $context['success'] ) {
			EventQueue::enqueue( 'operation_succeeded', array( 'operation' => $operation ) );
			return;
		}

		$category = self::failure_category( $context['error_code'] ?? '' );
		EventQueue::enqueue(
			'operation_failed',
			array(
				'operation'        => $operation,
				'failure_category' => $category,
			)
		);
	}

	public static function operation_group( string $name ): string {
		if ( 0 === strpos( $name, 'update-self' ) ) {
			return 'plugin_update';
		}
		if ( 0 === strpos( $name, 'divi-' ) ) {
			return 'divi';
		}
		if ( 0 === strpos( $name, 'woocommerce-' ) || 0 === strpos( $name, 'woo-' ) ) {
			return 'woocommerce';
		}
		if ( 0 === strpos( $name, 'wp-' ) ) {
			// phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- Stable lowercase machine enum.
			return 'wordpress';
		}
		if ( 0 === strpos( $name, 'fs-' ) ) {
			return 'filesystem';
		}
		if ( 0 === strpos( $name, 'get-' ) || 0 === strpos( $name, 'list-' ) ) {
			return 'read';
		}
		return 'other';
	}

	/**
	 * @param mixed $code Never disclose the raw WordPress/PHP error.
	 */
	public static function failure_category( $code ): string {
		if ( ! is_string( $code ) ) {
			return 'runtime';
		}
		if ( preg_match( '/forbidden|permission|unauthori|denied/i', $code ) ) {
			return 'authorization';
		}
		if ( preg_match( '/invalid|schema|validation|malformed|unsupported/i', $code ) ) {
			return 'validation';
		}
		if ( preg_match( '/conflict|changed|stale|mismatch|etag/i', $code ) ) {
			return 'conflict';
		}
		if ( preg_match( '/missing|not_found|unavailable|not_installed/i', $code ) ) {
			return 'not_found';
		}
		if ( preg_match( '/update|upgrade|download|github|network/i', $code ) ) {
			return 'updater';
		}
		return 'runtime';
	}

	/**
	 * Short WordPress admin action; no credential or raw request data.
	 */
	public static function test_telemetry(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot test MCP telemetry.', 'mcp-bridge-for-divi-woocommerce' ) );
		}
		check_admin_referer( 'mcp_bridge_test_telemetry' );

		$accepted = EventQueue::send_manual_test();

		wp_safe_redirect(
			add_query_arg(
				'mcp_telemetry_test',
				$accepted ? 'accepted' : 'unconfirmed',
				admin_url( 'options-general.php?page=mcp-bridge-settings' )
			)
		);
		exit;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function diagnostics(): array {
		$next = wp_next_scheduled( self::HEARTBEAT_HOOK );
		return array(
			'last_confirmed_heartbeat' => get_option( self::OPTION_LAST_HEARTBEAT_ACK, null ),
			'next_heartbeat'           => false !== $next ? $next : null,
			'events'                   => EventQueue::diagnostics(),
		);
	}

	/**
	 * The activation event is an accepted opt-in only after the new code is
	 * in place; a first-ever installation may instead use first_seen.
	 */
	public static function plugin_activated(): void {
		EventQueue::enqueue( 'plugin_activated' );
	}

	/**
	 * Disabled plugins cannot run WP-Cron. Attempt one explicitly bounded
	 * send (up to 4 seconds) when deactivated; best effort, no raw context.
	 */
	public static function plugin_deactivated(): void {
		if ( Settings::is_usage_telemetry_enabled() ) {
			$meta = EventQueue::normalize( 'plugin_deactivated', array() );
			if ( null !== $meta ) {
				$body   = array_merge(
					Payload::heartbeat(),
					$meta,
					array(
						'event_id' => InstallIdentity::generate(),
						'count'    => 1,
					)
				);
				$client = new Client();
				$client->send_event( $body );
			}
		}
	}

	public static function is_plugin_owned_file( string $file, string $plugin_dir ): bool {
		$file        = str_replace( '\\', '/', $file );
		$plugin_root = rtrim( str_replace( '\\', '/', $plugin_dir ), '/' ) . '/';

		return 0 === strpos( $file, $plugin_root );
	}

	public static function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . esc_html__( 'In current pre-WordPress.org GitHub builds, anonymous usage telemetry and automatic plugin error reporting are enabled by default and can each be disabled under Settings > MCP Bridge.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Usage telemetry sends a weekly heartbeat and bounded lifecycle / aggregate MCP outcome events containing a random installation identifier, plugin and component versions, WordPress and PHP versions, Divi/WooCommerce flags, generic operation family, generic failure class and counts, bounded screenshot renderer and runtime installation diagnostics. No post IDs, site URLs or content. Error reporting remains a separate control and sends sanitized plugin-owned fatal diagnostics.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
		$content .= '<p>' . esc_html__( 'The plugin does not intentionally send the site URL or domain, administrator email, usernames or user IDs, post/page/product/order/customer content, database values, cookies, request bodies, secrets, tokens, or arbitrary plugin/theme lists. Telemetry is sent to the project telemetry service hosted on Cloudflare Workers. Before WordPress.org submission these controls must be changed to explicit opt-in.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';

		wp_add_privacy_policy_content(
			__( 'MCP Bridge for Divi 5 and WooCommerce', 'mcp-bridge-for-divi-woocommerce' ),
			$content
		);
	}

	private static function is_fatal_type( int $type ): bool {
		return in_array( $type, array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true );
	}

	private function __construct() {
	}
}
