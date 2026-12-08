<?php
/**
 * Delegated WordPress-user authorization acceptance in disposable WP-CLI.
 * All users and drafts exist only inside the GitHub Actions test database.
 */
// Evaluated using WP-CLI eval-file: no strict_types declaration.

use CodeLearner\Divi5WooCommerceMCP\Divi\Abilities as DiviAbilities;
use CodeLearner\Divi5WooCommerceMCP\Divi\CleanBreakAbilities;
use CodeLearner\Divi5WooCommerceMCP\Divi\NativeModuleAbilities;
use CodeLearner\Divi5WooCommerceMCP\Divi\RuntimeBridgeAbilities;
use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Updates\SelfUpdater;
use CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities as WordPressAbilities;
use CodeLearner\Divi5WooCommerceMCP\WooCommerce\Abilities as WooAbilities;

function mcp_delegated_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function mcp_delegated_user( string $login, string $role ): int {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		$id = wp_create_user( $login, 'ci-disposable-credential-not-for-real-sites', $login . '@example.invalid' );
		mcp_delegated_assert( ! is_wp_error( $id ), 'Cannot create disposable ' . $role );
		$user = get_user_by( 'id', (int) $id );
	}

	mcp_delegated_assert( $user instanceof \WP_User, 'Missing disposable user' );
	$user->set_role( $role );
	return (int) $user->ID;
}

$original_user_id = get_current_user_id();
mcp_delegated_assert( $original_user_id > 0 && current_user_can( 'update_plugins' ), 'CI must begin under plugin administrator' );
$profile_ability = wp_get_ability( 'divi5-woocommerce-mcp/get-access-profile' );
mcp_delegated_assert( null !== $profile_ability, 'New delegated access profile Ability was not registered' );
$admin = $profile_ability->execute();
mcp_delegated_assert( is_array( $admin ) && true === ( $admin['success'] ?? false ), 'Admin access profile unavailable: ' . wp_json_encode( $admin ) );
mcp_delegated_assert( $original_user_id === $admin['user_id'] && $admin['capabilities']['update_plugins'], 'Admin profile is not bound to logged-in user' );
mcp_delegated_assert( $admin['site_url'] === home_url( '/' ), 'Profile is bound to the wrong WordPress site' );

$admin_draft = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'draft',
		'post_title'  => 'Delegated authorization private admin fixture',
		'post_author' => $original_user_id,
	),
	true
);
mcp_delegated_assert( is_int( $admin_draft ) && $admin_draft > 0, 'Unable to create private admin draft' );
$original_draft_content = (string) get_post_field( 'post_content', $admin_draft );

$editor_id = mcp_delegated_user( 'mcp-delegated-ci-editor', 'editor' );
$editor_draft = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'draft',
		'post_title'  => 'Delegated authorization editor fixture',
		'post_author' => $editor_id,
	),
	true
);
mcp_delegated_assert( is_int( $editor_draft ) && $editor_draft > 0, 'Unable to create editor draft' );
wp_set_current_user( $editor_id );

$editor = $profile_ability->execute();
mcp_delegated_assert( is_array( $editor ) && true === ( $editor['success'] ?? false ), 'Editor profile failed' );
mcp_delegated_assert( $editor_id === $editor['user_id'], 'Editor user identity was not propagated to MCP' );
mcp_delegated_assert( $editor['capabilities']['edit_posts'] && ! $editor['capabilities']['update_plugins'], 'Editor privilege separation failed' );
mcp_delegated_assert( DelegatedPermissions::can_edit_post( array( 'post_id' => $editor_draft ) ), 'Editor cannot edit own draft' );
mcp_delegated_assert( ! WordPressAbilities::can_update_self(), 'Editor must not update WordPress plugins' );
$blocked_update = WordPressAbilities::update_self( array( 'expected_version' => '99.0.0' ) );
mcp_delegated_assert( false === ( $blocked_update['success'] ?? true ) && 'forbidden' === ( $blocked_update['error_code'] ?? '' ), 'Direct MCP updater callback ignored editor permissions' );
$blocked_underlying = SelfUpdater::update_self( array( 'expected_version' => '99.0.0' ) );
mcp_delegated_assert( 'forbidden' === ( $blocked_underlying['error_code'] ?? '' ), 'Underlying updater ignored editor permissions' );

