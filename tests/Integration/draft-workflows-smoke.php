<?php
/**
 * Draft-only WordPress MCP smoke using disposable post/page fixtures.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\WordPress\DraftAbilities;

function mcp_draft_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_draft_assert( $admin_id > 0 && current_user_can( 'edit_pages' ) && current_user_can( 'edit_posts' ), 'Draft smoke requires WP administrator' );
$site_id = SiteIdentity::id();
mcp_draft_assert( strlen( $site_id ) === 64, 'Site fingerprint unavailable' );

$create = wp_get_ability( 'divi5-woocommerce-mcp/wp-create-draft' );
$read   = wp_get_ability( 'divi5-woocommerce-mcp/wp-read-draft' );
$update = wp_get_ability( 'divi5-woocommerce-mcp/wp-update-draft' );
$list   = wp_get_ability( 'divi5-woocommerce-mcp/wp-list-drafts' );

mcp_draft_assert( $create && $read && $update && $list, 'M3 draft Abilities missing' );

foreach ( array( 'post', 'page' ) as $type ) {
	$input = array(
		'expected_site_id' => $site_id,
		'post_type'        => $type,
		'title'            => 'MCP temporary draft ' . uniqid( '', false ),
		'content'          => 'Safe unpublished draft fixture.',
	);

	$draft = $create->execute( $input );
	mcp_draft_assert( is_array( $draft ) && true === ( $draft['success'] ?? false ), 'Cannot create disposable draft of type ' . $type );
	mcp_draft_assert( 'draft' === $draft['post_status'] && $type === $draft['post_type'], 'MCP draft create unexpectedly published or changed type' );
	mcp_draft_assert( (int) get_post( $draft['post_id'] )->post_author === $admin_id, 'Draft owner was not the WP user' );

	$found = $read->execute( array( 'expected_site_id' => $site_id, 'post_id' => $draft['post_id'] ) );
	mcp_draft_assert( is_array( $found ) && $found['etag'] === $draft['etag'], 'Draft read token mismatch' );
	mcp_draft_assert( $found['content'] === $input['content'], 'Draft content not preserved' );

	$updated = $update->execute(
		array(
			'expected_site_id' => $site_id,
			'post_id'          => $draft['post_id'],
			'expected_etag'    => $found['etag'],
			'title'            => 'MCP revised ' . $type,
			'content'          => 'Revised draft content with an optimistic preflight token.',
		)
	);
	mcp_draft_assert( is_array( $updated ) && true === ( $updated['success'] ?? false ), 'Draft update failed' );
	mcp_draft_assert( $updated['etag'] !== $found['etag'] && 'draft' === $updated['post_status'], 'Draft update did not advance token or kept wrong state' );

	$stale = DraftAbilities::update_draft(
		array(
			'expected_site_id' => $site_id,
			'post_id'          => $draft['post_id'],
			'expected_etag'    => $found['etag'],
			'title'            => 'Stale destructive replacement',
			'content'          => 'Should not overwrite the latest content.',
		)
	);
	mcp_draft_assert( 'invalid_content_or_conflict' === ( $stale['error_code'] ?? '' ), 'Stale draft token was allowed' );

	$listed = $list->execute( array( 'expected_site_id' => $site_id, 'post_type' => $type, 'limit' => 50 ) );
	mcp_draft_assert( is_array( $listed ) && true === ( $listed['success'] ?? false ), 'Draft list failed' );
	mcp_draft_assert( in_array( $draft['post_id'], array_column( $listed['items'], 'post_id' ), true ), 'New draft absent from list' );

	$wrong_site = DraftAbilities::read_draft( array( 'expected_site_id' => str_repeat( '0', 64 ), 'post_id' => $draft['post_id'] ) );
	mcp_draft_assert( 'forbidden_or_site_mismatch' === ( $wrong_site['error_code'] ?? '' ), 'Cross-site draft read permitted' );

	$subscriber = get_user_by( 'login', 'mcp-draft-ci-subscriber' );
	if ( ! $subscriber ) {
		$new_id = wp_create_user( 'mcp-draft-ci-subscriber', 'ephemeral-ci-only', 'mcp-draft-ci@example.invalid' );
		mcp_draft_assert( ! is_wp_error( $new_id ), 'Could not create disposable subscriber' );
		$subscriber = get_user_by( 'id', (int) $new_id );
	}
	mcp_draft_assert( $subscriber instanceof WP_User, 'Missing subscriber identity' );
	$subscriber->set_role( 'subscriber' );
	wp_set_current_user( (int) $subscriber->ID );

	mcp_draft_assert( ! DraftAbilities::can_read( array( 'expected_site_id' => $site_id, 'post_id' => $draft['post_id'] ) ), 'Subscriber unexpectedly has draft access' );
	mcp_draft_assert( 'forbidden_or_site_mismatch' === DraftAbilities::create_draft( $input )['error_code'], 'Subscriber created a draft through direct callback' );
	mcp_draft_assert( 'forbidden_or_site_mismatch' === DraftAbilities::update_draft( array_merge( $input, array( 'post_id' => $draft['post_id'], 'expected_etag' => $updated['etag'] ) ) )['error_code'], 'Subscriber updated another draft' );

	wp_set_current_user( $admin_id );
	mcp_draft_assert( 'draft' === get_post_status( $draft['post_id'] ), 'Subscriber/failed writes changed draft publication state' );
}

$published_id = wp_insert_post(
	array(
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => 'Disposable published exclusion fixture',
		'post_content' => 'This is not a draft.',
	),
	true
);
mcp_draft_assert( ! is_wp_error( $published_id ), 'Could not create exclusion fixture' );
$blocked_published = DraftAbilities::read_draft( array( 'expected_site_id' => $site_id, 'post_id' => (int) $published_id ) );
mcp_draft_assert( false === ( $blocked_published['success'] ?? true ), 'Published post entered draft-only API' );

$bad_limit = DraftAbilities::list_drafts( array( 'expected_site_id' => $site_id, 'post_type' => 'post', 'limit' => 500 ) );
mcp_draft_assert( 'invalid_pagination' === ( $bad_limit['error_code'] ?? '' ), 'Unbounded draft listing was accepted' );

$bad_type = DraftAbilities::create_draft( array( 'expected_site_id' => $site_id, 'post_type' => 'shop_order', 'title' => 'Unauthorized', 'content' => 'No orders' ) );
mcp_draft_assert( 'forbidden_or_site_mismatch' === ( $bad_type['error_code'] ?? '' ), 'Custom WooCommerce type was accepted' );

echo 'PASS M3 draft-only WordPress MCP: post/page create/read/replace, stale token, list, published/other type exclusion, subscriber/site denial' . PHP_EOL;
