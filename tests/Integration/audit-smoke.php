<?php
/**
 * Local audit persistence, retention and authorization acceptance in CI.
 * The disposable environment is destroyed after the workflow.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Audit\Abilities as AuditAbilities;
use CodeLearner\Divi5WooCommerceMCP\Audit\Logger;
use CodeLearner\Divi5WooCommerceMCP\Audit\Store;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

function mcp_audit_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_audit_assert( $admin_id > 0 && current_user_can( 'manage_options' ), 'Audit smoke requires WP administrator' );
mcp_audit_assert( Store::install(), 'Could not initialize current blog audit table' );

$site_id = SiteIdentity::id();
mcp_audit_assert( is_string( $site_id ) && strlen( $site_id ) === 64, 'Site fingerprint is unavailable' );

$ability = wp_get_ability( 'divi5-woocommerce-mcp/audit-list' );
mcp_audit_assert( null !== $ability, 'Audit list MCP Ability is not registered' );
mcp_audit_assert( AuditAbilities::can_read( array( 'expected_site_id' => $site_id ) ), 'Authorized site-bound read denied' );

$secret = 'DO-NOT-PERSIST-MCP-OAUTH-PASSWORD-123';
$stamp  = uniqid( 'mcp-audit-ci-', false );
Logger::record(
	'divi5-woocommerce-mcp/test-audit-' . $stamp,
	array(
		'user_id'          => 99999,
		'site_id'          => str_repeat( '0', 64 ),
		'expected_version' => '1.3.0',
		'state'            => 'approved',
		'success'          => true,
		'oauth_token'      => $secret,
		'request_body'     => array( 'password' => $secret ),
		'error_message'    => $secret,
	)
);
Logger::record(
	'divi5-woocommerce-mcp/test-second-' . $stamp,
	array(
		'state'      => 'consumed',
		'error_code' => 'no_error',
	)
);

$list = $ability->execute(
	array(
		'expected_site_id' => $site_id,
		'limit'            => 100,
	)
);
mcp_audit_assert( is_array( $list ) && true === ( $list['success'] ?? false ), 'Audit MCP reader failed' );

$events  = $list['items'];
$matches = array_values(
	array_filter(
		$events,
		static function ( $event ) use ( $stamp ) {
			return false !== strpos( (string) $event['action'], $stamp );
		}
	)
);
mcp_audit_assert( count( $matches ) === 2, 'Audit did not persist both events' );

foreach ( $matches as $event ) {
	mcp_audit_assert( (int) $event['user_id'] === $admin_id, 'Audit identity was spoofed from caller metadata' );
	$serialized = wp_json_encode( $event );
	mcp_audit_assert( is_string( $serialized ) && false === strpos( $serialized, $secret ), 'Audit persisted forbidden credentials' );
	mcp_audit_assert( false === strpos( $serialized, 'request_body' ), 'Audit persisted a raw operation payload' );
	mcp_audit_assert( false === strpos( $serialized, 'oauth_token' ), 'Audit persisted OAuth metadata' );
}

$wrong_site = AuditAbilities::list_events( array( 'expected_site_id' => str_repeat( '0', 64 ) ) );
mcp_audit_assert( false === ( $wrong_site['success'] ?? true ), 'Cross-site audit read was permitted' );

$page = AuditAbilities::list_events(
	array(
		'expected_site_id' => $site_id,
		'limit'            => 1,
	)
);
mcp_audit_assert( true === ( $page['success'] ?? false ) && count( $page['items'] ) === 1, 'Audit cursor page not bounded' );
if ( $page['has_more'] ) {
	$next = AuditAbilities::list_events(
		array(
			'expected_site_id' => $site_id,
			'before_id'        => $page['next_before_id'],
			'limit'            => 1,
		)
	);
	mcp_audit_assert( true === ( $next['success'] ?? false ), 'Audit cursor failed' );
	mcp_audit_assert( $next['items'][0]['id'] < $page['items'][0]['id'], 'Audit cursor returned duplicate entry' );
}

$unbounded = AuditAbilities::list_events(
	array(
		'expected_site_id' => $site_id,
		'limit'            => 101,
	)
);
mcp_audit_assert( 'invalid_audit_pagination' === ( $unbounded['error_code'] ?? '' ), 'Unbounded audit read was allowed' );

$subscriber = get_user_by( 'login', 'mcp-audit-ci-subscriber' );
if ( ! $subscriber ) {
	$new_id = wp_create_user( 'mcp-audit-ci-subscriber', 'ephemeral-ci-only', 'mcp-audit-ci@example.invalid' );
	mcp_audit_assert( ! is_wp_error( $new_id ), 'Could not create disposable audit subscriber' );
	$subscriber = get_user_by( 'id', (int) $new_id );
}
mcp_audit_assert( $subscriber instanceof WP_User, 'Missing subscriber identity' );
$subscriber->set_role( 'subscriber' );
wp_set_current_user( (int) $subscriber->ID );

$denied = AuditAbilities::list_events( array( 'expected_site_id' => $site_id ) );
mcp_audit_assert( false === ( $denied['success'] ?? true ), 'Subscriber bypassed audit Ability permissions' );
$direct = Store::page( $site_id );
mcp_audit_assert( false === ( $direct['success'] ?? true ), 'Subscriber bypassed direct Store::page guard' );
wp_set_current_user( $admin_id );

// Retention test moves just one disposable event into the past and verifies
// automatic cleanup leaves all fresh events accessible.
global $wpdb;
$oldest = end( $matches );
$expiry = gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS );
$edited = $wpdb->update(
	$wpdb->prefix . 'mcp_bridge_audit',
	array( 'recorded_at' => $expiry ),
	array( 'id' => (int) $oldest['id'] ),
	array( '%s' ),
	array( '%d' )
);
mcp_audit_assert( 1 === $edited, 'Could not prepare disposable expired audit record' );
mcp_audit_assert( Store::prune() >= 1, 'Expired event was not pruned' );

$remaining = Store::page( $site_id, PHP_INT_MAX, 100 );
$actions   = array_column( $remaining['items'], 'action' );
mcp_audit_assert( ! in_array( (string) $oldest['action'], $actions, true ), 'Expired audit event remains after pruning' );
mcp_audit_assert( wp_next_scheduled( Store::CLEANUP_HOOK ) !== false, 'Daily audit retention job was not scheduled' );

echo 'PASS M0 audit: durable local events, secret scrubbing, real user/site, cursor, subscriber denial and 30-day retention' . PHP_EOL;
