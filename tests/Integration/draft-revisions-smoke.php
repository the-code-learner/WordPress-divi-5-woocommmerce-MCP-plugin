<?php
/**
 * WordPress native revision and recovery acceptance in disposable WP-CLI.
 * All posts and revisions are confined to the ephemeral CI WordPress site.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\WordPress\DraftAbilities;
use CodeLearner\Divi5WooCommerceMCP\WordPress\DraftRevisionAbilities;

function mcp_revision_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_revision_assert( $admin_id > 0 && current_user_can( 'edit_pages' ) && current_user_can( 'edit_posts' ), 'Revision CI requires WordPress administrator' );

$site_id = SiteIdentity::id();
mcp_revision_assert( is_string( $site_id ) && strlen( $site_id ) === 64, 'Site fingerprint unavailable' );
mcp_revision_assert( function_exists( '_wp_put_post_revision' ), 'Native WordPress revision fixture API unavailable' );

$abilities = array();
foreach ( array(
	'wp-list-draft-revisions',
	'wp-read-draft-revision',
	'wp-preview-draft-restore',
	'wp-restore-draft-revision',
) as $name ) {
	$abilities[ $name ] = wp_get_ability( 'divi5-woocommerce-mcp/' . $name );
	mcp_revision_assert( null !== $abilities[ $name ], 'Revision MCP Ability not registered: ' . $name );
}

$first_revision_id = 0;
foreach ( array( 'post', 'page' ) as $post_type ) {
	$original_title = 'CI native revision initial ' . $post_type;
	$original_body  = 'Original unpublished WordPress draft content ' . $post_type;

	$draft = DraftAbilities::create_draft(
		array(
			'expected_site_id' => $site_id,
			'post_type'        => $post_type,
			'title'            => $original_title,
			'content'          => $original_body,
		)
	);
	mcp_revision_assert( true === ( $draft['success'] ?? false ), 'Cannot create native revision fixture for ' . $post_type );

	$id = $draft['post_id'];
	// Create a deterministic native WordPress revision fixture. The
	// production MCP API never invokes this internal insertion helper.
	$revision_id = _wp_put_post_revision( $id );
	mcp_revision_assert( is_int( $revision_id ) && $revision_id > 0, 'WordPress failed to save a native original revision' );
	if ( 0 === $first_revision_id ) {
		$first_revision_id = $revision_id;
	}

	$updated = DraftAbilities::update_draft(
		array(
			'expected_site_id' => $site_id,
			'post_id'          => $id,
			'expected_etag'    => $draft['etag'],
			'title'            => 'Edited draft ' . $post_type,
			'content'          => 'New content to be replaced by an older revision.',
		)
	);
	mcp_revision_assert( true === ( $updated['success'] ?? false ), 'Cannot update revision fixture draft' );

	$target = array(
		'expected_site_id' => $site_id,
		'post_id'          => $id,
		'revision_id'      => $revision_id,
	);

	$list = $abilities['wp-list-draft-revisions']->execute(
		array(
			'expected_site_id' => $site_id,
			'post_id'          => $id,
			'limit'            => 50,
		)
	);
	mcp_revision_assert( true === ( $list['success'] ?? false ), 'Revision list failed for ' . $post_type );
	mcp_revision_assert( in_array( $revision_id, array_column( $list['items'], 'revision_id' ), true ), 'Native revision missing in MCP result' );

	$revision = $abilities['wp-read-draft-revision']->execute( $target );
	mcp_revision_assert( true === ( $revision['success'] ?? false ), 'Cannot read native revision' );
	mcp_revision_assert( $revision['title'] === $original_title && $revision['content'] === $original_body, 'Revision fixture contents mismatch' );

	$preview = $abilities['wp-preview-draft-restore']->execute( $target );
	mcp_revision_assert( true === ( $preview['success'] ?? false ), 'Read-only revision restore preview failed' );
	mcp_revision_assert( true === $preview['title_would_change'] && true === $preview['content_would_change'], 'Revision preview did not detect changes' );
	mcp_revision_assert( $preview['current_etag'] === $updated['etag'], 'Preview returned incorrect current draft ETag' );
	mcp_revision_assert( $preview['expected_revision_etag'] === $revision['etag'], 'Preview returned incorrect revision fingerprint' );

	$restore_input = array_merge(
		$target,
		array(
			'expected_etag'          => $preview['current_etag'],
			'expected_revision_etag' => $preview['expected_revision_etag'],
		)
	);

	$bad_revision_hash = DraftRevisionAbilities::restore_revision(
		array_merge( $restore_input, array( 'expected_revision_etag' => str_repeat( '0', 64 ) ) )
	);
	mcp_revision_assert( 'revision_changed_or_too_large' === ( $bad_revision_hash['error_code'] ?? '' ), 'Wrong revision hash accepted' );

	$wrong_site = DraftRevisionAbilities::preview_restore(
		array_merge( $target, array( 'expected_site_id' => str_repeat( '0', 64 ) ) )
	);
	mcp_revision_assert( false === ( $wrong_site['success'] ?? true ), 'Cross-site revision preview allowed' );

	if ( $first_revision_id !== $revision_id ) {
		$wrong_parent = DraftRevisionAbilities::read_revision(
			array_merge( $target, array( 'revision_id' => $first_revision_id ) )
		);
		mcp_revision_assert( 'forbidden_or_revision_mismatch' === ( $wrong_parent['error_code'] ?? '' ), 'Revision from another post exposed' );
	}

	$restored = $abilities['wp-restore-draft-revision']->execute( $restore_input );
	mcp_revision_assert( true === ( $restored['success'] ?? false ), 'Revision restore failed' );
	mcp_revision_assert( $restored['title'] === $original_title && $restored['content'] === $original_body, 'Revision restore did not replace title/body correctly' );
	mcp_revision_assert( 'draft' === $restored['post_status'] && $restored['restored_revision_id'] === $revision_id, 'Revision restore unexpectedly published or lost revision identity' );

	$stale = DraftRevisionAbilities::restore_revision( $restore_input );
	mcp_revision_assert( 'draft_changed_or_permission_revoked' === ( $stale['error_code'] ?? '' ), 'Stale current draft ETag reused after restore' );

	$subscriber = get_user_by( 'login', 'mcp-revision-ci-subscriber' );
	if ( ! $subscriber ) {
		$subscriber_id = wp_create_user( 'mcp-revision-ci-subscriber', 'ephemeral-ci-only', 'mcp-revision-ci@example.invalid' );
		mcp_revision_assert( ! is_wp_error( $subscriber_id ), 'Cannot create temporary revision subscriber' );
		$subscriber = get_user_by( 'id', (int) $subscriber_id );
	}
	mcp_revision_assert( $subscriber instanceof WP_User, 'Missing subscriber identity' );
	$subscriber->set_role( 'subscriber' );

	wp_set_current_user( (int) $subscriber->ID );
	mcp_revision_assert( ! DraftRevisionAbilities::can_read_revision( $target ), 'Subscriber unexpectedly has revision read permission' );
	$denied_read = DraftRevisionAbilities::read_revision( $target );
	mcp_revision_assert( false === ( $denied_read['success'] ?? true ), 'Subscriber bypassed revision read guard' );
	$denied_restore = DraftRevisionAbilities::restore_revision(
		array_merge(
			$target,
			array(
				'expected_etag'          => $restored['etag'],
				'expected_revision_etag' => $revision['etag'],
			)
		)
	);
	mcp_revision_assert( false === ( $denied_restore['success'] ?? true ), 'Subscriber bypassed restore permission' );
	wp_set_current_user( $admin_id );

	mcp_revision_assert( 'draft' === get_post_status( $id ), 'Unprivileged attempt changed publication state' );
}

$published_id = wp_insert_post(
	array(
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => 'CI published revision exclusion',
		'post_content' => 'Must not be exposed through draft revision API.',
	),
	true
);
mcp_revision_assert( ! is_wp_error( $published_id ), 'Could not create published exclusion fixture' );
$published_revision = _wp_put_post_revision( (int) $published_id );
mcp_revision_assert( is_int( $published_revision ) && $published_revision > 0, 'Published revision fixture failed' );

$published_denied = DraftRevisionAbilities::read_revision(
	array(
		'expected_site_id' => $site_id,
		'post_id'          => (int) $published_id,
		'revision_id'      => $published_revision,
	)
);
mcp_revision_assert( false === ( $published_denied['success'] ?? true ), 'Published post revisions were exposed by draft-only tool' );

$oversized_page = DraftRevisionAbilities::list_revisions(
	array(
		'expected_site_id' => $site_id,
		'post_id'          => $id,
		'limit'            => 51,
	)
);
mcp_revision_assert( 'invalid_pagination' === ( $oversized_page['error_code'] ?? '' ), 'Invalid revision page size was accepted' );

echo 'PASS M3 revisions: native snapshots, read/list/preview, draft-only restore, dual ETags, cross-site/parent/subscriber/published denial' . PHP_EOL;
