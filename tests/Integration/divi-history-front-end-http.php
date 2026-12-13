<?php
/**
 * Prepares a real HTTP/Divi historical-preview fixture in disposable CI.
 * The logged-in cookie is written to captured job-local output, never logs.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Divi\PageHistory;

$actor = get_current_user_id();
if ( $actor < 1 || ! current_user_can( 'edit_pages' ) ) {
	throw new RuntimeException( 'Authorized editor required for HTTP preview fixture.' );
}
$old = '<!-- wp:paragraph --><p>MCP_HISTORY_CI_ORIGINAL_WORDS</p><!-- /wp:paragraph -->'
	. '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"MCP_HISTORY_CI_ORIGINAL_WORDS"}}}} /-->';
$new = '<!-- wp:paragraph --><p>MCP_HISTORY_CI_CURRENT_WORDS</p><!-- /wp:paragraph -->'
	. '<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"MCP_HISTORY_CI_CURRENT_WORDS"}}}} /-->';
$page_id = wp_insert_post(
	array(
		'post_type' => 'page',
		'post_status' => 'draft',
		'post_title' => 'MCP HTTP history preview fixture',
		'post_content' => wp_slash( $old ),
	),
	true
);
if ( ! is_int( $page_id ) || $page_id <= 0 ) {
	throw new RuntimeException( 'Could not create HTTP Divi history test fixture.' );
}
$versions = PageHistory::listing( $page_id, 10 );
$reference = '';
foreach ( $versions as $entry ) {
	if ( 0 === strpos( $entry['id'], 'snap:' ) ) {
		$reference = $entry['id'];
		break;
	}
}
if ( '' === $reference ) {
	throw new RuntimeException( 'Original full snapshot was not captured.' );
}
$updated = wp_update_post(
	array(
		'ID' => $page_id,
		'post_content' => wp_slash( $new ),
	),
	true
);
if ( is_wp_error( $updated ) ) {
	throw new RuntimeException( 'Could not update HTTP preview test fixture.' );
}
if ( get_post( $page_id )->post_content !== $new ) {
	throw new RuntimeException( 'New current page was not persisted.' );
}

// Authenticate the actual *HTTP* request rather than just setting the WP-CLI
// global user. A 15-minute session is scoped to this disposable CI site.
$expiry = time() + 900;
$token = WP_Session_Tokens::get_instance( $actor )->create( $expiry );
$auth_cookie = wp_generate_auth_cookie( $actor, $expiry, 'logged_in', $token );
if ( ! is_string( $auth_cookie ) || '' === $auth_cookie ) {
	throw new RuntimeException( 'Unable to create ephemeral CI logged-in cookie.' );
}
$_COOKIE[ LOGGED_IN_COOKIE ] = $auth_cookie;
wp_set_current_user( $actor );
$historic_url = PageHistory::preview_url( $page_id, $reference );
$current_url = get_preview_post_link( get_post( $page_id ) );
if ( ! is_string( $historic_url ) || '' === $historic_url ||
	! is_string( $current_url ) || '' === $current_url ) {
	throw new RuntimeException( 'Cannot generate authorized frontend preview URLs.' );
}
// Render the CURRENT draft through the screenshot HMAC without any cookie.
// URLs and credentials remain in a private CI file, never Actions stdout.
$signer = new ReflectionMethod( \CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotRenderer::class, 'sign_preview_url' );
$signer->setAccessible( true );
$signed_screenshot_url = $signer->invoke( null, $current_url, $page_id );
if ( ! is_string( $signed_screenshot_url ) || '' === $signed_screenshot_url ||
	false === strpos( $signed_screenshot_url, '_divi_mcp_ss_sig=' ) ) {
	throw new RuntimeException( 'Cannot generate HTTP screenshot preview fixture.' );
}
$expired_url = add_query_arg( 'mcp_divi_history_exp', (string) ( time() - 10 ), $historic_url );

$probe = array(
	'cookie_name' => LOGGED_IN_COOKIE,
	'cookie_value' => $auth_cookie,
	'historic_url' => $historic_url,
	'current_url' => $current_url,
	'signed_screenshot_url' => $signed_screenshot_url,
	'expired_url' => $expired_url,
	'old_marker' => 'MCP_HISTORY_CI_ORIGINAL_WORDS',
	'new_marker' => 'MCP_HISTORY_CI_CURRENT_WORDS',
);
$encoded = wp_json_encode( $probe, JSON_UNESCAPED_SLASHES );
if ( ! is_string( $encoded ) ) {
	throw new RuntimeException( 'Cannot serialize one-time CI history probe.' );
}
// The invoking runner must REDIRECT stdout to a private job-local file.
// Never echo or upload the resulting credential to a public Actions log.
echo 'MCP_HISTORY_PROBE:' . base64_encode( $encoded ) . PHP_EOL;
