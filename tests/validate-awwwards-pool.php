<?php
/**
 * Validate verified Awwwards challenge pool and random selector contract.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

$root = dirname( __DIR__ );
$path = $root . '/docs/awwwards-qa-reference-pool.json';
$data = json_decode( (string) file_get_contents( $path ), true );
$items = $data['sources'] ?? array();
if ( ! is_array( $items ) || count( $items ) < 3 || ( $data['pool_version'] ?? null ) !== 1 ) {
	fwrite( STDERR, "Awwwards QA pool is missing or too small.\n" );
	exit( 1 );
}
$seen = array();
foreach ( $items as $item ) {
	if ( ! is_array( $item ) ) {
		fwrite( STDERR, "Invalid Awwwards source record.\n" );
		exit( 1 );
	}
	$id = $item['id'] ?? '';
	$url = $item['awwwards_url'] ?? '';
	if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9-]+$/D', $id )
		|| ! is_string( $url ) || ! preg_match( '~^https://www\.awwwards\.com/sites/[a-z0-9-]+$~D', $url )
		|| ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', (string) ( $item['award_date'] ?? '' ) )
		|| ! preg_match( '/^#[a-fA-F0-9]{6}$/D', (string) ( $item['background'] ?? '' ) )
		|| ! preg_match( '/^#[a-fA-F0-9]{6}$/D', (string) ( $item['text_color'] ?? '' ) )
		|| ! preg_match( '/^#[a-fA-F0-9]{6}$/D', (string) ( $item['contrast_background'] ?? '' ) )
		|| empty( $item['name'] ) || empty( $item['headline'] )
		|| empty( $item['intro'] ) || empty( $item['section_heading'] )
		|| isset( $seen[ $id ] ) || isset( $seen[ $url ] ) ) {
		fwrite( STDERR, "Awwwards source has invalid or duplicate metadata: {$id}.\n" );
		exit( 1 );
	}
	$seen[ $id ] = true;
	$seen[ $url ] = true;
}

for ( $i = 0; $i < 10; $i++ ) {
	$nonce = bin2hex( random_bytes( 16 ) );
	$index = hexdec( substr( hash( 'sha256', $nonce ), 0, 8 ) ) % count( $items );
	if ( ! isset( $items[ $index ] ) ) {
		fwrite( STDERR, "Random selection failed.\n" );
		exit( 1 );
	}
}

fwrite( STDOUT, sprintf( "Awwwards native-only challenge pool validated (%d verified references).\n", count( $items ) ) );
