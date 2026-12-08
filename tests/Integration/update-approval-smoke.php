<?php
/**
 * Two-phase WordPress administrator approval, disposable integration tests.
 * No update package is installed or downloaded by this test.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\Security\UpdateApproval;
use CodeLearner\Divi5WooCommerceMCP\WordPress\UpdateApprovalAbilities;
use CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities as WordPressAbilities;

function mcp_approval_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_approval_assert( $admin_id > 0 && current_user_can( 'update_plugins' ) && current_user_can( 'manage_options' ), 'Approval CI requires admin' );

$site_id = SiteIdentity::id();
mcp_approval_assert( is_string( $site_id ) && 64 === strlen( $site_id ), 'Missing site fingerprint' );

$request_ability = wp_get_ability( 'divi5-woocommerce-mcp/request-self-update-approval' );
$status_ability  = wp_get_ability( 'divi5-woocommerce-mcp/get-self-update-approval' );
$guarded_ability = wp_get_ability( 'divi5-woocommerce-mcp/update-self-approved' );
$legacy_ability  = wp_get_ability( 'divi5-woocommerce-mcp/update-self' );

mcp_approval_assert( null !== $request_ability && null !== $status_ability && null !== $guarded_ability && null !== $legacy_ability, 'Approval MCP Abilities must be registered' );

$request = $request_ability->execute(
	array(
		'expected_site_id' => $site_id,
		'expected_version' => '99.0.0',
	)
);

mcp_approval_assert( is_array( $request ) && true === ( $request['success'] ?? false ), 'Cannot request admin approval' );
$id = $request['approval_id'];
mcp_approval_assert( UpdateApproval::valid_id( $id ), 'Approval ID malformed' );

$pending = $status_ability->execute( array( 'approval_id' => $id ) );
mcp_approval_assert( is_array( $pending ) && 'pending' === ( $pending['state'] ?? '' ), 'Request not pending' );

// The old update-self Ability must no longer update without the same
// administrator confirmation. Every rejected call must avoid network and
// WordPress filesystem upgrade side effects.
$legacy_missing_approval = WordPressAbilities::update_self(
	array(
		'expected_site_id' => $site_id,
		'expected_version' => '99.0.0',
	)
);
mcp_approval_assert( 'approval_required_or_invalid' === ( $legacy_missing_approval['error_code'] ?? '' ), 'Legacy update-self bypassed mandatory approval' );

$legacy_pending = WordPressAbilities::update_self(
	array(
		'expected_site_id' => $site_id,
		'expected_version' => '99.0.0',
		'approval_id'      => $id,
	)
);
mcp_approval_assert( 'approval_required_or_invalid' === ( $legacy_pending['error_code'] ?? '' ), 'Unapproved legacy update was accepted' );

$blocked = UpdateApprovalAbilities::update_approved(
	array(
		'expected_site_id' => $site_id,
		'expected_version' => '99.0.0',
		'approval_id'      => $id,
	)
);
mcp_approval_assert( 'approval_required_or_invalid' === ( $blocked['error_code'] ?? '' ), 'Unapproved update not denied' );
mcp_approval_assert( ! UpdateApproval::consume( $id, str_repeat( '0', 64 ), '99.0.0' ), 'Cross-site approval consumption succeeded' );

$subscriber = get_user_by( 'login', 'mcp-approval-ci-subscriber' );
if ( ! $subscriber ) {
	$new_id = wp_create_user( 'mcp-approval-ci-subscriber', 'ephemeral-ci-only', 'mcp-approval-ci@example.invalid' );
	mcp_approval_assert( ! is_wp_error( $new_id ), 'Could not create disposable subscriber' );
	$subscriber = get_user_by( 'id', (int) $new_id );
}
mcp_approval_assert( $subscriber instanceof WP_User, 'Missing subscriber identity' );
$subscriber->set_role( 'subscriber' );

wp_set_current_user( (int) $subscriber->ID );
mcp_approval_assert( ! UpdateApproval::approve_pending( $id ), 'Subscriber approved another user request' );
mcp_approval_assert( ! UpdateApproval::consume( $id, $site_id, '99.0.0' ), 'Subscriber consumed another user request' );
mcp_approval_assert( ! UpdateApprovalAbilities::can_update(), 'Subscriber retained administrative update privilege' );

wp_set_current_user( $admin_id );
mcp_approval_assert( UpdateApproval::approve_pending( $id ), 'Original WP admin could not approve request' );
mcp_approval_assert( ! UpdateApproval::approve_pending( $id ), 'Approval was not a one-way transition' );

$approved = $status_ability->execute( array( 'approval_id' => $id ) );
mcp_approval_assert( is_array( $approved ) && 'approved' === ( $approved['state'] ?? '' ), 'Approved request not observable' );

mcp_approval_assert( ! UpdateApproval::consume( $id, $site_id, '98.0.0' ), 'Wrong version was accepted' );

// Dynamic permission loss must revoke even an already approved update.
// Exercise WordPress's live capability filter and restore it immediately.
$revoke_manage_options = static function ( $allcaps ) {
	$allcaps['manage_options'] = false;
	return $allcaps;
};
add_filter( 'user_has_cap', $revoke_manage_options, PHP_INT_MAX, 1 );
$revoked_consume = UpdateApproval::consume( $id, $site_id, '99.0.0' );
remove_filter( 'user_has_cap', $revoke_manage_options, PHP_INT_MAX );
mcp_approval_assert( ! $revoked_consume, 'A previously approved update ignored revoked administrator permissions' );
mcp_approval_assert( UpdateApproval::consume( $id, $site_id, '99.0.0' ), 'Exact authorized approval not consumed' );
mcp_approval_assert( ! UpdateApproval::consume( $id, $site_id, '99.0.0' ), 'Approval was reusable' );

$legacy_replay = WordPressAbilities::update_self(
	array(
		'expected_site_id' => $site_id,
		'expected_version' => '99.0.0',
		'approval_id'      => $id,
	)
);
mcp_approval_assert( 'approval_required_or_invalid' === ( $legacy_replay['error_code'] ?? '' ), 'Consumed approval replay bypassed central updater guard' );

$site_mismatch = WordPressAbilities::update_self(
	array(
		'expected_site_id' => str_repeat( '0', 64 ),
		'expected_version' => '99.0.0',
		'approval_id'      => $id,
	)
);
mcp_approval_assert( 'site_identity_mismatch' === ( $site_mismatch['error_code'] ?? '' ), 'Update target site identity was not enforced' );

$missing = $status_ability->execute( array( 'approval_id' => $id ) );
mcp_approval_assert( 'approval_not_found' === ( $missing['error_code'] ?? '' ), 'Consumed approval still readable' );
mcp_approval_assert( ! UpdateApproval::consume( 'invalid', $site_id, '99.0.0' ), 'Malformed approval accepted' );

echo 'PASS M0 mandatory update approvals: legacy/modern preflight denial, exact site/version, WP admin transition, atomic consume and replay protection' . PHP_EOL;
