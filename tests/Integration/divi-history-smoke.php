<?php
/**
 * Full Divi page snapshot/revert integration on disposable WordPress only.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Divi\PageHistory;
use CodeLearner\Divi5WooCommerceMCP\Divi\PageHistoryAbilities;

function mcp_divi_history_assert( bool $okay, string $message ): void {
	if ( ! $okay ) {
		throw new RuntimeException( $message );
	}
}

$actor = get_current_user_id();
mcp_divi_history_assert( $actor > 0 && current_user_can( 'edit_pages' ), 'Admin required for history smoke' );
mcp_divi_history_assert( post_type_exists( PageHistory::POST_TYPE ), 'Hidden Divi history snapshot post type not registered' );
$original = '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"Original hero"}}}} /-->';
$second   = '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"New hero"}}}} /-->';
$third    = '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"Mobile first"}}}} /-->';

$post_id = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'draft',
		'post_title'   => 'Full snapshot Divi fixture',
		'post_content' => wp_slash( $original ),
	),
	true
);
mcp_divi_history_assert( is_int( $post_id ) && $post_id > 0, 'Cannot create Divi test page' );
$actions = \CodeLearner\Divi5WooCommerceMCP\Admin\DiviHistoryAdmin::row_actions( array(), get_post( $post_id ) );
mcp_divi_history_assert( isset( $actions['mcp_divi_versions'] ) && false !== strpos( $actions['mcp_divi_versions'], 'post_id=' . $post_id ), 'Page-list Divi version history link missing' );
$initial_list = PageHistory::listing( $post_id, 50 );
$initial = array_values( array_filter( $initial_list, static function ( array $i ): bool {
	return 0 === strpos( $i['id'], 'snap:' );
} ) );
mcp_divi_history_assert( 1 === count( $initial ), 'Initial full-page snapshot missing' );
$root_ref = $initial[0]['id'];
$root = PageHistory::snapshot( $post_id, $root_ref );
mcp_divi_history_assert( is_array( $root ) && $root['fields']['post_content'] === $original, 'Original exact native Divi content not stored' );

$editor_id = wp_create_user( 'history-ci-editor-' . $post_id, 'ci-editor-test', 'editor-' . $post_id . '@example.invalid' );
mcp_divi_history_assert( is_int( $editor_id ), 'Cannot create second authorized editor' );
$editor = get_user_by( 'id', $editor_id );
$editor->set_role( 'editor' );
foreach ( array( $second, $third ) as $index => $content ) {
	if ( 1 === $index ) {
		wp_set_current_user( $editor_id );
	}

	$updated = wp_update_post(
		array(
			'ID'           => $post_id,
			'post_title'   => 'Full snapshot edit ' . ( $index + 2 ),
			'post_content' => wp_slash( $content ),
		),
		true
	);
	mcp_divi_history_assert( ! is_wp_error( $updated ), 'Cannot edit Divi test page' );
}
wp_set_current_user( $actor );
$history = PageHistory::listing( $post_id, 50 );
$snapshots = array_values( array_filter( $history, static function ( array $i ): bool {
	return 0 === strpos( $i['id'], 'snap:' );
} ) );
mcp_divi_history_assert( count( $snapshots ) >= 3, 'Every successful edit must have a complete snapshot' );
mcp_divi_history_assert( count( array_unique( array_column( $snapshots, 'id' ) ) ) === count( $snapshots ), 'Snapshot IDs must be unique' );
$head_before = $snapshots[0]['id'];
$last = PageHistory::snapshot( $post_id, $head_before );
mcp_divi_history_assert( null !== $last && $last['fields']['post_content'] === $third, 'Newest commit does not contain entire third page' );
mcp_divi_history_assert( (int) $last['author_id'] === $editor_id, 'Second editor full snapshot missing from shared linear history' );
mcp_divi_history_assert( $root['fields']['post_content'] === $original, 'Original snapshot overwritten by later edits' );

$pagination_first = PageHistory::listing_page( $post_id, 2 );
mcp_divi_history_assert( count( $pagination_first['versions'] ) === 2, 'History cursor did not cap page length' );
mcp_divi_history_assert( true === $pagination_first['has_more'] && $pagination_first['next_before_id'] > 0, 'History should expose an older-page cursor' );
$pagination_second = PageHistory::listing_page( $post_id, 2, (int) $pagination_first['next_before_id'] );
mcp_divi_history_assert( count( $pagination_second['versions'] ) > 0, 'Older history page is not accessible' );
$first_ids = array_column( $pagination_first['versions'], 'id' );
$second_ids = array_column( $pagination_second['versions'], 'id' );
mcp_divi_history_assert( count( array_intersect( $first_ids, $second_ids ) ) === 0, 'History cursor repeated a previous version' );
$all_page_ids = array_merge( $first_ids, $second_ids );
mcp_divi_history_assert( count( array_unique( $all_page_ids ) ) === count( $all_page_ids ), 'History pages contain duplicate global commit identifiers' );


$registered = wp_get_ability( 'divi5-woocommerce-mcp/divi-history-list' );
mcp_divi_history_assert( null !== $registered, 'History MCP list Ability not registered' );
$list = PageHistoryAbilities::listing( array( 'post_id' => $post_id, 'limit' => 50 ) );
mcp_divi_history_assert( true === ( $list['success'] ?? false ), 'Authorized MCP history list failed' );
$mcp_page_one = PageHistoryAbilities::listing( array( 'post_id' => $post_id, 'limit' => 2 ) );
mcp_divi_history_assert( true === ( $mcp_page_one['has_more'] ?? false ), 'MCP version API did not expose a history page cursor' );
$mcp_page_two = PageHistoryAbilities::listing(
	array(
		'post_id' => $post_id,
		'limit' => 2,
		'before_id' => $mcp_page_one['next_before_id'],
	)
);
mcp_divi_history_assert( true === ( $mcp_page_two['success'] ?? false ), 'MCP version API cannot retrieve older snapshots' );
mcp_divi_history_assert( $mcp_page_one['versions'][0]['id'] !== $mcp_page_two['versions'][0]['id'], 'MCP cursor returned duplicate versions' );

$diff = PageHistoryAbilities::diff( array( 'post_id' => $post_id, 'revision_ref' => $root_ref ) );
mcp_divi_history_assert( true === ( $diff['success'] ?? false ) && true === $diff['content_changed'], 'Historical full-page diff failed' );
$preview = PageHistoryAbilities::preview( array( 'post_id' => $post_id, 'revision_ref' => $root_ref ) );
mcp_divi_history_assert( true === ( $preview['success'] ?? false ) && false !== strpos( $preview['preview_url'], 'mcp_divi_history_ref' ), 'Authenticated preview URL not generated' );
mcp_divi_history_assert( false !== strpos( $preview['preview_url'], 'mcp_divi_history_exp' ), 'Time-bounded historical preview expiration missing' );
mcp_divi_history_assert( false !== strpos( $preview['preview_url'], 'mcp_divi_history_nonce' ), 'User-session historical preview nonce missing' );

// Agent-visible historic pixels come from the SAVED native content, never
// a URL in the visitor browser and never a silent Chromium screenshot.
$history_ids_before_image = array_column( PageHistory::listing_page( $post_id, 50 )['versions'], 'id' );
$historical_image = PageHistoryAbilities::image_preview(
	array(
		'post_id'      => $post_id,
		'revision_ref' => $root_ref,
		'width'        => 390,
		'height'       => 800,
	)
);
$php_image_capability = \CodeLearner\Divi5WooCommerceMCP\Divi\PhpCssRenderer::capability();
if ( true === $php_image_capability['available'] ) {
	mcp_divi_history_assert( true === ( $historical_image['success'] ?? false ), 'Authorized historical PHP/GD image generation failed: ' . ( $historical_image['error_code'] ?? 'unknown' ) );
	mcp_divi_history_assert( true === $historical_image['agent_pixels_available'], 'Agent historical PNG availability missing' );
	mcp_divi_history_assert( false === $historical_image['is_browser_screenshot'], 'Historical PHP CSS approximation falsely claimed browser fidelity' );
	mcp_divi_history_assert( 'css_subset_only' === $historical_image['visual_fidelity'], 'Historical PNG fidelity label incorrect' );
	mcp_divi_history_assert( $root['hash'] === $historical_image['snapshot_fields_sha256'], 'Historical PNG must carry the selected full-content checksum' );
	mcp_divi_history_assert( 'saved_native_divi_snapshot' === $historical_image['image_source'], 'Historical PNG content provenance missing' );
	mcp_divi_history_assert( 'base64' === $historical_image['encoding'], 'Historical PNG is not JSON-safe for MCP' );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode only bounded PNG returned by our own test renderer.
	$decoded_historical_png = base64_decode( $historical_image['image_base64'], true );
	mcp_divi_history_assert( is_string( $decoded_historical_png ) && "\x89PNG\r\n\x1a\n" === substr( $decoded_historical_png, 0, 8 ), 'Historical CSS image is not a real PNG' );
	$current_image = \CodeLearner\Divi5WooCommerceMCP\Divi\PhpCssRenderer::render_mcp( $post_id, 390, 800 );
	mcp_divi_history_assert( true === ( $current_image['success'] ?? false ), 'Comparison current-page PNG did not render' );
	mcp_divi_history_assert( $historical_image['image_base64'] !== $current_image['image_base64'], 'Historical image accidentally rendered current live content' );
} else {
	mcp_divi_history_assert( false === ( $historical_image['success'] ?? true ), 'Missing PHP dependencies unexpectedly produced historic image' );
	mcp_divi_history_assert( $historical_image['error_code'] === $php_image_capability['error_code'], 'Historical image did not report the missing local dependency' );
}
// A separate pinned on-host Go engine can render the SAME historical
// snapshot when native process execution is available. PHP remains the
// default, and neither CSS subset claims browser screenshot fidelity.
$go_capability = \CodeLearner\Divi5WooCommerceMCP\Divi\GoCssRenderer::capability();
$historic_go_image = PageHistoryAbilities::image_preview(
	array(
		'post_id'      => $post_id,
		'revision_ref' => $root_ref,
		'engine'       => 'go',
		'width'        => 390,
		'height'       => 800,
	)
);
if ( true === $go_capability['available'] ) {
	mcp_divi_history_assert( true === ( $historic_go_image['success'] ?? false ), 'Go historical PNG generation failed: ' . ( $historic_go_image['error_code'] ?? 'unknown' ) );
	mcp_divi_history_assert( true === $historic_go_image['agent_pixels_available'], 'Go historical PNG was not delivered to agent' );
	mcp_divi_history_assert( 'go' === $historic_go_image['image_engine'], 'Go historic image engine choice was lost' );
	mcp_divi_history_assert( 'bundled-go-webengine' === $historic_go_image['render_method'], 'Go historical renderer provenance was lost' );
	mcp_divi_history_assert( $root['hash'] === $historic_go_image['snapshot_fields_sha256'], 'Go historic image snapshot SHA mismatch' );
	mcp_divi_history_assert( 'css_subset_only' === $historic_go_image['visual_fidelity'] && false === $historic_go_image['is_browser_screenshot'], 'Go historical image falsely claimed Chromium fidelity' );
	mcp_divi_history_assert( true === $historic_go_image['requires_native_process'], 'Go historical render must declare native process requirement' );
	mcp_divi_history_assert( 'base64' === $historic_go_image['encoding'], 'Go historical render is not JSON-safe' );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Inspect bounded internal PNG bytes only.
	$historical_go_png = base64_decode( $historic_go_image['image_base64'], true );
	mcp_divi_history_assert( is_string( $historical_go_png ) && "\x89PNG\r\n\x1a\n" === substr( $historical_go_png, 0, 8 ), 'Go historical image has invalid PNG magic' );
	$current_go_image = \CodeLearner\Divi5WooCommerceMCP\Divi\GoCssRenderer::render_mcp( $post_id, 390, 800 );
	mcp_divi_history_assert( true === ( $current_go_image['success'] ?? false ), 'Go current-page comparison image failed' );
	mcp_divi_history_assert( $current_go_image['image_base64'] !== $historic_go_image['image_base64'], 'Go rendered live page instead of historical saved content' );
} else {
	mcp_divi_history_assert( false === ( $historic_go_image['success'] ?? true ), 'Go historical render succeeded without pinned engine capability' );
	mcp_divi_history_assert( $go_capability['error_code'] === ( $historic_go_image['error_code'] ?? '' ), 'Unavailable Go engine did not report its actual error code' );
}
$invalid_engine = PageHistoryAbilities::image_preview( array( 'post_id' => $post_id, 'revision_ref' => $root_ref, 'engine' => 'browser' ) );
mcp_divi_history_assert( 'unsupported_history_image_engine' === ( $invalid_engine['error_code'] ?? '' ), 'Unapproved historical render engine was accepted' );
mcp_divi_history_assert( get_post( $post_id )->post_content === $third, 'Historical PNG modified live Divi page' );
mcp_divi_history_assert( $history_ids_before_image === array_column( PageHistory::listing_page( $post_id, 50 )['versions'], 'id' ), 'Read-only historical PNG generated a new history commit' );
$missing_image = PageHistoryAbilities::image_preview( array( 'post_id' => $post_id, 'revision_ref' => 'snap:99999999' ) );
mcp_divi_history_assert( 'snapshot_not_found' === ( $missing_image['error_code'] ?? '' ), 'Unknown historic image revision did not fail closed' );

// A real snapshot belonging to a *different* editable page must never
// produce pixels when combined with the requested page identity.
$foreign_post_id = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'draft',
		'post_title'   => 'Foreign historical raster fixture',
		'post_content' => wp_slash( $second ),
	),
	true
);
mcp_divi_history_assert( is_int( $foreign_post_id ) && $foreign_post_id > 0, 'Cannot create foreign history test page' );
$foreign_versions = PageHistory::listing( $foreign_post_id, 10 );
$foreign_ref = '';
foreach ( $foreign_versions as $candidate ) {
	if ( 0 === strpos( $candidate['id'], 'snap:' ) ) {
		$foreign_ref = $candidate['id'];
		break;
	}
}
mcp_divi_history_assert( '' !== $foreign_ref, 'Missing foreign page snapshot for page-bound image test' );
$cross_post_image = PageHistoryAbilities::image_preview( array( 'post_id' => $post_id, 'revision_ref' => $foreign_ref ) );
mcp_divi_history_assert( 'snapshot_not_found' === ( $cross_post_image['error_code'] ?? '' ), 'Historical image leaked the other page snapshot' );
wp_delete_post( $foreign_post_id, true );



$historical_query = array();
parse_str( (string) wp_parse_url( $preview['preview_url'], PHP_URL_QUERY ), $historical_query );
$previous_get = $_GET;
$previous_main = $GLOBALS['wp_the_query'] ?? null;
$previous_query = $GLOBALS['wp_query'] ?? null;
$previous_post = $GLOBALS['post'] ?? null;
$_GET = array_merge( $previous_get, $historical_query );
$history_query = new WP_Query();
$history_query->in_the_loop = true;
$GLOBALS['wp_the_query'] = $history_query;
$GLOBALS['wp_query'] = $history_query;
$GLOBALS['post'] = get_post( $post_id );
try {
	$live_page = get_post( $post_id );
	$preview_pages = PageHistory::preview_posts( array( $live_page ), $history_query );
	mcp_divi_history_assert( 1 === count( $preview_pages ) && $preview_pages[0]->post_content === $original, 'Historical frontend main-query post did not show selected original content' );
	mcp_divi_history_assert( $live_page->post_content === $third, 'Historical preview must not modify the live database page' );
	$rendered = PageHistory::preview_content( $third );
	mcp_divi_history_assert( $rendered === $original, 'Historical frontend the_content fallback must produce exact saved native Divi markup' );
	$_GET['mcp_divi_history_exp'] = (string) ( time() - 1 );
	mcp_divi_history_assert( array() === PageHistory::preview_posts( array( $live_page ), $history_query ), 'Expired frontend preview was accepted' );
	mcp_divi_history_assert( PageHistory::preview_content( $third ) === $third, 'Expired frontend preview altered the live content output' );
	$_GET = array_merge( $previous_get, $historical_query );
	$unrelated_page = clone $live_page;
	$unrelated_page->ID = $post_id + 100000;
	$unrelated = PageHistory::preview_content( $third );
	mcp_divi_history_assert( $unrelated === $original, 'Frontend preview query unexpectedly changed before unrelated-post check' );
	$GLOBALS['post'] = $unrelated_page;
	mcp_divi_history_assert( PageHistory::preview_content( $third ) === $third, 'Historical preview altered unrelated main-query post content' );
} finally {
	$_GET = $previous_get;
	$GLOBALS['wp_the_query'] = $previous_main;
	$GLOBALS['wp_query'] = $previous_query;
	$GLOBALS['post'] = $previous_post;
}


// Once a page was Divi, both removal of all modules and subsequent
// ordinary-content edits must still create full, linear snapshots.
$plain_a = 'Removed every Divi module; full page is now plain content A';
$plain_b = 'Another complete plain page edit, still without any Divi blocks';
foreach ( array( $plain_a, $plain_b ) as $plain_content ) {
	$plain_result = wp_update_post(
		array(
			'ID' => $post_id,
			'post_content' => wp_slash( $plain_content ),
		),
		true
	);
	mcp_divi_history_assert( ! is_wp_error( $plain_result ), 'Could not save plain content after removing Divi modules' );
}
$plain_versions = array_values( array_filter(
	PageHistory::listing( $post_id, 50 ),
	static function ( array $entry ): bool {
		return 0 === strpos( $entry['id'], 'snap:' );
	}
) );
mcp_divi_history_assert( count( $plain_versions ) >= 5, 'Full page history stopped after removing Divi blocks' );
$plain_head = PageHistory::snapshot( $post_id, $plain_versions[0]['id'] );
mcp_divi_history_assert( null !== $plain_head && $plain_head['fields']['post_content'] === $plain_b, 'Post-Divi plain-content snapshot missing full page state' );

$token = (string) PageHistory::current_token( $post_id );
$fingerprint = (string) PageHistory::current_fingerprint( $post_id );
$stale = PageHistoryAbilities::restore(
	array(
		'post_id' => $post_id,
		'revision_ref' => $root_ref,
		'expected_document_token' => str_repeat( '0', 64 ),
		'expected_fields_sha' => $fingerprint,
	)
);
mcp_divi_history_assert( 'stale_document_token' === ( $stale['error_code'] ?? '' ), 'Stale content token accepted for restore' );
$wrong_revision = PageHistoryAbilities::restore(
	array(
		'post_id' => $post_id,
		'revision_ref' => 'snap:99999999',
		'expected_document_token' => $token,
		'expected_fields_sha' => $fingerprint,
	)
);
mcp_divi_history_assert( 'snapshot_not_found' === ( $wrong_revision['error_code'] ?? '' ), 'Unknown snapshot restored' );

$restore = PageHistoryAbilities::restore(
	array(
		'post_id' => $post_id,
		'revision_ref' => $root_ref,
		'expected_document_token' => $token,
		'expected_fields_sha' => $fingerprint,
	)
);
mcp_divi_history_assert( true === ( $restore['success'] ?? false ), 'Full page restore failed' );
mcp_divi_history_assert( get_post( $post_id )->post_content === $original, 'Restore did not restore full native Divi content' );
mcp_divi_history_assert( get_post( $post_id )->post_title === 'Full snapshot Divi fixture', 'Restore did not restore original title' );
mcp_divi_history_assert( $restore['new_commit'] !== $root_ref && $restore['new_commit'] !== $head_before, 'Restore must create a NEW commit ID' );

$after = PageHistory::listing( $post_id, 50 );
$after_refs = array_column( $after, 'id' );
mcp_divi_history_assert( in_array( $root_ref, $after_refs, true ), 'Restore erased old snapshot' );
mcp_divi_history_assert( in_array( $head_before, $after_refs, true ), 'Restore erased previous active snapshot' );
mcp_divi_history_assert( in_array( $restore['new_commit'], $after_refs, true ), 'New revert commit not in page history' );
$copy_again = PageHistoryAbilities::restore(
	array(
		'post_id' => $post_id,
		'revision_ref' => $root_ref,
		'expected_document_token' => (string) PageHistory::current_token( $post_id ),
		'expected_fields_sha' => (string) PageHistory::current_fingerprint( $post_id ),
	)
);
mcp_divi_history_assert( true === ( $copy_again['success'] ?? false ), 'Restoring identical content must still create a copy commit' );
mcp_divi_history_assert( $copy_again['new_commit'] !== $restore['new_commit'], 'Repeated restore reused a previous commit rather than copying the full snapshot' );


$subscriber_id = wp_create_user( 'history-ci-subscriber-' . $post_id, 'ci-secret-only', 'history-' . $post_id . '@example.invalid' );
mcp_divi_history_assert( is_int( $subscriber_id ), 'Cannot create temporary subscriber' );
$user = get_user_by( 'id', $subscriber_id );
$user->set_role( 'subscriber' );
wp_set_current_user( $subscriber_id );
$denied = PageHistoryAbilities::listing( array( 'post_id' => $post_id ) );
mcp_divi_history_assert( false === ( $denied['success'] ?? true ), 'Subscriber read private Divi history' );
$subscriber_actions = \CodeLearner\Divi5WooCommerceMCP\Admin\DiviHistoryAdmin::row_actions( array(), get_post( $post_id ) );
mcp_divi_history_assert( ! isset( $subscriber_actions['mcp_divi_versions'] ), 'Subscriber saw private Divi page history link' );
$denied_restore = PageHistoryAbilities::restore(
	array(
		'post_id' => $post_id,
		'revision_ref' => $root_ref,
		'expected_document_token' => (string) PageHistory::current_token( $post_id ),
		'expected_fields_sha' => (string) PageHistory::current_fingerprint( $post_id ),
	)
);
mcp_divi_history_assert( false === ( $denied_restore['success'] ?? true ), 'Subscriber restored private Divi page' );
$subscriber_go_image = PageHistoryAbilities::image_preview( array( 'post_id' => $post_id, 'revision_ref' => $root_ref, 'engine' => 'go' ) );
mcp_divi_history_assert( false === ( $subscriber_go_image['success'] ?? true ), 'Subscriber obtained Go historical image bytes' );
$subscriber_image = PageHistoryAbilities::image_preview( array( 'post_id' => $post_id, 'revision_ref' => $root_ref ) );
mcp_divi_history_assert( false === ( $subscriber_image['success'] ?? true ), 'Subscriber obtained private historical image bytes' );
wp_set_current_user( $actor );
mcp_divi_history_assert( get_post( $post_id )->post_content === $original, 'Denied restore modified page' );

// A storage filter can corrupt a newly written private snapshot. Such a
// failed readback must not leave an unreadable latest commit behind or block
// a later full save with matching content.
$journal_before = array_values( array_filter(
	PageHistory::listing( $post_id, 50 ),
	static function ( array $entry ): bool {
		return 0 === strpos( $entry['id'], 'snap:' );
	}
) );
$damage_snapshot = static function ( array $data, array $postarr ): array {
	if ( PageHistory::POST_TYPE === ( $data['post_type'] ?? '' ) ) {
		$data['post_content'] = '%%%invalid-base64%%%';
	}
	return $data;
};
add_filter( 'wp_insert_post_data', $damage_snapshot, 10, 2 );
try {
	$failed_snapshot = PageHistory::record( get_post( $post_id ), 'ci-corrupt', 'Simulated damaged write', true, true );
} finally {
	remove_filter( 'wp_insert_post_data', $damage_snapshot, 10 );
}
mcp_divi_history_assert( null === $failed_snapshot, 'Corrupted snapshot was accepted as a commit' );
$journal_after = array_values( array_filter(
	PageHistory::listing( $post_id, 50 ),
	static function ( array $entry ): bool {
		return 0 === strpos( $entry['id'], 'snap:' );
	}
) );
mcp_divi_history_assert(
	array_column( $journal_before, 'id' ) === array_column( $journal_after, 'id' ),
	'Unreadable snapshot was left in the page history after failed readback'
);

// Removing the owning page must remove its raw, full-content history too,
// not leave unrecoverable private content orphaned inside WordPress.
$before_delete_refs = array_values( array_filter(
	PageHistory::listing( $post_id, 50 ),
	static function ( array $entry ): bool {
		return 0 === strpos( $entry['id'], 'snap:' );
	}
) );
mcp_divi_history_assert( count( $before_delete_refs ) >= 4, 'Missing snapshot fixture for deletion retention test' );
$deleted = wp_delete_post( $post_id, true );
mcp_divi_history_assert( $deleted instanceof WP_Post, 'Permanent fixture page deletion failed' );
foreach ( $before_delete_refs as $entry ) {
	$save_id = (int) substr( $entry['id'], 5 );
	mcp_divi_history_assert( null === get_post( $save_id ), 'Deleted page left a full-content snapshot behind' );
}



// Exercise a snapshot count greater than the single-request deletion budget
// without constructing thousands of large private full-page payloads.
// Simulate a host where WP-Cron cannot schedule the follow-up, and verify
// administrator requests resume deletion from the durable per-page option.
$large_parent = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'draft',
		'post_title'   => 'Resumable snapshot cleanup fixture',
		'post_content' => wp_slash( $original ),
	),
	true
);
$unrelated_parent = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'draft',
		'post_title'   => 'Unrelated snapshot cleanup control',
		'post_content' => wp_slash( $original ),
	),
	true
);
mcp_divi_history_assert( is_int( $large_parent ) && $large_parent > 0, 'Cannot create large-history deletion fixture' );
mcp_divi_history_assert( is_int( $unrelated_parent ) && $unrelated_parent > 0, 'Cannot create unrelated deletion control' );
$unrelated_history = PageHistory::listing( $unrelated_parent, 5 );
$unrelated_root_id = (int) substr( $unrelated_history[0]['id'], 5 );
for ( $i = 0; $i < 215; ++$i ) {
	$fixture = wp_insert_post(
		array(
			'post_type'    => PageHistory::POST_TYPE,
			'post_status'  => 'publish',
			'post_parent'  => $large_parent,
			'post_title'   => 'Bounded snapshot deletion test',
			'post_content' => 'empty-cleanup-fixture-' . $i,
		),
		true
	);
	mcp_divi_history_assert( is_int( $fixture ) && $fixture > 0, 'Cannot create small cleanup-only snapshot' );
}
$remaining_ids = static function ( int $parent_id ): array {
	return get_posts(
		array(
			'post_type'              => PageHistory::POST_TYPE,
			'post_status'            => 'any',
			'post_parent'            => $parent_id,
			'posts_per_page'         => 400,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'suppress_filters'       => true,
		)
	);
};
$block_schedule = static function ( $pre, $event ) {
	if ( is_object( $event ) && 'mcp_divi_history_cleanup' === $event->hook ) {
		return false;
	}
	return $pre;
};
add_filter( 'pre_schedule_event', $block_schedule, 10, 2 );
try {
	$parent_delete_result = wp_delete_post( $large_parent, true );
} finally {
	remove_filter( 'pre_schedule_event', $block_schedule, 10 );
}
mcp_divi_history_assert( $parent_delete_result instanceof WP_Post, 'Large-history parent deletion failed' );
$after_delete_ids = $remaining_ids( $large_parent );
mcp_divi_history_assert( count( $after_delete_ids ) >= 100 && count( $after_delete_ids ) <= 120, 'Single-request cleanup was not bounded to 100 snapshot posts' );
$pending_flag = 'mcp_divi_history_cleanup_' . $large_parent;
mcp_divi_history_assert( '1' === get_option( $pending_flag ), 'No persistent cleanup flag after bounded deletion' );
mcp_divi_history_assert( false === wp_next_scheduled( 'mcp_divi_history_cleanup', array( $large_parent ) ), 'Simulated disabled WP-Cron unexpectedly scheduled a job' );
mcp_divi_history_assert( get_post( $unrelated_root_id ) instanceof WP_Post, 'Large-history deletion affected an unrelated page' );
mcp_divi_history_assert( current_user_can( 'manage_options' ), 'Administrator required to validate missed-cron recovery' );
PageHistory::cleanup_admin();
$after_first_resume = $remaining_ids( $large_parent );
mcp_divi_history_assert( count( $after_first_resume ) < count( $after_delete_ids ) && count( $after_first_resume ) > 0, 'Administrator fallback did not resume exactly one bounded cleanup batch' );
PageHistory::cleanup_admin();
mcp_divi_history_assert( array() === $remaining_ids( $large_parent ), 'Second administrator recovery did not finish stale snapshots' );
mcp_divi_history_assert( false === get_option( $pending_flag, false ), 'Completed cleanup left its persistent recovery marker' );
PageHistory::cleanup_scheduled( $large_parent );
PageHistory::cleanup_admin();
mcp_divi_history_assert( array() === $remaining_ids( $large_parent ), 'Cleanup retry was not idempotent' );
mcp_divi_history_assert( get_post( $unrelated_root_id ) instanceof WP_Post, 'Resumable cleanup removed a different page snapshot' );

// A delayed cleanup for an owner that still exists is stale and must never
// delete that owner's full-content snapshots.
$stale_flag = 'mcp_divi_history_cleanup_' . $unrelated_parent;
add_option( $stale_flag, '1', '', false );
PageHistory::cleanup_scheduled( $unrelated_parent );
mcp_divi_history_assert( false === get_option( $stale_flag, false ), 'Stale cleanup marker was not cleared' );
mcp_divi_history_assert( get_post( $unrelated_root_id ) instanceof WP_Post, 'Stale delayed cleanup deleted a live page snapshot' );
wp_delete_post( $unrelated_parent, true );
mcp_divi_history_assert( null === get_post( $unrelated_root_id ), 'Normal unrelated page removal leaked a snapshot' );

// A storage-level deletion failure must leave a durable recovery marker.
// This exercises the normal WordPress pre_delete_post short-circuit rather
// than assuming that each wp_delete_post() call succeeds.
$failed_parent = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'draft',
		'post_title'   => 'Failed snapshot deletion retry fixture',
		'post_content' => wp_slash( $original ),
	),
	true
);
mcp_divi_history_assert( is_int( $failed_parent ) && $failed_parent > 0, 'Cannot create failed-delete parent' );
$failed_refs = PageHistory::listing( $failed_parent, 5 );
mcp_divi_history_assert( ! empty( $failed_refs ) && 0 === strpos( $failed_refs[0]['id'], 'snap:' ), 'Cannot create failed-delete snapshot' );
$blocked_snapshot_id = (int) substr( $failed_refs[0]['id'], 5 );
$fail_snapshot_deletion = static function ( $check, $post ) use ( $blocked_snapshot_id ) {
	if ( $post instanceof WP_Post && $blocked_snapshot_id === (int) $post->ID ) {
		return false;
	}
	return $check;
};
add_filter( 'pre_delete_post', $fail_snapshot_deletion, 10, 2 );
try {
	$failed_parent_deleted = wp_delete_post( $failed_parent, true );
} finally {
	remove_filter( 'pre_delete_post', $fail_snapshot_deletion, 10 );
}
mcp_divi_history_assert( $failed_parent_deleted instanceof WP_Post, 'Parent deletion failed during snapshot fault injection' );
mcp_divi_history_assert( get_post( $blocked_snapshot_id ) instanceof WP_Post, 'Injected snapshot deletion failure was not preserved' );
$retry_flag = 'mcp_divi_history_cleanup_' . $failed_parent;
mcp_divi_history_assert( '1' === get_option( $retry_flag ), 'Failed snapshot deletion did not persist a recovery marker' );

// A malformed earlier marker must not permanently starve this real pending
// cleanup when WP-Cron is disabled. The admin path must advance through
// entries rather than repeatedly selecting the same first option.
$malformed_flag = 'mcp_divi_history_cleanup_0';
add_option( $malformed_flag, '1', '', false );
for ( $attempt = 0; $attempt < 3; $attempt++ ) {
	PageHistory::cleanup_admin();
}
mcp_divi_history_assert( null === get_post( $blocked_snapshot_id ), 'An earlier malformed cleanup marker starved a valid deleted page' );
mcp_divi_history_assert( false === get_option( $retry_flag, false ), 'Fair admin cleanup left the real pending marker' );
delete_option( $malformed_flag );

// A subsequent cron retry remains safe after administrator recovery.
PageHistory::cleanup_scheduled( $failed_parent );
mcp_divi_history_assert( null === get_post( $blocked_snapshot_id ), 'Retry did not remove the previously blocked snapshot' );
mcp_divi_history_assert( false === get_option( $retry_flag, false ), 'Retry left a stale failed-delete recovery marker' );
PageHistory::cleanup_scheduled( $failed_parent );
mcp_divi_history_assert( null === get_post( $blocked_snapshot_id ), 'Repeated retry resurrected a deleted snapshot' );

echo 'PASS resumable Divi history: bounded delete, missed-cron admin recovery, no cross-page deletes, idempotent completion' . PHP_EOL;

echo 'PASS Divi history: full copy per commit, linear timeline, authorized frontend preview, stale checks, revert as new commit, no subscriber access' . PHP_EOL;
