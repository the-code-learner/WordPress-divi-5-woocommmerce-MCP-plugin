<?php
/**
 * Privacy-safe telemetry events and retry contract tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Telemetry\Client;
use CodeLearner\Divi5WooCommerceMCP\Telemetry\EventQueue;
use CodeLearner\Divi5WooCommerceMCP\Telemetry\Telemetry;
use PHPUnit\Framework\TestCase;

final class EventQueueTest extends TestCase {
	public function test_operation_outcome_fields_are_strictly_allowlisted(): void {
		$clean = EventQueue::normalize(
			'operation_failed',
			array(
				'operation'        => 'woocommerce',
				'failure_category' => 'conflict',
				'email'            => 'person@example.test',
				'post_id'          => 234,
				'customer_name'    => 'Private customer',
				'error_message'    => 'private content',
				'site_url'         => 'https://private.example.test',
				'api_token'        => 'secret',
			)
		);
		self::assertSame(
			array(
				'event_type'       => 'operation_failed',
				'operation'        => 'woocommerce',
				'failure_category' => 'conflict',
			),
			$clean
		);
		self::assertNull( EventQueue::normalize( 'operation_failed', array( 'operation' => 'woocommerce' ) ) );
		self::assertNull( EventQueue::normalize( 'operation_succeeded', array( 'operation' => 'read_email' ) ) );
		self::assertNull( EventQueue::normalize( 'arbitrary_telemetry_event', array() ) );
		self::assertNull( EventQueue::normalize( 'component_changed', array( 'component' => 'wordpress' ) ) );
	}

	public function test_version_change_requires_real_version_transition(): void {
		self::assertNull(
			EventQueue::normalize(
				'plugin_updated',
				array(
					'from_version' => '1.4.0-beta.2',
					'to_version'   => '1.4.0-beta.2',
				)
			)
		);
		self::assertSame(
			array(
				'event_type'   => 'plugin_updated',
				'from_version' => '1.4.0-beta.1',
				'to_version'   => '1.4.0-beta.2',
			),
			EventQueue::normalize(
				'plugin_updated',
				array(
					'from_version' => '1.4.0-beta.1',
					'to_version'   => '1.4.0-beta.2',
				)
			)
		);
		self::assertNull(
			EventQueue::normalize(
				'plugin_updated',
				array(
					'from_version' => 'https://private.test',
					'to_version'   => '1.4.0',
				)
			)
		);
	}

	public function test_capture_diagnostics_discard_private_state_and_validate_nested_fields(): void {
		$state = array(
			'phase' => 'failed', 'started' => 100, 'finished' => 198,
			'error_code' => 'qemu_capture_document_not_ready', 'post_id' => 123,
			'request' => array( 'source_type' => 'external', 'preset' => 'laptop_screen', 'javascript' => true, 'url' => 'https://private.test' ),
			'worker_progress' => array( 'requests' => 42, 'private' => 'secret' ),
			'warnings' => array( 'qemu_capture_diagnostic:v10;page_load=0;net_other_origin=3;up_redirect=1;up_first_http=302;up_first_index=2;host_elapsed_ms=95059;url=private;guest_mem_post=ge256m' ),
		);
		$d = \CodeLearner\Divi5WooCommerceMCP\Telemetry\CaptureDiagnostic::from_state( $state );
		self::assertSame( 98000, $d['elapsed_ms'] );
		self::assertSame( 42, $d['requests'] );
		self::assertSame( 3, $d['net_other_origin'] );
		self::assertSame( 1, $d['up_redirect'] );
		self::assertSame( 302, $d['up_first_http'] );
		self::assertSame( 95059, $d['host_elapsed_ms'] );
		self::assertSame( 'ge256m', $d['mem'] );
		self::assertStringNotContainsString( 'private', (string) json_encode( $d ) );
		self::assertSame( $d, EventQueue::normalize( 'capture_diagnostic', array( 'diagnostic' => $d ) )['diagnostic'] );
		self::assertNull( EventQueue::normalize( 'capture_diagnostic', array( 'diagnostic' => array_merge( $d, array( 'url' => 'secret' ) ) ) ) );
		self::assertNull( EventQueue::normalize( 'capture_diagnostic', array( 'diagnostic' => array_merge( $d, array( 'net_requests' => 4097 ) ) ) ) );
	}

	public function test_runtime_diagnostic_contract_rejects_unverified_ready_state(): void {
		$d = array( 'version' => '1.4.0-beta.162', 'phase' => 'ready', 'error' => 'none', 'downloaded_bytes' => 175172105, 'files_installed' => 61, 'verified' => 1 );
		self::assertSame( $d, EventQueue::normalize( 'runtime_diagnostic', array( 'diagnostic' => $d ) )['diagnostic'] );
		self::assertNull( EventQueue::normalize( 'runtime_diagnostic', array( 'diagnostic' => array_merge( $d, array( 'verified' => 0 ) ) ) ) );
		self::assertNull( EventQueue::normalize( 'runtime_diagnostic', array( 'diagnostic' => array_merge( $d, array( 'url' => 'private' ) ) ) ) );
	}

	public function test_retry_backoff_is_bounded_and_exponential(): void {
		self::assertSame( 300, EventQueue::retry_seconds( 1 ) );
		self::assertSame( 600, EventQueue::retry_seconds( 2 ) );
		self::assertSame( 1200, EventQueue::retry_seconds( 3 ) );
		self::assertSame( 86400, EventQueue::retry_seconds( 99 ) );
	}

	public function test_only_generic_mcp_action_groups_are_transmitted(): void {
		self::assertSame( 'divi', Telemetry::operation_group( 'divi-document-native-mutate' ) );
		self::assertSame( 'woocommerce', Telemetry::operation_group( 'woo-update-draft-product' ) );
		self::assertSame( 'wordpress', Telemetry::operation_group( 'wp-create-draft' ) );
		self::assertSame( 'plugin_update', Telemetry::operation_group( 'update-self' ) );
		self::assertSame( 'read', Telemetry::operation_group( 'get-status' ) );
		self::assertSame( 'validation', Telemetry::failure_category( 'invalid_schema_x' ) );
		self::assertSame( 'authorization', Telemetry::failure_category( 'forbidden_or_site_mismatch' ) );
		self::assertSame( 'conflict', Telemetry::failure_category( 'etag_changed' ) );
		self::assertSame( 'runtime', Telemetry::failure_category( 'customer-private-string' ) );
	}

	public function test_confirmed_event_delivery_requires_actual_http_success(): void {
		$enabled = static function (): bool {
			return true;
		};
		$encoder = static function ( array $payload ): string {
			return (string) json_encode( $payload );
		};
		$payload = array(
			'event_id'      => str_repeat( 'a', 32 ),
			'install_id'    => str_repeat( 'b', 32 ),
			'event_type'    => 'telemetry_test',
			'plugin_version'=> '1.4.0-beta.2',
			'api_token'     => 'should never be included',
			'site_url'      => 'https://not-allowed.test',
			'count'         => 1,
		);

		$captured = array();
		$transport = static function ( string $url, array $args ) use ( &$captured ): array {
			$captured = array( $url, $args );
			return array(
				'response' => array( 'code' => 200 ),
			);
		};
		$client = new Client( $transport, $enabled, $enabled, $encoder );
		self::assertTrue( $client->send_event( $payload ) );
		self::assertTrue( $captured[1]['blocking'] );
		self::assertSame( 4, $captured[1]['timeout'] );
		self::assertSame( 'MCPBridgeTelemetry', $captured[1]['headers']['User-Agent'] );
		self::assertStringContainsString( '/v1/event', $captured[0] );
		self::assertStringNotContainsString( 'api_token', $captured[1]['body'] );
		self::assertStringNotContainsString( 'site_url', $captured[1]['body'] );

		foreach ( array( 400, 429, 500, 503 ) as $status ) {
			$failed = new Client(
				static function () use ( $status ): array {
					return array( 'response' => array( 'code' => $status ) );
				},
				$enabled,
				$enabled,
				$encoder
			);
			self::assertFalse( $failed->send_event( $payload ) );
		}
	}
}
