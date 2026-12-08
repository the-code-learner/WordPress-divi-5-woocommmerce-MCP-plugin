<?php
/**
 * Managed MCP public-image transfer against disposable WordPress/Divi CI.
 * Never targets a connected site and cleans up created media fixtures.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Filesystem\ManagedUpload;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

function mcp_upload_assert( bool $okay, string $message ): void {
	if ( ! $okay ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_upload_assert( $admin_id > 0 && current_user_can( 'manage_options' ) && current_user_can( 'upload_files' ), 'CI upload needs WordPress administrator with upload_files' );

$id = SiteIdentity::id();
mcp_upload_assert( strlen( $id ) === 64, 'Site fingerprint is unavailable' );
$in = array( 'expected_site_id' => $id );

$start_ability  = wp_get_ability( 'divi5-woocommerce-mcp/fs-upload-start' );
$chunk_ability  = wp_get_ability( 'divi5-woocommerce-mcp/fs-upload-chunk' );
$commit_ability = wp_get_ability( 'divi5-woocommerce-mcp/fs-upload-commit' );
$abort_ability  = wp_get_ability( 'divi5-woocommerce-mcp/fs-upload-abort' );
mcp_upload_assert( $start_ability && $chunk_ability && $commit_ability && $abort_ability, 'New media upload Abilities were not registered' );

update_option( Settings::OPTION_FILESYSTEM_UPLOADS, false );
mcp_upload_assert( ! ManagedUpload::can_upload( $in ), 'Media upload must be disabled until explicit administrator opt-in' );
$denied = ManagedUpload::start( array_merge( $in, array( 'filename' => 'ci.png', 'total_bytes' => 1, 'expected_sha256' => str_repeat( '0', 64 ) ) ) );
mcp_upload_assert( 'forbidden_or_site_mismatch' === ( $denied['error_code'] ?? '' ), 'Disabled direct upload was allowed' );
update_option( Settings::OPTION_FILESYSTEM_UPLOADS, true );
mcp_upload_assert( ManagedUpload::can_upload( $in ), 'Administrator upload opt-in failed' );

$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL/nwAAAABJRU5ErkJggg==', true );
mcp_upload_assert( is_string( $png ) && strlen( $png ) > 30, 'Embedded disposable PNG fixture is invalid' );
$filename = 'mcp-ci-' . substr( bin2hex( random_bytes( 8 ) ), 0, 16 ) . '.png';
$begin = $start_ability->execute(
	array_merge(
		$in,
		array(
			'filename'        => $filename,
			'total_bytes'     => strlen( $png ),
			'expected_sha256' => hash( 'sha256', $png ),
		)
	)
);
mcp_upload_assert( true === ( $begin['success'] ?? false ), 'Cannot initiate managed upload: ' . (string) ( $begin['error_code'] ?? '' ) );
mcp_upload_assert( 0 === $begin['next_offset'] && 65536 === $begin['max_chunk_bytes'], 'Upload limits or cursor mismatched' );

$upload_id = $begin['upload_id'];
$wrong_site = ManagedUpload::append(
	array(
		'expected_site_id' => str_repeat( '0', 64 ),
		'upload_id'        => $upload_id,
		'offset'           => 0,
		'data_base64'      => base64_encode( substr( $png, 0, 10 ) ),
		'chunk_sha256'     => hash( 'sha256', substr( $png, 0, 10 ) ),
	)
);
mcp_upload_assert( 'forbidden_or_site_mismatch' === ( $wrong_site['error_code'] ?? '' ), 'Wrong-site chunk was accepted' );

$half  = 27;
$first = substr( $png, 0, $half );
$second = substr( $png, $half );
$base_input = array_merge( $in, array( 'upload_id' => $upload_id ) );
$invalid_checksum = ManagedUpload::append(
	array_merge(
		$base_input,
		array(
			'offset'       => 0,
			'data_base64'  => base64_encode( $first ),
			'chunk_sha256' => str_repeat( '0', 64 ),
		)
	)
);
mcp_upload_assert( 'invalid_chunk_integrity' === ( $invalid_checksum['error_code'] ?? '' ), 'Wrong chunk checksum accepted' );

$one = $chunk_ability->execute(
	array_merge(
		$base_input,
		array(
			'offset'       => 0,
			'data_base64'  => base64_encode( $first ),
			'chunk_sha256' => hash( 'sha256', $first ),
		)
	)
);
mcp_upload_assert( true === ( $one['success'] ?? false ) && $half === $one['next_offset'], 'First chunk failed' );
$replay = ManagedUpload::append(
	array_merge(
		$base_input,
		array(
			'offset'       => 0,
			'data_base64'  => base64_encode( $first ),
			'chunk_sha256' => hash( 'sha256', $first ),
		)
	)
);
mcp_upload_assert( 'upload_offset_mismatch' === ( $replay['error_code'] ?? '' ), 'Old chunk replay was accepted' );

$incomplete = ManagedUpload::commit( $base_input );
mcp_upload_assert( 'upload_incomplete' === ( $incomplete['error_code'] ?? '' ), 'Incomplete image was finalized' );

$user = get_user_by( 'login', 'mcp-media-ci-subscriber' );
if ( ! $user ) {
	$new_id = wp_create_user( 'mcp-media-ci-subscriber', 'ephemeral-ci-only', 'mcp-media-ci@example.invalid' );
	mcp_upload_assert( ! is_wp_error( $new_id ), 'Could not create disposable media subscriber' );
	$user = get_user_by( 'id', (int) $new_id );
}
mcp_upload_assert( $user instanceof WP_User, 'Missing subscriber identity' );
$user->set_role( 'subscriber' );
wp_set_current_user( (int) $user->ID );
mcp_upload_assert( ! ManagedUpload::can_upload( $in ), 'Subscriber has upload permission' );
$wrong_user = ManagedUpload::commit( $base_input );
mcp_upload_assert( 'forbidden_or_site_mismatch' === ( $wrong_user['error_code'] ?? '' ), 'Subscriber could finish other user upload' );
wp_set_current_user( $admin_id );

$two = $chunk_ability->execute(
	array_merge(
		$base_input,
		array(
			'offset'       => $half,
			'data_base64'  => base64_encode( $second ),
			'chunk_sha256' => hash( 'sha256', $second ),
		)
	)
);
mcp_upload_assert( true === ( $two['success'] ?? false ) && $two['ready_to_commit'], 'Second chunk failed' );
$commit = $commit_ability->execute( $base_input );
mcp_upload_assert( true === ( $commit['success'] ?? false ), 'Image commit failed: ' . (string) ( $commit['error_code'] ?? '' ) );
mcp_upload_assert( 'image/png' === $commit['mime'] && 'mcp-bridge-managed/' . $filename === $commit['path'], 'Unexpected media destination or MIME' );
mcp_upload_assert( false === $commit['overwritten'] && hash( 'sha256', $png ) === $commit['sha256'], 'Committed image integrity mismatch' );

$root = wp_get_upload_dir();
$dest = $root['basedir'] . '/' . $commit['path'];
mcp_upload_assert( is_file( $dest ) && file_get_contents( $dest ) === $png, 'Committed media differs from input data' );

$again = ManagedUpload::commit( $base_input );
mcp_upload_assert( false === ( $again['success'] ?? true ), 'Consumed session could commit twice' );
$clobber = ManagedUpload::start(
	array_merge(
		$in,
		array(
			'filename'        => $filename,
			'total_bytes'     => strlen( $png ),
			'expected_sha256' => hash( 'sha256', $png ),
		)
	)
);
mcp_upload_assert( 'destination_exists' === ( $clobber['error_code'] ?? '' ), 'Existing media destination could be overwritten' );

$bad_name = ManagedUpload::start(
	array_merge(
		$in,
		array(
			'filename'        => 'payload.php',
			'total_bytes'     => 15,
			'expected_sha256' => str_repeat( 'f', 64 ),
		)
	)
);
mcp_upload_assert( 'invalid_upload_preflight' === ( $bad_name['error_code'] ?? '' ), 'PHP upload name was permitted' );

$cancel = $start_ability->execute(
	array_merge(
		$in,
		array(
			'filename'        => 'mcp-cancel-' . substr( bin2hex( random_bytes( 8 ) ), 0, 16 ) . '.jpg',
			'total_bytes'     => 99,
			'expected_sha256' => str_repeat( 'a', 64 ),
		)
	)
);
mcp_upload_assert( true === ( $cancel['success'] ?? false ), 'Could not start abort fixture' );
$cancel_id = array_merge( $in, array( 'upload_id' => $cancel['upload_id'] ) );
$aborted = $abort_ability->execute( $cancel_id );
mcp_upload_assert( true === ( $aborted['success'] ?? false ), 'Cannot abort staged transfer' );
mcp_upload_assert( false === ( ManagedUpload::commit( $cancel_id )['success'] ?? true ), 'Aborted upload was committed' );

wp_delete_file( $dest );
update_option( Settings::OPTION_FILESYSTEM_UPLOADS, false );

echo 'PASS M1 opt-in image uploads: Base64 chunks, checksums, exact offsets, identity, roles, no overwrite, abort and PNG commit' . PHP_EOL;
