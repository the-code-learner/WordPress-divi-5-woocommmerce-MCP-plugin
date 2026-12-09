<?php
/**
 * Remote browser credential encryption and fail-closed tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace {
	if ( ! function_exists( 'wp_salt' ) ) {
		function wp_salt( string $scheme = 'auth' ): string {
			return hash( 'sha256', 'unit-only-test-salt-for-' . $scheme );
		}
	}
}

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit {
	use CodeLearner\Divi5WooCommerceMCP\Admin\BrowserSettings;
	use PHPUnit\Framework\TestCase;

	final class BrowserSettingsTest extends TestCase {
		public function test_encrypts_remote_browser_token_as_authenticated_ciphertext(): void {
			$token = str_repeat( 'S', 40 ) . '_test_only';
			$cipher = BrowserSettings::encrypt( $token );

			self::assertIsString( $cipher );
			self::assertNotSame( $token, $cipher );
			self::assertStringNotContainsString( $token, $cipher );
			self::assertSame( $token, BrowserSettings::decrypt( $cipher ) );
			self::assertNotSame( $cipher, BrowserSettings::encrypt( $token ), 'Random nonce must change ciphertext.' );
		}

		public function test_rejects_modified_ciphertext_and_unknown_version(): void {
			$cipher = BrowserSettings::encrypt( str_repeat( 'A', 42 ) );
			self::assertIsString( $cipher );
			$bytes = base64_decode( $cipher, true );
			self::assertIsString( $bytes );
			$bytes[35] = chr( ord( $bytes[35] ) ^ 1 );
			self::assertNull( BrowserSettings::decrypt( base64_encode( $bytes ) ) );

			$bytes = base64_decode( $cipher, true );
			$bytes[0] = "\x02";
			self::assertNull( BrowserSettings::decrypt( base64_encode( $bytes ) ) );
			self::assertNull( BrowserSettings::decrypt( 'invalid base64 %%' ) );
		}

		public function test_disallows_short_tokens_markup_and_whitespace(): void {
			self::assertNull( BrowserSettings::encrypt( 'short' ) );
			self::assertNull( BrowserSettings::encrypt( '<script>alert(1)</script>' ) );
			self::assertNull( BrowserSettings::encrypt( "test-token-with-line-break\ninvalid" ) );
			self::assertNull( BrowserSettings::encrypt( str_repeat( 'x', 513 ) ) );
		}
	}
}
