<?php
/**
 * Validate version consistency across release metadata.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/src/Version.php';

use CodeLearner\Divi5WooCommerceMCP\Version;

$root        = dirname( __DIR__ );
$plugin_file = file_get_contents( $root . '/divi-5-woocommerce-mcp.php' );
$readme      = file_get_contents( $root . '/readme.txt' );

if ( false === $plugin_file || false === $readme ) {
	fwrite( STDERR, "Unable to read release metadata files.\n" );
	exit( 1 );
}

if ( ! preg_match( '/^ \* Version:\s*([^\s]+)$/m', $plugin_file, $plugin_match ) ) {
	fwrite( STDERR, "Plugin header Version was not found.\n" );
	exit( 1 );
}

if ( ! preg_match( '/^Stable tag:\s*([^\s]+)$/m', $readme, $readme_match ) ) {
	fwrite( STDERR, "readme.txt Stable tag was not found.\n" );
	exit( 1 );
}

$versions = array(
	'Version::NUMBER' => Version::NUMBER,
	'plugin header'   => $plugin_match[1],
	'readme stable'   => $readme_match[1],
);

foreach ( $versions as $label => $version ) {
	if ( Version::NUMBER !== $version ) {
		fwrite( STDERR, sprintf( "%s version mismatch: expected %s, got %s.\n", $label, Version::NUMBER, $version ) );
		exit( 1 );
	}
}


/**
 * Do not ship a beta or stable ZIP without both developer and WordPress-visible
 * release notes for this *exact* version. The metadata/header check alone is
 * insufficient: the WordPress changelog modal reads readme.txt.
 *
 * Requiring real bullet points prevents an empty heading or TBD placeholder
 * from satisfying the gate. TAG_VERSION is checked separately below.
 */
$changelog = file_get_contents( $root . '/CHANGELOG.md' );
if ( false === $changelog ) {
	fwrite( STDERR, "Unable to read CHANGELOG.md.\n" );
	exit( 1 );
}

$escaped_version = preg_quote( Version::NUMBER, '/' );
$release_sections = array(
	'CHANGELOG.md' => array(
		'text'    => $changelog,
		'pattern' => '/^## \[' . $escaped_version . '\] - \d{4}-\d{2}-\d{2}\R(.*?)(?=^## \[|\z)/ms',
	),
	'readme.txt Changelog' => array(
		'text'    => (string) strstr( $readme, '== Changelog ==' ),
		'pattern' => '/^= ' . $escaped_version . ' =\R(.*?)(?=^= [^=\r\n]+ =|\z)/ms',
	),
);

foreach ( $release_sections as $source => $section ) {
	if ( ! preg_match( $section['pattern'], $section['text'], $matches ) ) {
		fwrite( STDERR, sprintf( "%s is missing the current version %s release entry.\n", $source, Version::NUMBER ) );
		exit( 1 );
	}
	$notes = $matches[1];
	$bullet_count = preg_match_all( '/^\s*(?:\*|-)\s+.{20,}$/m', $notes );
	if ( false === $bullet_count || $bullet_count < 2 || preg_match( '/\b(?:TBD|TODO|PLACEHOLDER)\b/i', $notes ) ) {
		fwrite( STDERR, sprintf( "%s needs at least two substantive non-placeholder change bullets for %s.\n", $source, Version::NUMBER ) );
		exit( 1 );
	}
}

$tag_version = getenv( 'TAG_VERSION' );

if ( false !== $tag_version && '' !== $tag_version && Version::NUMBER !== $tag_version ) {
	fwrite( STDERR, sprintf( "Git tag version mismatch: expected %s, got %s.\n", Version::NUMBER, $tag_version ) );
	exit( 1 );
}

fwrite( STDOUT, sprintf( "Version metadata is consistent at %s.\n", Version::NUMBER ) );
