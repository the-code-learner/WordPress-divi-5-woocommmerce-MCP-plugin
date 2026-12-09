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