// Revoke privileges without issuing a new OAuth grant. A subsequent request
// must use the live WordPress user role, not a cached consent-time snapshot.
$editor_user = get_user_by( 'id', $editor_id );
$editor_user->set_role( 'subscriber' );
// OAuth requests are separate PHP requests; reset the WP_User cache to emulate
// a new bearer request after the user's role has changed.
wp_set_current_user( 0 );
wp_set_current_user( $editor_id );
$downgraded = $profile_ability->execute();
mcp_delegated_assert( is_array( $downgraded ) && ! $downgraded['capabilities']['edit_posts'], 'Role downgrade did not immediately restrict MCP' );
mcp_delegated_assert( ! DelegatedPermissions::can_edit_post( array( 'post_id' => $editor_draft ) ), 'Subscriber retained draft edit privilege' );

$blocked = array(
	DiviAbilities::get_layout( array( 'post_id' => $admin_draft ) ),
	DiviAbilities::save_layout( array( 'post_id' => $admin_draft, 'layout' => array() ) ),
	DiviAbilities::update_module( array( 'post_id' => $admin_draft, 'path' => '0', 'attributes' => array() ) ),
	NativeModuleAbilities::insert_native_module( array( 'post_id' => $admin_draft ) ),
	CleanBreakAbilities::document_get( array( 'post_id' => $admin_draft ) ),
	CleanBreakAbilities::document_validate( array( 'post_id' => $admin_draft ) ),
	CleanBreakAbilities::document_mutate( array( 'post_id' => $admin_draft ) ),
	RuntimeBridgeAbilities::native_validate( array( 'post_id' => $admin_draft ) ),
	RuntimeBridgeAbilities::native_mutate( array( 'post_id' => $admin_draft ) ),
	RuntimeBridgeAbilities::screenshot( array( 'post_id' => $admin_draft ) ),
	RuntimeBridgeAbilities::render( array( 'post_id' => $admin_draft ) ),
	DiviAbilities::list_modules(),
);
foreach ( $blocked as $result ) {
	mcp_delegated_assert( is_array( $result ) && false === ( $result['success'] ?? true ) && 'forbidden' === ( $result['error_code'] ?? '' ), 'An MCP callback leaked data or wrote after user downgrade' );
}
mcp_delegated_assert( $original_draft_content === (string) get_post_field( 'post_content', $admin_draft ), 'Unauthorized callback changed admin draft' );
$denied_ability = wp_get_ability( 'divi5-woocommerce-mcp/divi-get-layout' )->execute( array( 'post_id' => $admin_draft ) );
mcp_delegated_assert( is_wp_error( $denied_ability ) || ( is_array( $denied_ability ) && false === ( $denied_ability['success'] ?? true ) ), 'WordPress Ability bypassed delegated post permission' );

// Same WordPress site, independent authenticated user. Shop manager can view
// WooCommerce product catalog but cannot update plugins or WordPress Core.
$shop_manager_id = mcp_delegated_user( 'mcp-delegated-ci-shop-manager', 'shop_manager' );
wp_set_current_user( $shop_manager_id );
$shop = $profile_ability->execute();
mcp_delegated_assert( is_array( $shop ) && $shop_manager_id === $shop['user_id'], 'Shop manager identity mismatch' );
mcp_delegated_assert( $shop['capabilities']['manage_woocommerce'] && ! $shop['capabilities']['update_plugins'], 'Shop manager privilege separation failed' );
mcp_delegated_assert( WooAbilities::can_read_products(), 'Shop manager cannot read authorized product catalog' );
$shop_catalog = wp_get_ability( 'divi5-woocommerce-mcp/woocommerce-list-products' )->execute( array( 'limit' => 1 ) );
mcp_delegated_assert( is_array( $shop_catalog ) && true === ( $shop_catalog['success'] ?? false ), 'Shop manager cannot invoke the catalog Ability' );
mcp_delegated_assert( ! WordPressAbilities::can_update_self(), 'Shop manager unexpectedly received plugin updater rights' );

wp_set_current_user( $original_user_id );
mcp_delegated_assert( DelegatedPermissions::can( 'update_plugins' ), 'Admin context not restored after delegated checks' );
echo 'PASS delegated WordPress MCP: admin, editor, subscriber after live downgrade, shop manager, direct callback and WordPress Ability authorization' . PHP_EOL;
