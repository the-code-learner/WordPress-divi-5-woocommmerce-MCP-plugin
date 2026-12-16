<?php
/**
 * Isolated WordPress + Divi 5 + WooCommerce telemetry acceptance.
 * Network requests to Cloudflare are intercepted and never transmitted.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Telemetry\EventQueue;
use CodeLearner\Divi5WooCommerceMCP\Telemetry\Abilities as TelemetryAbilities;
use CodeLearner\Divi5WooCommerceMCP\Version;
use CodeLearner\Divi5WooCommerceMCP\Telemetry\Telemetry;

function mcp_events_assert( bool $okay, string $reason ): void {
	if ( ! $okay ) {
		throw new RuntimeException( $reason );
	}
}

$administrator = get_current_user_id();
mcp_events_assert( $administrator > 0 && current_user_can( 'manage_options' ), 'Telemetry acceptance requires disposable WP administrator' );

$initial_option = get_option( Settings::OPTION_USAGE_TELEMETRY, true );
update_option( Settings::OPTION_USAGE_TELEMETRY, true );
EventQueue::clear();

$http_status = 503;
$requests    = array();
$intercept   = static function ( $preempt, $args, $url ) use ( &$http_status, &$requests ) {
	if ( false === strpos( $url, 'divi-mcp-telemetry-events.partnerships-536.workers.dev/v1/event' ) ) {
		return $preempt;
	}
	$body = json_decode( $args['body'] ?? '{}', true );
	$requests[] = array( 'args' => $args, 'body' => $body );
	return array(
		'response' => array(
			'code'    => $http_status,
			'message' => $http_status >= 200 && $http_status < 300 ? 'OK' : 'Unavailable',
		),
		'headers'  => array(),
		'body'     => '{}',
		'cookies'  => array(),
	);
};
add_filter( 'pre_http_request', $intercept, 10, 3 );

mcp_events_assert(
	EventQueue::enqueue( 'operation_failed', array( 'operation' => 'wordpress', 'failure_category' => 'validation', 'post_id' => 999, 'content' => 'never send this' ) ),
	'Cannot enqueue safe event'
);
mcp_events_assert(
	EventQueue::enqueue( 'operation_failed', array( 'operation' => 'wordpress', 'failure_category' => 'validation' ) ),
	'Cannot aggregate repeated event'
);

$pending = get_option( EventQueue::OPTION_QUEUE, array() );
mcp_events_assert( is_array( $pending ) && 1 === count( $pending ), 'Identical events were not aggregated' );
mcp_events_assert( 2 === $pending[0]['count'], 'Aggregate did not increment' );
mcp_events_assert( ! isset( $pending[0]['data']['post_id'] ), 'Private ID survived telemetry sanitization' );

mcp_events_assert( 0 === EventQueue::deliver(), 'HTTP 503 incorrectly counted as accepted' );
$status = EventQueue::diagnostics();
mcp_events_assert( 1 === $status['pending'], 'Unconfirmed event was dropped instead of retained' );
mcp_events_assert( 'delivery_unconfirmed' === $status['last_failure_kind'], 'Missing last unconfirmed delivery diagnostic' );
mcp_events_assert( true === $requests[0]['args']['blocking'], 'Event delivery did not wait for acknowledgement' );
mcp_events_assert( ! isset( $requests[0]['body']['content'] ), 'Unexpected content in HTTP telemetry payload' );
mcp_events_assert( ! isset( $requests[0]['body']['post_id'] ), 'Unexpected WordPress object ID in HTTP telemetry payload' );
mcp_events_assert( 2 === $requests[0]['body']['count'], 'Aggregated event count not transmitted' );

// Simulate a vanished cron event with an otherwise valid, backed-off queue.
// Repair must not send HTTP or reset the retry deadline.
$retry_at = get_option( EventQueue::OPTION_QUEUE )[0]['next_try'];
wp_clear_scheduled_hook( EventQueue::HOOK );
$before = count( $requests );
mcp_events_assert( false === wp_next_scheduled( EventQueue::HOOK ), 'Fixture did not remove the cron event' );
mcp_events_assert( 25 === has_action( 'init', array( EventQueue::class, 'ensure_delivery_scheduled' ) ), 'Cron recovery is not registered on ordinary requests' );
EventQueue::ensure_delivery_scheduled();
$recovered_at = wp_next_scheduled( EventQueue::HOOK );
mcp_events_assert( is_int( $recovered_at ) && $recovered_at >= $retry_at, 'Missing cron recovery or retry deadline bypass' );
mcp_events_assert( count( $requests ) === $before && 1 === EventQueue::diagnostics()['pending'], 'Cron recovery sent or discarded an event' );
EventQueue::ensure_delivery_scheduled();
mcp_events_assert( $recovered_at === wp_next_scheduled( EventQueue::HOOK ), 'Cron recovery duplicated the existing schedule' );

$http_status = 200;
$pending     = get_option( EventQueue::OPTION_QUEUE, array() );
$pending[0]['next_try'] = time() - 1;
update_option( EventQueue::OPTION_QUEUE, $pending, false );
mcp_events_assert( 1 === EventQueue::deliver(), 'Server 200 was not confirmed' );
mcp_events_assert( 0 === EventQueue::diagnostics()['pending'], 'Acknowledged event not removed' );

$before = count( $requests );
$http_status = 503;
mcp_events_assert( false === EventQueue::send_manual_test(), 'Failed manual test was falsely confirmed' );
mcp_events_assert( count( $requests ) === $before + 1, 'Manual test did not invoke its own request' );
$http_status = 200;
mcp_events_assert( EventQueue::send_manual_test(), 'Acknowledged manual test did not report success' );
mcp_events_assert(
	'telemetry_test' === EventQueue::diagnostics()['last_accepted_type'],
	'Manual test was not independently identified'
);

// Confirm the actual MCP Adapter tools expose only role-guarded,
// version-bound diagnostics and one benign synthetic test.
$read_ability = wp_get_ability( 'divi5-woocommerce-mcp/telemetry-diagnostics' );
$test_ability = wp_get_ability( 'divi5-woocommerce-mcp/telemetry-test' );
mcp_events_assert( $read_ability && $test_ability, 'Telemetry MCP abilities were not registered' );
$guard = array( 'expected_plugin_version' => Version::NUMBER );
$diagnostics = $read_ability->execute( $guard );
mcp_events_assert(
	true === ( $diagnostics['success'] ?? false ) &&
	Version::NUMBER === $diagnostics['plugin_version'],
	'Admin telemetry diagnostics were not readable by MCP'
);
$ack = $test_ability->execute( $guard );
mcp_events_assert(
	true === ( $ack['success'] ?? false ) && true === $ack['http_acknowledged'],
	'Explicit MCP telemetry test did not require a successful HTTP response'
);
$wrong_version = TelemetryAbilities::test( array( 'expected_plugin_version' => '0.0.0' ) );
mcp_events_assert(
	'forbidden_or_version_mismatch' === ( $wrong_version['error_code'] ?? '' ),
	'A stale plugin version incorrectly authorized the synthetic event'
);
$subscriber = get_user_by( 'login', 'mcp-telemetry-ci-subscriber' );
if ( ! $subscriber ) {
	$new_id = wp_create_user( 'mcp-telemetry-ci-subscriber', 'ephemeral-ci-only', 'mcp-telemetry-ci@example.invalid' );
	mcp_events_assert( ! is_wp_error( $new_id ), 'Could not create disposable telemetry subscriber' );
	$subscriber = get_user_by( 'id', (int) $new_id );
}
mcp_events_assert( $subscriber instanceof WP_User, 'Missing subscriber identity' );
$subscriber->set_role( 'subscriber' );
wp_set_current_user( (int) $subscriber->ID );
mcp_events_assert(
	false === TelemetryAbilities::can_manage( $guard ),
	'Subscriber incorrectly received MCP telemetry admin access'
);
mcp_events_assert(
	'forbidden_or_version_mismatch' === TelemetryAbilities::diagnostics( $guard )['error_code'],
	'Direct admin-only telemetry diagnostics were accessible by subscriber'
);
mcp_events_assert(
	'forbidden_or_version_mismatch' === TelemetryAbilities::test( $guard )['error_code'],
	'Direct synthetic telemetry send was accessible by subscriber'
);
wp_set_current_user( $administrator );

EventQueue::clear();
Telemetry::record_mcp_outcome(
	'divi5-woocommerce-mcp/divi-document-mutate',
	array(
		'success'        => false,
		'error_code'     => 'invalid_schema',
		'email'          => 'secret@example.invalid',
		'request_payload'=> 'private document',
	)
);
$pending = get_option( EventQueue::OPTION_QUEUE, array() );
mcp_events_assert( 1 === count( $pending ), 'Instrumented failed MCP operation was not enqueued' );
mcp_events_assert(
	'divi' === $pending[0]['data']['operation'] &&
	'validation' === $pending[0]['data']['failure_category'],
	'MCP outcome did not use coarse categories'
);
mcp_events_assert(
	! isset( $pending[0]['data']['email'], $pending[0]['data']['request_payload'] ),
	'Sensitive audit context reached the pending queue'
);

EventQueue::clear();
$capture_state = array(
	'phase' => 'failed', 'started' => 100, 'finished' => 198,
	'error_code' => 'qemu_capture_document_not_ready', 'post_id' => 987,
	'request' => array( 'source_type' => 'external', 'preset' => 'laptop_screen', 'javascript' => true, 'url' => 'https://private.example.invalid' ),
	'worker_progress' => array( 'requests' => 42, 'bytes_served' => 3460219, 'private' => 'sensitive' ),
	'warnings' => array( 'qemu_capture_diagnostic:v10;page_load=0;net_other_origin=3;net_failed=2;guest_mem_post=ge256m' ),
);
$runtime_state = array( 'phase' => 'ready', 'downloaded_bytes' => 175172105, 'files_installed' => 61 );
\CodeLearner\Divi5WooCommerceMCP\Telemetry\CaptureDiagnostic::record( $capture_state );
\CodeLearner\Divi5WooCommerceMCP\Telemetry\RuntimeDiagnostic::record( array( 'phase' => 'extracting' ), $runtime_state );
\CodeLearner\Divi5WooCommerceMCP\Telemetry\RuntimeDiagnostic::record( $runtime_state, $runtime_state );
mcp_events_assert( 2 === EventQueue::diagnostics()['pending'], 'Capture and runtime diagnostics must enqueue once' );
$before = count( $requests );
mcp_events_assert( 2 === EventQueue::deliver(), 'Diagnostic events must survive the actual queue and HTTP filter' );
$capture_body = $requests[$before]['body'];
$runtime_body = $requests[$before + 1]['body'];
mcp_events_assert( 'capture_diagnostic' === $capture_body['event_type'] && Version::NUMBER === $capture_body['diagnostic']['version'], 'Missing capture diagnostic version' );
mcp_events_assert( 42 === $capture_body['diagnostic']['requests'] && 3 === $capture_body['diagnostic']['net_other_origin'] && 98000 === $capture_body['diagnostic']['elapsed_ms'], 'Capture metrics lost in delivery' );
mcp_events_assert( 'runtime_diagnostic' === $runtime_body['event_type'] && 1 === $runtime_body['diagnostic']['verified'] && 61 === $runtime_body['diagnostic']['files_installed'], 'Runtime metrics lost in delivery' );
mcp_events_assert( false === strpos( $requests[$before]['args']['body'], 'private.example.invalid' ) && ! isset( $capture_body['diagnostic']['post_id'] ), 'Private capture fields were transmitted' );

// Isolated acknowledged heartbeat; no external HTTP is performed.
$heartbeat_calls = 0;
$heartbeat_intercept = static function ( $preempt, $args, $url ) use ( &$heartbeat_calls ) {
	if ( false !== strpos( $url, 'divi-mcp-telemetry.partnerships-536.workers.dev/v1/heartbeat' ) ) {
		++$heartbeat_calls;
		return array( 'response' => array( 'code' => 200 ), 'body' => '{}' );
	}
	return $preempt;
};
add_filter( 'pre_http_request', $heartbeat_intercept, 10, 3 );
wp_clear_scheduled_hook( Telemetry::HEARTBEAT_HOOK );
Telemetry::run_heartbeat();
remove_filter( 'pre_http_request', $heartbeat_intercept, 10 );
mcp_events_assert( 1 === $heartbeat_calls && is_string( Telemetry::diagnostics()['last_confirmed_heartbeat'] ), 'Successful heartbeat acknowledgement was lost' );

EventQueue::clear();
update_option( Settings::OPTION_USAGE_TELEMETRY, false );
EventQueue::ensure_delivery_scheduled();
mcp_events_assert( null === Telemetry::diagnostics()['last_confirmed_heartbeat'], 'Usage opt-out retained heartbeat acknowledgement' );
\CodeLearner\Divi5WooCommerceMCP\Telemetry\CaptureDiagnostic::record( $capture_state );
\CodeLearner\Divi5WooCommerceMCP\Telemetry\RuntimeDiagnostic::record( array( 'phase' => 'extracting' ), $runtime_state );
mcp_events_assert( ! EventQueue::enqueue( 'telemetry_test' ), 'Usage opt-out did not stop enqueuing' );
mcp_events_assert( 0 === EventQueue::diagnostics()['pending'], 'Usage opt-out left queued data' );
mcp_events_assert( false === wp_next_scheduled( EventQueue::HOOK ), 'Usage opt-out left scheduled event deliveries' );
mcp_events_assert( false === EventQueue::send_manual_test(), 'Usage opt-out still allowed manual network transmission' );

remove_filter( 'pre_http_request', $intercept, 10 );
update_option( Settings::OPTION_USAGE_TELEMETRY, $initial_option );
EventQueue::clear();

echo 'PASS M0 telemetry: event dedupe, HTTP confirmation/retry, manual test, sanitized MCP failures, capture/runtime diagnostic delivery, full usage opt-out' . PHP_EOL;
