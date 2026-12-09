<?php
/**
 * Produce curated GitHub release notes from the exact-version CHANGELOG entry.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/src/Version.php';

use CodeLearner\Divi5WooCommerceMCP\Version;

$changelog = file_get_contents( dirname( __DIR__ ) . '/CHANGELOG.md' );
$escaped   = preg_quote( Version::NUMBER, '/' );
if ( ! is_string( $changelog ) ||
	! preg_match( '/^## \[' . $escaped . '\] - \d{4}-\d{2}-\d{2}\R(.*?)(?=^## \[|\z)/ms', $changelog, $matches ) ) {
	fwrite( STDERR, "Cannot extract release notes for " . Version::NUMBER . ".\n" );
	exit( 1 );
}

$notes = trim( $matches[1] );
if ( strlen( $notes ) < 80 || preg_match( '/\b(?:TBD|TODO|PLACEHOLDER)\b/i', $notes ) ) {
	fwrite( STDERR, "Release notes are too short or contain placeholders.\n" );
	exit( 1 );
}

echo "## " . Version::NUMBER . "\n\n";
if ( 'beta' === Version::release_type() ) {
	echo "> **Beta / Hostinger visual QA pending.** Install this official beta only through the plugin's built-in updater and verify real previews and WooCommerce drafts on Hostinger. Do not treat this beta as stable or fully accepted until the version-matched QA report passes.\n\n";
}
echo $notes . "\n";
