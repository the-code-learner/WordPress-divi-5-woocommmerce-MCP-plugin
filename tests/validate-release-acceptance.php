<?php
/**
 * Fail closed when publishing a release lacking Hostinger acceptance evidence.
 *
 * Run only during a tagged or verified release publication job, after the
 * acceptance of a candidate ZIP on the live Hostinger test installation.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/src/Version.php';

use CodeLearner\Divi5WooCommerceMCP\Version;

$expected = Version::NUMBER;
$path     = dirname( __DIR__ ) . '/docs/release-acceptance/' . $expected . '.json';

if ( ! is_file( $path ) || ! is_readable( $path ) ) {
	fwrite( STDERR, "Hostinger acceptance evidence is missing for {$expected}: {$path}\n" );
	exit( 1 );
}

$report = json_decode( (string) file_get_contents( $path ), true );
if ( ! is_array( $report ) ) {
	fwrite( STDERR, "Invalid JSON Hostinger acceptance report.\n" );
	exit( 1 );
}

if ( ( $report['version'] ?? null ) !== $expected || ( $report['installed_version'] ?? null ) !== $expected ) {
	fwrite( STDERR, "Hostinger acceptance report version does not match the candidate.\n" );
	exit( 1 );
}

$host = 'mediumturquoise-starling-563163.hostingersite.com';
if ( ( $report['site_host'] ?? null ) !== $host ) {
	fwrite( STDERR, "Hostinger acceptance report does not identify the connected test installation.\n" );
	exit( 1 );
}

$tested_at = (string) ( $report['tested_at'] ?? '' );
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|\+00:00)$/D', $tested_at ) ) {
	fwrite( STDERR, "Hostinger acceptance report requires a UTC test timestamp.\n" );
	exit( 1 );
}

$checks = $report['checks'] ?? null;
$required = array(
	'plugin_upgrade',
	'plugin_active_and_mcp',
	'divi_draft_authoring',
	'divi_draft_render',
	'woocommerce_draft_product',
	'woocommerce_cart_draft',
	'woocommerce_checkout_draft',
	'screenshot_desktop_png',
	'screenshot_mobile_png',
	'changelog_wordpress',
);
if ( ! is_array( $checks ) ) {
	fwrite( STDERR, "Hostinger acceptance report is missing checks.\n" );
	exit( 1 );
}
foreach ( $required as $check ) {
	if ( ( $checks[ $check ] ?? null ) !== 'passed' ) {
		fwrite( STDERR, "Hostinger acceptance check '{$check}' has not passed for {$expected}.\n" );
		exit( 1 );
	}
}

$theme = $checks['theme_builder'] ?? null;
if ( 'passed' !== $theme && 'not_supported' !== $theme ) {
	fwrite( STDERR, "Theme Builder requires an explicit pass or not_supported status.\n" );
	exit( 1 );
}
if ( 'not_supported' === $theme && empty( $report['theme_builder_limitation'] ) ) {
	fwrite( STDERR, "An unsupported Theme Builder API must be documented.\n" );
	exit( 1 );
}


/**
 * A release must have a reproducible random Awwwards brief, a native module
 * tree audit, and a reviewed attempt to match the real design. Generic smoke
 * copy and code-based visual reproductions are not acceptance evidence.
 */
$pool_path = dirname( __DIR__ ) . '/docs/awwwards-qa-reference-pool.json';
$pool      = json_decode( (string) file_get_contents( $pool_path ), true );
$sources   = isset( $pool['sources'] ) && is_array( $pool['sources'] ) ? $pool['sources'] : array();
$challenge = $report['awwwards_native_recreation'] ?? null;

if ( ! is_array( $challenge ) || count( $sources ) < 3 ) {
	fwrite( STDERR, "Awwwards native-only recreation evidence or reference pool is missing.\n" );
	exit( 1 );
}

