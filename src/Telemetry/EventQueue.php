<?php
/**
 * Bounded, privacy-minimal and acknowledged telemetry event queue.
 *
 * MCP operations never wait for the remote service: delivery runs through
 * WordPress Cron. A failed HTTP response is not counted as confirmation.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Telemetry;

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;

final class EventQueue {
	public const HOOK = 'mcp_bridge_telemetry_deliver_events';

	public const OPTION_QUEUE = 'mcp_bridge_telemetry_events_pending';

	public const OPTION_STATUS = 'mcp_bridge_telemetry_events_status';

	private const LOCK = 'mcp_bridge_telemetry_event_delivery_lock';

	private const MAX_QUEUE = 40;

	private const MAX_BATCH = 5;

	private const DAY_IN_SECONDS = 86400;

	private const MAX_EVENT_AGE = 2592000;

	private const MAX_ATTEMPTS = 7;

	private const MAX_COUNT = 500;

	private const EVENT_TYPES = array(
		'plugin_first_seen'   => true,
		'plugin_updated'      => true,
		'plugin_activated'    => true,
		'plugin_deactivated'  => true,
		'component_changed'   => true,
		'operation_failed'    => true,
		'operation_succeeded' => true,
		'plugin_crash'        => true,
		'telemetry_test'      => true,
		'capture_diagnostic'  => true,
		'runtime_diagnostic'  => true,
	);

	private const COMPONENTS = array(
		'wordpress'   => true,
		'divi'        => true,
		'woocommerce' => true,
	);

	private const OPERATIONS = array(
		'divi'          => true,
		'woocommerce'   => true,
		'wordpress'     => true,
		'filesystem'    => true,
		'plugin_update' => true,
		'read'          => true,
		'other'         => true,
	);

	private const FAILURE_CATEGORIES = array(
		'authorization' => true,
		'validation'    => true,
		'conflict'      => true,
		'not_found'     => true,
		'updater'       => true,
		'runtime'       => true,
		'php_fatal'     => true,
	);

	public static function hooks(): void {
		add_action( self::HOOK, array( self::class, 'deliver' ) );
		add_action( 'init', array( self::class, 'ensure_delivery_scheduled' ), 25 );
	}

	/**
	 * A local worker or interrupted cron invocation can leave a valid queue
	 * without a scheduled event. Repair on the next WordPress request,
	 * without sending synchronously or bypassing the retry deadline.
	 */
	public static function ensure_delivery_scheduled(): void {
		if ( ! Settings::is_usage_telemetry_enabled() || false !== wp_next_scheduled( self::HOOK ) ) {
			return;
		}

		$queue = self::read_queue();
		if ( array() !== $queue ) {
			$next = min( array_column( $queue, 'next_try' ) );
			self::schedule( max( 60, $next - time() ) );
		}
	}

	/**
	 * Pure validation: only constants and narrow version/enum metadata can
	 * leave the WordPress site. Never accept post, error, URL, stack or user
	 * data, including if third parties invoke the audit hook.
	 *
	 * @param array<string, mixed> $metadata Untrusted caller context.
	 * @return array<string, mixed>|null
	 */
	public static function normalize( string $type, array $metadata ): ?array {
		if ( ! isset( self::EVENT_TYPES[ $type ] ) ) {
			return null;
		}

		$clean = array(
			'event_type' => $type,
		);
		if ( in_array( $type, array( 'capture_diagnostic', 'runtime_diagnostic' ), true ) ) {
			$diagnostic = 'capture_diagnostic' === $type ? CaptureDiagnostic::normalize( $metadata['diagnostic'] ?? null ) :
				RuntimeDiagnostic::normalize( $metadata['diagnostic'] ?? null );
			return null === $diagnostic ? null : array_merge( $clean, array( 'diagnostic' => $diagnostic ) );
		}
		if ( isset( $metadata['diagnostic'] ) ) {
			return null;
		}

		foreach ( array( 'from_version', 'to_version' ) as $key ) {
			if ( isset( $metadata[ $key ] ) ) {
				$version = $metadata[ $key ];
				if ( ! is_string( $version ) ||
					! self::valid_version( $version ) ) {
					return null;
				}
				$clean[ $key ] = $version;
			}
		}

		foreach ( array( 'component', 'operation', 'failure_category' ) as $key ) {
			if ( ! isset( $metadata[ $key ] ) ) {
				continue;
			}

			$value = $metadata[ $key ];
			$valid = 'component' === $key ? self::COMPONENTS :
				( 'operation' === $key ? self::OPERATIONS : self::FAILURE_CATEGORIES );
			if ( ! is_string( $value ) || ! isset( $valid[ $value ] ) ) {
				return null;
			}
			$clean[ $key ] = $value;
		}

		if ( 'plugin_updated' === $type && ( ! isset( $clean['from_version'], $clean['to_version'] ) ||
			$clean['from_version'] === $clean['to_version'] ) ) {
			return null;
		}

		if ( 'component_changed' === $type && ! isset( $clean['component'], $clean['to_version'] ) ) {
			return null;
		}

		if ( in_array( $type, array( 'operation_failed', 'operation_succeeded' ), true ) &&
			! isset( $clean['operation'] ) ) {
			return null;
		}

		if ( 'operation_failed' === $type && ! isset( $clean['failure_category'] ) ) {
			return null;
		}

		return $clean;
	}

	/**
	 * @param array<string, mixed> $metadata Narrow approved context.
	 */
	public static function enqueue( string $type, array $metadata = array() ): bool {
		if ( ! Settings::is_usage_telemetry_enabled() ) {
			return false;
		}

		$clean = self::normalize( $type, $metadata );
		if ( null === $clean ) {
			return false;
		}

		$queue = self::read_queue();
		$now   = time();
		$key   = hash( 'sha256', (string) wp_json_encode( $clean ) . '|' . (string) floor( $now / HOUR_IN_SECONDS ) );

		foreach ( $queue as &$event ) {
			if ( isset( $event['group_key'] ) && hash_equals( $event['group_key'], $key ) ) {
				$event['count'] = min( self::MAX_COUNT, $event['count'] + 1 );
				update_option( self::OPTION_QUEUE, $queue, false );
				self::schedule( 60 );
				return true;
			}
		}
		unset( $event );

		if ( count( $queue ) >= self::MAX_QUEUE ) {
			self::update_status( 'queue_full' );
			return false;
		}

		try {
			$id = bin2hex( random_bytes( 16 ) );
		} catch ( \Throwable $exception ) {
			self::update_status( 'randomness_unavailable' );
			return false;
		}

		$queue[] = array(
			'id'        => $id,
			'group_key' => $key,
			'data'      => $clean,
			'count'     => 1,
			'attempts'  => 0,
			'created'   => $now,
			'next_try'  => $now,
		);

		update_option( self::OPTION_QUEUE, $queue, false );
		self::schedule( 60 );
		return true;
	}

	/**
	 * WP-Cron delivery with 2xx acknowledgement, bounded retries and no
	 * performance penalty to normal MCP requests.
	 */
	public static function deliver(): int {
		if ( ! Settings::is_usage_telemetry_enabled() ) {
			self::clear();
			return 0;
		}

		if ( get_transient( self::LOCK ) ) {
			self::ensure_delivery_scheduled();
			return 0;
		}

		set_transient( self::LOCK, '1', 60 );
		$queue     = self::read_queue();
		$remaining = array();
		$accepted  = 0;
		$processed = 0;
		$now       = time();
		$client    = new Client();

		foreach ( $queue as $event ) {
			if ( $event['created'] < $now - self::MAX_EVENT_AGE ||
				$event['attempts'] >= self::MAX_ATTEMPTS ) {
				continue;
			}

			if ( $processed >= self::MAX_BATCH || $event['next_try'] > $now ) {
				$remaining[] = $event;
				continue;
			}

			++$processed;
			$body = array_merge(
				Payload::heartbeat(),
				$event['data'],
				array(
					'event_id' => $event['id'],
					'count'    => $event['count'],
				)
			);

			if ( $client->send_event( $body ) ) {
				++$accepted;
				self::update_status( '', $event['data']['event_type'] );
				continue;
			}

			++$event['attempts'];
			$event['next_try'] = $now + self::retry_seconds( $event['attempts'] );
			$remaining[]       = $event;
			self::update_status( 'delivery_unconfirmed' );
		}

		update_option( self::OPTION_QUEUE, $remaining, false );
		delete_transient( self::LOCK );
		if ( array() !== $remaining ) {
			$next = min( array_column( $remaining, 'next_try' ) );
			self::schedule( max( 60, $next - time() ) );
		}

		return $accepted;
	}

	/**
	 * Synchronous, nonce-protected diagnostic test. Only this explicitly
	 * requested admin action waits for HTTP acknowledgement, never MCP
	 * operations. Unlike queued delivery, success refers to this exact test.
	 */
	public static function send_manual_test(): bool {
		if ( ! Settings::is_usage_telemetry_enabled() ) {
			return false;
		}

		try {
			$id = bin2hex( random_bytes( 16 ) );
		} catch ( \Throwable $exception ) {
			self::update_status( 'randomness_unavailable' );
			return false;
		}

		$accepted = ( new Client() )->send_event(
			array_merge(
				Payload::heartbeat(),
				array(
					'event_id'   => $id,
					'event_type' => 'telemetry_test',
					'count'      => 1,
				)
			)
		);

		self::update_status( $accepted ? '' : 'delivery_unconfirmed', $accepted ? 'telemetry_test' : '' );
		return $accepted;
	}

	/**
	 * Purge unsent data immediately when a user turns telemetry off.
	 */
	public static function clear(): void {
		wp_clear_scheduled_hook( self::HOOK );
		delete_option( self::OPTION_QUEUE );
		delete_option( self::OPTION_STATUS );
		delete_transient( self::LOCK );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function diagnostics(): array {
		$status = get_option( self::OPTION_STATUS, array() );
		if ( ! is_array( $status ) ) {
			$status = array();
		}

		$next_scheduled = wp_next_scheduled( self::HOOK );
		return array(
			'enabled'             => Settings::is_usage_telemetry_enabled(),
			'pending'             => count( self::read_queue() ),
			'last_accepted_at'    => $status['last_accepted_at'] ?? null,
			'last_accepted_type'  => $status['last_accepted_type'] ?? null,
			'last_failure_kind'   => $status['last_failure_kind'] ?? null,
			'next_event_delivery' => false !== $next_scheduled ? $next_scheduled : null,
		);
	}

	public static function retry_seconds( int $attempt ): int {
		return min( self::DAY_IN_SECONDS, 300 * ( 2 ** max( 0, min( 9, $attempt - 1 ) ) ) );
	}

	private static function valid_version( string $candidate ): bool {
		return strlen( $candidate ) <= 48 &&
			1 === preg_match( '/^[0-9][a-zA-Z0-9.+_-]{0,47}$/D', $candidate );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private static function read_queue(): array {
		$raw = get_option( self::OPTION_QUEUE, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$safe = array();
		foreach ( array_slice( $raw, 0, self::MAX_QUEUE ) as $event ) {
			if ( ! is_array( $event ) || ! isset( $event['id'] ) ||
				! isset( $event['group_key'] ) || ! isset( $event['data'] ) ||
				! isset( $event['count'] ) || ! isset( $event['attempts'] ) ||
				! isset( $event['created'] ) || ! isset( $event['next_try'] ) ||
				! is_string( $event['id'] ) ||
				1 !== preg_match( '/^[a-f0-9]{32}$/D', $event['id'] ) ||
				! is_string( $event['group_key'] ) ||
				1 !== preg_match( '/^[a-f0-9]{64}$/D', $event['group_key'] ) ||
				! is_array( $event['data'] ) ||
				! isset( $event['data']['event_type'] ) ||
				! is_string( $event['data']['event_type'] ) ||
				! is_int( $event['count'] ) || $event['count'] < 1 ||
				$event['count'] > self::MAX_COUNT ||
				! is_int( $event['attempts'] ) || $event['attempts'] < 0 ||
				! is_int( $event['created'] ) || ! is_int( $event['next_try'] ) ) {
				continue;
			}

			$normalized = self::normalize( $event['data']['event_type'], $event['data'] );
			if ( null === $normalized || $normalized !== $event['data'] ) {
				continue;
			}

			$safe[] = $event;
		}

		return $safe;
	}

	private static function schedule( int $seconds ): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			if ( true !== wp_schedule_single_event( time() + $seconds, self::HOOK ) &&
				false === wp_next_scheduled( self::HOOK ) ) {
				self::update_status( 'schedule_unconfirmed' );
			}
		}
	}

	private static function update_status( string $failure = '', string $accepted_type = '' ): void {
		$status = get_option( self::OPTION_STATUS, array() );
		if ( ! is_array( $status ) ) {
			$status = array();
		}

		if ( '' !== $accepted_type ) {
			$status['last_accepted_at']   = gmdate( 'c' );
			$status['last_accepted_type'] = $accepted_type;
			$status['last_failure_kind']  = null;
		} elseif ( '' !== $failure ) {
			$status['last_failure_kind'] = $failure;
		}

		update_option( self::OPTION_STATUS, $status, false );
	}

	private function __construct() {
	}
}
