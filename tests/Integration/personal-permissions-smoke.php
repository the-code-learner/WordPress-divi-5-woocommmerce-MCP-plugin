<?php
/**
 * Verify dashboard permission ceiling on disposable WordPress accounts.
 *
 * Executed only by WordPress CLI in isolated GitHub Actions. This test
 * never modifies any real connected user's WordPress role or site.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\PermissionPolicy;
use CodeLearner\Divi5WooCommerceMCP\Version;
use CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities;

function mcp_personal_assert( bool $okay, string $message ): void {
	if ( ! $okay ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_personal_assert( $admin_id > 0 && current_user_can( 'manage_options' ) && current_user_can( 'update_plugins' ), 'CI must authenticate as real WordPress admin' );
mcp_personal_assert( 'beta' === Version::release_type() && null !== Version::beta_number(), 'Expected versioned beta under test' );

$initial_profile = DelegatedPermissions::profile();
mcp_personal_assert( 'inherit' === ( $initial_profile['permission_mode'] ?? '' ), 'Existing users should inherit real WP rights by default' );
mcp_personal_assert( true === ( $initial_profile['capabilities']['update_plugins'] ?? false ), 'Admin must initially inherit update_plugins' );

$draft = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'draft',
		'post_title'  => 'CI disposable personal MCP permissions',
		'post_author' => $admin_id,
	),
	true
);
mcp_personal_assert( is_int( $draft ) && $draft > 0, 'Unable to create disposable admin page' );

$other_user = get_user_by( 'login', 'mcp-personal-ci-other' );
if ( ! $other_user ) {
	$other_id = wp_create_user( 'mcp-personal-ci-other', 'ci-disposable-only', 'mcp-personal-ci-other@example.invalid' );
	mcp_personal_assert( ! is_wp_error( $other_id ), 'Missing disposable comparison user' );
	$other_user = get_user_by( 'id', (int) $other_id );
}
mcp_personal_assert( $other_user instanceof WP_User, 'Missing other user fixture' );
$other_id = (int) $other_user->ID;
$foreign = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'draft',
		'post_title'  => 'CI other user draft',
		'post_author' => (int) $other_id,
	),
	true
);
mcp_personal_assert( is_int( $foreign ) && $foreign > 0, 'Missing foreign page fixture' );

$restricted = PermissionPolicy::save_current( 'restricted', array( 'read', 'edit_pages', 'edit_posts', 'update_plugins-made-up' ) );
mcp_personal_assert( $restricted, 'Failed to save a restricted policy' );
mcp_personal_assert( current_user_can( 'update_plugins' ), 'Personal policy incorrectly modified WordPress role' );
mcp_personal_assert( ! DelegatedPermissions::can( 'update_plugins' ), 'Personal policy did not restrict update_plugins' );
mcp_personal_assert( ! Abilities::can_update_self(), 'MCP self updater bypassed the personal deny list' );
mcp_personal_assert( DelegatedPermissions::can( 'edit_post', $draft ), 'Personal allowed own page edit did not map edit_pages' );
mcp_personal_assert( ! DelegatedPermissions::can( 'edit_post', $foreign ), 'Excluded edit_others_pages did not constrain a foreign post' );
mcp_personal_assert( ! DelegatedPermissions::can( 'manage_woocommerce' ), 'Restricted WooCommerce access remained enabled' );

$profile = DelegatedPermissions::profile();
mcp_personal_assert( 'restricted' === $profile['permission_mode'], 'MCP access profile did not describe active policy' );
mcp_personal_assert( false === $profile['capabilities']['update_plugins'] && true === $profile['wordpress_capabilities']['update_plugins'], 'MCP profile did not distinguish original WP rights from delegated rights' );

$blocked = Abilities::update_self( array( 'expected_version' => '99.0.0' ) );
mcp_personal_assert( 'forbidden' === ( $blocked['error_code'] ?? '' ), 'Direct self-update callback bypassed user restriction' );

// Even if submitted, a capability not possessed by the user at save time
// must not grant an extra WordPress capability.
$editor = get_user_by( 'login', 'mcp-personal-ci-editor' );
if ( ! $editor ) {
	$editor_id = wp_create_user( 'mcp-personal-ci-editor', 'ci-disposable-only', 'mcp-personal-ci-editor@example.invalid' );
	mcp_personal_assert( ! is_wp_error( $editor_id ), 'Missing CI editor' );
	$editor = get_user_by( 'id', (int) $editor_id );
}
$editor_id = (int) $editor->ID;
mcp_personal_assert( $editor instanceof WP_User, 'Missing newly created editor account' );
$editor->set_role( 'editor' );
wp_set_current_user( (int) $editor_id );
mcp_personal_assert( ! current_user_can( 'update_plugins' ), 'Editor unexpectedly has WordPress updater privilege' );
mcp_personal_assert(
	PermissionPolicy::save_current( 'restricted', array( 'read', 'edit_posts', 'edit_pages', 'update_plugins' ) ),
	'Editor cannot save self-managed restriction'
);
$stored = PermissionPolicy::current();
mcp_personal_assert( ! in_array( 'update_plugins', $stored['allowed'], true ), 'User managed to store a WordPress capability they never had' );
mcp_personal_assert( ! DelegatedPermissions::can( 'update_plugins' ), 'Restricted editor gained plugin update rights' );

// Separate WP users must not overwrite each other's policy or grant data.
wp_set_current_user( $admin_id );
mcp_personal_assert( ! DelegatedPermissions::can( 'update_plugins' ), 'Another account changed admin permission policy' );
mcp_personal_assert( PermissionPolicy::save_current( 'inherit', array() ), 'Could not restore inherited policy' );
mcp_personal_assert( PermissionPolicy::save_current( 'inherit', array() ), 'Unchanged policy should save successfully' );
mcp_personal_assert( DelegatedPermissions::can( 'update_plugins' ), 'Inherited mode did not restore existing WordPress update right' );

// True installed version, beta sequence, and future release channel are
// independent, both in the admin HTML and the MCP get-status response.
$meta = Abilities::get_status();
mcp_personal_assert( Version::NUMBER === $meta['plugin_version'], 'MCP status misreported installed beta' );
mcp_personal_assert( 'beta' === $meta['installed_release_type'] && Version::beta_number() === $meta['installed_beta_number'], 'MCP status did not identify specific beta number' );
mcp_personal_assert( Settings::get_release_channel() === $meta['selected_update_channel'], 'Future update channel was confused with installed version' );

ob_start();
Settings::render_installed_version();
$markup = (string) ob_get_clean();
mcp_personal_assert( false !== strpos( $markup, Version::NUMBER ) && false !== strpos( $markup, 'Beta ' . Version::beta_number() ), 'WordPress dashboard did not display exact beta build' );

// The integration fixtures only exist on ephemeral CI WordPress; clean
// current user metadata and the disposable draft afterwards.
delete_user_meta( $admin_id, PermissionPolicy::USER_META_KEY );
wp_delete_post( $draft, true );
wp_delete_post( $foreign, true );

echo 'PASS beta dashboard permission ceiling: exact installed prerelease, self-service restrictions, mapped object caps, role separation, no privilege escalation' . PHP_EOL;
