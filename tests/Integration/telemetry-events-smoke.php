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
update_option( Settings::OPTION_USAGE_TELEMETRY, false );
mcp_events_assert( ! EventQueue::enqueue( 'telemetry_test' ), 'Usage opt-out did not stop enqueuing' );
mcp_events_assert( 0 === EventQueue::diagnostics()['pending'], 'Usage opt-out left queued data' );
mcp_events_assert( false === wp_next_scheduled( EventQueue::HOOK ), 'Usage opt-out left scheduled event deliveries' );
mcp_events_assert( false === EventQueue::send_manual_test(), 'Usage opt-out still allowed manual network transmission' );

remove_filter( 'pre_http_request', $intercept, 10 );
update_option( Settings::OPTION_USAGE_TELEMETRY, $initial_option );
EventQueue::clear();

echo 'PASS M0 telemetry: event dedupe, HTTP confirmation/retry, manual test, sanitized MCP failures, full usage opt-out' . PHP_EOL;