$nonce = $challenge['selection_nonce'] ?? '';
if ( ! is_string( $nonce ) || 1 !== preg_match( '/^[a-f0-9]{32}$/D', $nonce ) ||
	( $challenge['selection_method'] ?? null ) !== 'random_bytes_sha256_index' ) {
	fwrite( STDERR, "Awwwards reference must come from the cryptographic random selector.\n" );
	exit( 1 );
}
$expected_index = hexdec( substr( hash( 'sha256', $nonce ), 0, 8 ) ) % count( $sources );
if ( ( $challenge['selection_index'] ?? null ) !== $expected_index
	|| ( $challenge['pool_version'] ?? null ) !== ( $pool['pool_version'] ?? null )
	|| ( $challenge['awwwards_url'] ?? null ) !== ( $sources[ $expected_index ]['awwwards_url'] ?? null )
	|| ( $challenge['reference_name'] ?? null ) !== ( $sources[ $expected_index ]['name'] ?? null ) ) {
	fwrite( STDERR, "Awwwards reference does not match the saved random selection and verified pool.\n" );
	exit( 1 );
}

$allowed_modules = array(
	'divi/placeholder', 'divi/section', 'divi/row', 'divi/column', 'divi/column-inner',
	'divi/text', 'divi/heading', 'divi/button', 'divi/image', 'divi/divider',
	'divi/gallery', 'divi/blurb', 'divi/cta', 'divi/icon', 'divi/video',
	'divi/slider', 'divi/slide', 'divi/tabs', 'divi/tab', 'divi/accordion', 'divi/accordion-item',
);
$used_modules = $challenge['native_modules'] ?? null;
if ( ! is_array( $used_modules ) || count( $used_modules ) < 4 ||
	! in_array( 'divi/section', $used_modules, true ) ||
	! in_array( 'divi/row', $used_modules, true ) ||
	! in_array( 'divi/column', $used_modules, true ) ) {
	fwrite( STDERR, "Awwwards recreation needs a real, inventoried native Divi 5 layout.\n" );
	exit( 1 );
}
foreach ( $used_modules as $module ) {
	if ( ! is_string( $module ) || ! in_array( $module, $allowed_modules, true ) ) {
		fwrite( STDERR, "Awwwards recreation includes a forbidden, unknown or non-native module.\n" );
		exit( 1 );
	}
}

foreach ( array( 'code_module_used', 'custom_html_used', 'custom_css_used', 'custom_js_used', 'layout_shortcodes_used', 'text_module_markup_used' ) as $flag ) {
	if ( ! array_key_exists( $flag, $challenge ) || false !== $challenge[ $flag ] ) {
		fwrite( STDERR, "Awwwards native-only constraint not verified: {$flag}.\n" );
		exit( 1 );
	}
}

if ( ( $challenge['draft_status_verified'] ?? null ) !== true
	|| ( $challenge['reference_visual_inspected'] ?? null ) !== true
	|| ( $challenge['desktop_visual_compared'] ?? null ) !== true
	|| ( $challenge['mobile_visual_compared'] ?? null ) !== true
	|| ! is_string( $challenge['design_comparison_notes'] ?? null )
	|| strlen( trim( $challenge['design_comparison_notes'] ) ) < 50
	|| ! is_array( $challenge['unreplicated_features'] ?? null ) ) {
	fwrite( STDERR, "Awwwards visual comparison, draft verification or honest limitation report is missing.\n" );
	exit( 1 );
}

$artifacts = $report['artifacts'] ?? array();
foreach ( array( 'divi_draft_id', 'product_draft_id', 'cart_draft_id', 'checkout_draft_id' ) as $id ) {
	if ( ! isset( $artifacts[ $id ] ) || ! is_int( $artifacts[ $id ] ) || $artifacts[ $id ] < 1 ) {
		fwrite( STDERR, "Missing draft artifact ID: {$id}.\n" );
		exit( 1 );
	}
}
foreach ( array( 'desktop', 'mobile' ) as $viewport ) {
	$image = $artifacts[ $viewport . '_screenshot' ] ?? null;
	if ( ! is_array( $image )
		|| ( $image['format'] ?? null ) !== 'png'
		|| ! isset( $image['width'], $image['height'] )
		|| ! is_int( $image['width'] ) || $image['width'] < 240
		|| ! is_int( $image['height'] ) || $image['height'] < 100
		|| empty( $image['verified_real_image'] )
	) {
		fwrite( STDERR, "Missing validated {$viewport} real image evidence.\n" );
		exit( 1 );
	}
}

fwrite( STDOUT, "Hostinger live release acceptance report for {$expected} passed schema gate.\n" );
