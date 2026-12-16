<?php
/**
 * Site fingerprint and cross-site precondition regression tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use PHPUnit\Framework\TestCase;

final class SiteIdentityTest extends TestCase {
	private const INSTALLATION_A = '0123456789abcdef0123456789abcdef';

	private const INSTALLATION_B = 'abcdef0123456789abcdef0123456789';

	public function test_fingerprint_is_deterministic_for_same_wordpress_installation(): void {
		$first  = SiteIdentity::fingerprint( self::INSTALLATION_A, 'https://example.test/wordpress/', 1 );
		$second = SiteIdentity::fingerprint( self::INSTALLATION_A, 'https://example.test/wordpress/', 1 );

		self::assertSame( $first, $second );
		self::assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $first );
	}

	public function test_copying_wordpress_options_to_another_canonical_url_does_not_copy_site_fingerprint(): void {
		$original = SiteIdentity::fingerprint( self::INSTALLATION_A, 'https://site-a.example/', 1 );
		$clone    = SiteIdentity::fingerprint( self::INSTALLATION_A, 'https://site-b.example/', 1 );

		self::assertNotSame( $original, $clone );
	}

	public function test_multisite_blog_isolation_and_installation_entropy(): void {
		$first = SiteIdentity::fingerprint( self::INSTALLATION_A, 'https://example.test/', 1 );

		self::assertNotSame( $first, SiteIdentity::fingerprint( self::INSTALLATION_A, 'https://example.test/', 2 ) );
		self::assertNotSame( $first, SiteIdentity::fingerprint( self::INSTALLATION_B, 'https://example.test/', 1 ) );
	}

	public function test_invalid_inputs_fail_closed(): void {
		self::assertSame( '', SiteIdentity::fingerprint( '', 'https://example.test/', 1 ) );
		self::assertSame( '', SiteIdentity::fingerprint( 'not-a-random-id', 'https://example.test/', 1 ) );
		self::assertSame( '', SiteIdentity::fingerprint( self::INSTALLATION_A, '', 1 ) );
		self::assertSame( '', SiteIdentity::fingerprint( self::INSTALLATION_A, 'https://example.test/', 0 ) );
		self::assertFalse( SiteIdentity::matches( null ) );
		self::assertFalse( SiteIdentity::matches( 'wrong-site' ) );
		self::assertTrue( SiteIdentity::matches( null, false ) );
	}

	public function test_identity_guard_rejects_non_string_and_malformed_fingerprints(): void {
		self::assertFalse( SiteIdentity::matches( array( 'site_id' => self::INSTALLATION_A ) ) );
		self::assertFalse( SiteIdentity::matches( str_repeat( 'f', 65 ) ) );
		self::assertFalse( SiteIdentity::matches( strtoupper( str_repeat( 'a', 64 ) ) ) );
	}
}
