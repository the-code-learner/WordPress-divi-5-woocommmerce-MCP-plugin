<?php
/**
 * Local, minimized, retention-limited MCP audit storage.
 *
 * Only an explicit allowlist of primitive fields is stored. Raw Ability
 * arguments, response bodies, OAuth tokens, credentials, post content and
 * arbitrary caller-provided metadata are never persisted by this class.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Audit;

use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;

final class Store {
	public const SCHEMA_VERSION = '1';

	public const OPTION_SCHEMA = 'mcp_bridge_audit_schema_version';

	public const RETENTION_DAYS = 30;

	public const CLEANUP_HOOK = 'mcp_bridge_audit_cleanup';

	private const MAX_READ_LIMIT = 100;

	private const MAX_RETAINED_PER_CLEANUP = 5000;

	/**
	 * Install/migrate on plugin activation or on an authenticated admin visit.
	 * An unauthenticated MCP call must never attempt database DDL.
	 */
	public static function hooks(): void {
		add_action( 'admin_init', array( self::class, 'maybe_install' ) );
		add_action( self::CLEANUP_HOOK, array( self::class, 'prune' ) );
	}

	public static function maybe_install(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( self::SCHEMA_VERSION !== get_option( self::OPTION_SCHEMA, '' ) ) {
			self::install();
		}
		self::schedule_cleanup();
	}

	/**
	 * WordPress site-specific table (blog prefix, not network base prefix).
	 * The activation hook calls this for the current site.
	 */
	public static function install(): bool {
		global $wpdb;

		if ( ! defined( 'ABSPATH' ) || ! isset( $wpdb ) || ! method_exists( $wpdb, 'get_charset_collate' ) ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			recorded_at datetime NOT NULL,
			site_id char(64) NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			action varchar(110) NOT NULL,
			outcome varchar(16) NOT NULL,
			details longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY recorded_at (recorded_at),
			KEY site_id_id (site_id,id)
		) $charset;";

		dbDelta( $sql );

		// Confirm that the table actually exists before recording schema
		// success. The schema option is never used as proof on its own.
		$installed = self::table_exists();
		if ( $installed ) {
			update_option( self::OPTION_SCHEMA, self::SCHEMA_VERSION, false );
			self::schedule_cleanup();
		}

		return $installed;
	}

	public static function table_exists(): bool {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return false;
		}

		$table = self::table_name();
		// %i quotes the server-selected table identifier (WordPress 6.9+).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Checking our own custom table is required.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Persist one sanitized event from an existing Logger::record call.
	 *
	 * @param array<string, mixed> $context Caller-supplied event context.
	 */
	public static function record( string $action, array $context = array() ): bool {
		if ( ! self::valid_action( $action ) || self::SCHEMA_VERSION !== get_option( self::OPTION_SCHEMA, '' ) ) {
			return false;
		}

		$site_id = SiteIdentity::id();
		if ( '' === $site_id ) {
			return false;
		}

		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return false;
		}

		$details = self::sanitize_context( $context );
		$json    = wp_json_encode( $details );
		if ( ! is_string( $json ) ) {
			return false;
		}

		$outcome = self::outcome( $details );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes to a dedicated local audit table.
		return 1 === $wpdb->insert(
			self::table_name(),
			array(
				'recorded_at' => current_time( 'mysql', true ),
				'site_id'     => $site_id,
				'user_id'     => function_exists( 'get_current_user_id' ) ? max( 0, (int) get_current_user_id() ) : 0,
				'action'      => $action,
				'outcome'     => $outcome,
				'details'     => $json,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Use an explicit allowlist; every other field is silently discarded.
	 * The logged-in WordPress user and site ID are recorded independently
	 * from the caller's context so they cannot be spoofed through MCP input.
	 *
	 * @param array<string, mixed> $context Untrusted input.
	 * @return array<string, bool|string>
	 */
	public static function sanitize_context( array $context ): array {
		$out = array();

		foreach ( array( 'success', 'update_available', 'github_updates_enabled' ) as $key ) {
			if ( isset( $context[ $key ] ) && is_bool( $context[ $key ] ) ) {
				$out[ $key ] = $context[ $key ];
			}
		}

		foreach ( array( 'from_version', 'current_version', 'available_version', 'expected_version', 'installed_version' ) as $key ) {
			if ( isset( $context[ $key ] ) && is_string( $context[ $key ] ) &&
				1 === preg_match( '/^\d+\.\d+\.\d+(?:-beta\.[1-9]\d*)?$/D', $context[ $key ] ) ) {
				$out[ $key ] = $context[ $key ];
			}
		}

		foreach ( array( 'error_code', 'source', 'release_channel' ) as $key ) {
			if ( isset( $context[ $key ] ) && is_string( $context[ $key ] ) &&
				1 === preg_match( '/^[a-z][a-z0-9._-]{0,59}$/D', $context[ $key ] ) ) {
				$out[ $key ] = $context[ $key ];
			}
		}

		if ( isset( $context['state'] ) && is_string( $context['state'] ) &&
			in_array( $context['state'], array( 'pending', 'approved', 'consumed', 'completed', 'failed', 'denied', 'expired' ), true ) ) {
			$out['state'] = $context['state'];
		}

		return $out;
	}

	/**
	 * A cursor-based, per-site query prevents unstable offset pagination.
	 * Only admins with an exact site precondition may call this reader.
	 *
	 * @return array<string, mixed>
	 */
	public static function page( string $expected_site_id, int $before_id = PHP_INT_MAX, int $limit = 25 ): array {
		if ( ! DelegatedPermissions::can( 'manage_options' ) || ! SiteIdentity::matches( $expected_site_id ) || $before_id < 1 ||
			$limit < 1 || $limit > self::MAX_READ_LIMIT ) {
			return self::failure( 'invalid_site_or_pagination' );
		}

		if ( self::SCHEMA_VERSION !== get_option( self::OPTION_SCHEMA, '' ) || ! self::table_exists() ) {
			return self::failure( 'audit_storage_unavailable' );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Cursor pagination on a dedicated custom table; %i is a safe identifier placeholder.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, recorded_at, user_id, action, outcome, details FROM %i WHERE site_id = %s AND id < %d ORDER BY id DESC LIMIT %d',
				self::table_name(),
				$expected_site_id,
				$before_id,
				$limit + 1
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return self::failure( 'audit_read_failed' );
		}

		$has_more = count( $rows ) > $limit;
		$rows     = array_slice( $rows, 0, $limit );
		$items    = array();

		foreach ( $rows as $record ) {
			if ( ! is_array( $record ) ) {
				continue;
			}

			$details = json_decode( (string) ( $record['details'] ?? '' ), true );
			$items[] = array(
				'id'          => (int) $record['id'],
				'recorded_at' => (string) $record['recorded_at'],
				'user_id'     => (int) $record['user_id'],
				'action'      => (string) $record['action'],
				'outcome'     => (string) $record['outcome'],
				'details'     => self::sanitize_context( is_array( $details ) ? $details : array() ),
			);
		}

		$last = end( $items );
		return array(
			'success'        => true,
			'site_id'        => $expected_site_id,
			'items'          => $items,
			'has_more'       => $has_more,
			'next_before_id' => $has_more && is_array( $last ) ? (int) $last['id'] : null,
			'retention_days' => self::RETENTION_DAYS,
		);
	}

	/**
	 * Scheduled pruning is bounded per invocation to avoid long DB locks.
	 * A new day will remove additional expired rows if backlog is large.
	 */
	public static function prune(): int {
		if ( self::SCHEMA_VERSION !== get_option( self::OPTION_SCHEMA, '' ) ) {
			return 0;
		}

		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Retention cleanup of the plugin's own custom table.
		$count = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE recorded_at < %s LIMIT %d',
				self::table_name(),
				$cutoff,
				self::MAX_RETAINED_PER_CLEANUP
			)
		);

		return false === $count ? 0 : (int) $count;
	}

	/**
	 * Schedule at most one daily cleanup for this WordPress blog.
	 */
	private static function schedule_cleanup(): void {
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}

	private static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'mcp_bridge_audit';
	}

	private static function valid_action( string $action ): bool {
		return 1 === preg_match( '/^[a-z0-9][a-z0-9._\/-]{0,109}$/D', $action );
	}

	/**
	 * @param array<string, bool|string> $details Sanitized event metadata.
	 */
	private static function outcome( array $details ): string {
		if ( isset( $details['state'] ) && is_string( $details['state'] ) ) {
			return $details['state'];
		}
		if ( isset( $details['success'] ) ) {
			return $details['success'] ? 'completed' : 'failed';
		}
		if ( isset( $details['error_code'] ) ) {
			return 'failed';
		}

		return 'observed';
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'The local MCP audit query could not be completed.',
		);
	}

	private function __construct() {
	}
}
