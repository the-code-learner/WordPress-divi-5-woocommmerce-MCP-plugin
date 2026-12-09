<?php
/**
 * Randomly choose a verified Awwwards reference for native-only Divi 5 QA.
 *
 * The selection nonce is public evidence, not a credential. The release
 * acceptance checker independently recomputes the selected index. There is
 * no explicit selector override or fallback to a fixed/example design.
 *
 * Usage: php scripts/select-awwwards-reference.php
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

$pool_path = dirname( __DIR__ ) . '/docs/awwwards-qa-reference-pool.json';
$pool      = json_decode( (string) file_get_contents( $pool_path ), true );
$sources   = isset( $pool['sources'] ) && is_array( $pool['sources'] ) ? $pool['sources'] : array();

if ( count( $sources ) < 3 ) {
	fwrite( STDERR, "At least three verified Awwwards references are required.\n" );
	exit( 1 );
}

foreach ( $sources as $item ) {
	$url = isset( $item['awwwards_url'] ) ? (string) $item['awwwards_url'] : '';
	if ( ! preg_match( '~^https://www\.awwwards\.com/sites/[a-z0-9-]+$~D', $url ) ) {
		fwrite( STDERR, "Unverified or malformed Awwwards reference in pool.\n" );
		exit( 1 );
	}
}

$nonce = bin2hex( random_bytes( 16 ) );
$index = hexdec( substr( hash( 'sha256', $nonce ), 0, 8 ) ) % count( $sources );
$payload = array(
	'selection_method' => 'random_bytes_sha256_index',
	'selection_nonce'  => $nonce,
	'selection_index'  => $index,
	'pool_version'     => (int) $pool['pool_version'],
	'pool_size'        => count( $sources ),
	'reference'        => $sources[ $index ],
);

echo json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . PHP_EOL;
