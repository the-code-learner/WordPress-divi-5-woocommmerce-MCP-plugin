<?php
/**
 * Protected filesystem MCP abilities acceptance in disposable WP-CLI.
 * All files and users exist only inside the GitHub Actions test environment.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Filesystem\Abilities as FileAbilities;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

function mcp_fs_assert( bool $ok, string $message ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_fs_assert( $admin_id > 0 && current_user_can( 'manage_options' ), 'Filesystem smoke must start as WP admin' );

$site = SiteIdentity::describe();
$id   = $site['site_id'];
mcp_fs_assert( is_string( $id ) && 64 === strlen( $id ), 'Site ID is unavailable' );

update_option( Settings::OPTION_FILESYSTEM_READS, false );
$disabled = FileAbilities::can_read_files( array( 'expected_site_id' => $id ) );
mcp_fs_assert( ! $disabled, 'Filesystem must be disabled until administrator enables it' );
update_option( Settings::OPTION_FILESYSTEM_READS, true );

$registered = wp_get_ability( 'divi5-woocommerce-mcp/fs-capabilities' );
mcp_fs_assert( null !== $registered, 'Filesystem capabilities Ability is missing' );
$uploads = wp_get_upload_dir();
$sample  = "MCP disposable file read acceptance\nsecond line\n";
$written = wp_upload_bits( 'mcp-ci-safe-text.txt', null, $sample );
mcp_fs_assert( is_array( $written ) && empty( $written['error'] ) && isset( $written['file'] ), 'Failed to create disposable uploads text file: ' . (string) ( $written['error'] ?? 'unknown error' ) );

$cap = $registered->execute();
mcp_fs_assert( is_array( $cap ) && true === ( $cap['root_available'] ?? false ), 'Local uploads root not available after disposable fixture upload' );
mcp_fs_assert( true === ( $cap['feature_enabled'] ?? false ) && true === ( $cap['read_allowed'] ?? false ) && false === ( $cap['write_allowed'] ?? true ), 'Filesystem scope must remain admin read-only and opt-in' );

$rel = substr( (string) $written['file'], strlen( (string) $uploads['basedir'] ) + 1 );
$in  = array( 'expected_site_id' => $id, 'path' => $rel );
mcp_fs_assert( true === FileAbilities::can_read_files( $in ), 'Admin file read with exact site ID was denied' );

$stat = wp_get_ability( 'divi5-woocommerce-mcp/fs-stat' )->execute( $in );
mcp_fs_assert( is_array( $stat ) && true === ( $stat['success'] ?? false ), 'MCP fs-stat failed' );
mcp_fs_assert( $stat['sha256'] === hash( 'sha256', $sample ), 'MCP fs-stat checksum mismatch' );

$read = wp_get_ability( 'divi5-woocommerce-mcp/fs-read-text' )->execute( $in );
mcp_fs_assert( is_array( $read ) && true === ( $read['success'] ?? false ) && $read['text'] === $sample, 'MCP fs-read-text body mismatch' );

$list = wp_get_ability( 'divi5-woocommerce-mcp/fs-list' )->execute(
	array( 'expected_site_id' => $id, 'path' => '.' === dirname( $rel ) ? '' : dirname( $rel ), 'limit' => 50 )
);
mcp_fs_assert( is_array( $list ) && true === ( $list['success'] ?? false ), 'MCP fs-list failed' );
$listed = array_column( $list['entries'], 'path' );
mcp_fs_assert( in_array( $rel, $listed, true ), 'MCP fs-list omitted disposable safe text file' );

$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL/nwAAAABJRU5ErkJggg==', true );
mcp_fs_assert( is_string( $png ) && '' !== $png, 'Invalid embedded test image' );
$media = wp_upload_bits( 'mcp-ci-safe-pixel.png', null, $png );
mcp_fs_assert( is_array( $media ) && empty( $media['error'] ) && isset( $media['file'] ), 'Failed to create disposable media fixture' );
$media_rel = substr( (string) $media['file'], strlen( (string) $uploads['basedir'] ) + 1 );

$chunk = wp_get_ability( 'divi5-woocommerce-mcp/fs-read-chunk' )->execute(
	array( 'expected_site_id' => $id, 'path' => $media_rel, 'length' => 1000 )
);
mcp_fs_assert( is_array( $chunk ) && true === ( $chunk['success'] ?? false ), 'MCP fs-read-chunk failed' );
mcp_fs_assert( base64_decode( $chunk['data_base64'], true ) === $png, 'MCP Base64 content mismatch' );
mcp_fs_assert( $chunk['file_sha256'] === hash( 'sha256', $png ), 'MCP binary full-file checksum mismatch' );

$wrong = FileAbilities::read_text(
	array( 'expected_site_id' => str_repeat( '0', 64 ), 'path' => $rel )
);
mcp_fs_assert( 'forbidden_or_site_mismatch' === ( $wrong['error_code'] ?? '' ), 'Wrong site ID was not rejected by direct callback' );

$traversal = FileAbilities::read_text(
	array( 'expected_site_id' => $id, 'path' => '../wp-config.php' )
);
mcp_fs_assert( false === ( $traversal['success'] ?? true ), 'Traversal read was permitted' );

$user = get_user_by( 'login', 'mcp-fs-ci-subscriber' );
if ( ! $user ) {
	$subscriber = wp_create_user( 'mcp-fs-ci-subscriber', 'ephemeral-ci-only', 'mcp-fs-ci@example.invalid' );
	mcp_fs_assert( ! is_wp_error( $subscriber ), 'Could not create disposable subscriber' );
	$user = get_user_by( 'id', (int) $subscriber );
}
mcp_fs_assert( $user instanceof \WP_User, 'Disposable subscriber identity unavailable' );
$user->set_role( 'subscriber' );
wp_set_current_user( (int) $user->ID );
mcp_fs_assert( ! FileAbilities::can_read_files( $in ), 'Subscriber must not list uploaded files' );
$denied = FileAbilities::read_text( $in );
mcp_fs_assert( 'forbidden_or_site_mismatch' === ( $denied['error_code'] ?? '' ), 'Direct read bypassed subscriber privilege check' );
wp_set_current_user( $admin_id );

wp_delete_file( (string) $written['file'] );
wp_delete_file( (string) $media['file'] );
echo 'PASS protected filesystem MCP: site match, listing, SHA256, UTF-8, Base64 and role/path denial' . PHP_EOL;
