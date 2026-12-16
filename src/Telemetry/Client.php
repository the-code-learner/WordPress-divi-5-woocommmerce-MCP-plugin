<?php
/**
 * Non-blocking telemetry HTTP client.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Telemetry;

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;

final class Client {
	private const HEARTBEAT_ENDPOINT = 'https://divi-mcp-telemetry.partnerships-536.workers.dev/v1/heartbeat';

	private const ERROR_ENDPOINT = 'https://divi-mcp-telemetry.partnerships-536.workers.dev/v1/error';

	private const EVENT_ENDPOINT = 'https://divi-mcp-telemetry-events.partnerships-536.workers.dev/v1/event';

	private const HEARTBEAT_KEYS = array(
		'install_id'           => true,
		'plugin_version'       => true,
		'wp_version'           => true,
		'php_version'          => true,
		'divi_detected'        => true,
		'woocommerce_detected' => true,
	);

	private const EVENT_KEYS = array(
		'event_id'             => true,
		'event_type'           => true,
		'install_id'           => true,
		'plugin_version'       => true,
		'wp_version'           => true,
		'php_version'          => true,
		'divi_detected'        => true,
		'woocommerce_detected' => true,
		'from_version'         => true,
		'to_version'           => true,
		'component'            => true,
		'operation'            => true,
		'failure_category'     => true,
		'count'                => true,
		'diagnostic'           => true,
	);

	private const ERROR_KEYS = array(
		'install_id'     => true,
		'plugin_version' => true,
		'wp_version'     => true,
		'php_version'    => true,
		'error_class'    => true,
		'error_code'     => true,
		'message'        => true,
		'frames'         => true,
		'fingerprint'    => true,
	);

	/** @var callable */
	private $transport;

	/** @var callable */
	private $usage_enabled;

	/** @var callable */
	private $error_enabled;

	/** @var callable */
	private $encoder;

	public function __construct(
		?callable $transport = null,
		?callable $usage_enabled = null,
		?callable $error_enabled = null,
		?callable $encoder = null
	) {
		$this->transport     = $transport ?? static function ( string $url, array $args ) {
			return wp_remote_post( $url, $args );
		};
		$this->usage_enabled = $usage_enabled ?? static function (): bool {
			return Settings::is_usage_telemetry_enabled();
		};
		$this->error_enabled = $error_enabled ?? static function (): bool {
			return Settings::is_error_reporting_enabled();
		};
		$this->encoder       = $encoder ?? static function ( array $payload ) {
			return wp_json_encode( $payload );
		};
	}

	/**
	 * @param array<string, mixed> $payload Heartbeat payload.
	 */
	public function send_heartbeat( array $payload ): bool {
		if ( ! (bool) call_user_func( $this->usage_enabled ) ) {
			return false;
		}

		return $this->post_json( self::HEARTBEAT_ENDPOINT, self::filter_heartbeat_payload( $payload ) );
	}

	/**
	 * @param array<string, mixed> $payload Error payload.
	 */
	public function send_error( array $payload ): bool {
		if ( ! (bool) call_user_func( $this->error_enabled ) ) {
			return false;
		}

		return $this->post_json( self::ERROR_ENDPOINT, self::filter_error_payload( $payload ) );
	}

	/**
	 * Send a heartbeat in WP-Cron and verify a 2xx acknowledgement. Unlike
	 * non-blocking legacy sends, this truthfully records server acceptance.
	 *
	 * @param array<string, mixed> $payload Heartbeat fields.
	 */
	public function send_heartbeat_confirmed( array $payload ): bool {
		if ( ! (bool) call_user_func( $this->usage_enabled ) ) {
			return false;
		}

		return $this->post_json( self::HEARTBEAT_ENDPOINT, self::filter_heartbeat_payload( $payload ), true );
	}

	/**
	 * Bounded event delivery with acknowledgement. No arbitrary client URL.
	 *
	 * @param array<string, mixed> $payload Locally allowlisted event fields.
	 */
	public function send_event( array $payload ): bool {
		if ( ! (bool) call_user_func( $this->usage_enabled ) ) {
			return false;
		}

		return $this->post_json( self::EVENT_ENDPOINT, self::filter_event_payload( $payload ), true );
	}

	/**
	 * @param array<string, mixed> $payload Untrusted event payload.
	 * @return array<string, mixed>
	 */
	public static function filter_event_payload( array $payload ): array {
		$filtered = array_intersect_key( $payload, self::EVENT_KEYS );
		$type     = $filtered['event_type'] ?? '';
		if ( in_array( $type, array( 'capture_diagnostic', 'runtime_diagnostic' ), true ) ) {
			$diagnostic = 'capture_diagnostic' === $type ? CaptureDiagnostic::normalize( $filtered['diagnostic'] ?? null ) :
				RuntimeDiagnostic::normalize( $filtered['diagnostic'] ?? null );
			if ( null === $diagnostic ) {
				return array();
			}
			$filtered['diagnostic'] = $diagnostic;
		} else {
			unset( $filtered['diagnostic'] );
		}
		return $filtered;
	}

	/**
	 * @param array<string, mixed> $payload Untrusted heartbeat payload.
	 * @return array<string, mixed>
	 */
	public static function filter_heartbeat_payload( array $payload ): array {
		return array_intersect_key( $payload, self::HEARTBEAT_KEYS );
	}

	/**
	 * @param array<string, mixed> $payload Untrusted error payload.
	 * @return array<string, mixed>
	 */
	public static function filter_error_payload( array $payload ): array {
		return array_intersect_key( $payload, self::ERROR_KEYS );
	}

	/**
	 * @param array<string, mixed> $payload JSON payload.
	 */
	private function post_json( string $url, array $payload, bool $blocking = false ): bool {
		$body = call_user_func( $this->encoder, $payload );

		if ( ! is_string( $body ) || '' === $body ) {
			return false;
		}

		try {
			$response = call_user_func(
				$this->transport,
				$url,
				array(
					'timeout'     => $blocking ? 4 : 2,
					'blocking'    => $blocking,
					'redirection' => 0,
					'headers'     => array(
						'Content-Type' => 'application/json',
						'User-Agent'   => 'MCPBridgeTelemetry',
					),
					'body'        => $body,
				)
			);
		} catch ( \Throwable $throwable ) {
			return false;
		}

		if ( $blocking ) {
			// WordPress-free PHPUnit transports may return WP_Error stand-ins;
			// do not claim a request was delivered without an HTTP 2xx reply.
			if ( ! is_array( $response ) || ! isset( $response['response']['code'] ) ) {
				return false;
			}
			$code = (int) $response['response']['code'];
			return $code >= 200 && $code < 300;
		}

		return true;
	}
}
