<?php
/**
 * Site-bound identity for MCP clients and cross-site preflight checks.
 *
 * A persistent random installation identifier is combined with the configured
 * WordPress URL and multisite blog ID. Clones on different canonical URLs
 * therefore receive different fingerprints even if their options are copied.
 * A site migration intentionally requires clients to re-verify the target.
 *
 * The fingerprint is NOT a credential or a replacement for user permissions.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Security;

final class SiteIdentity {
	private const INSTALLATION_OPTION = 'mcp_bridge_installation_identity_v1';

	/**
	 * Return a stable fingerprint for this WordPress site (not just the host).
	 * An empty ID signals an initialization/storage error and must fail closed
	 * for any operation requiring a verified target.
	 */
	public static function id(): string {
		$installation = get_option( self::INSTALLATION_OPTION, '' );

		if ( ! self::valid_installation_id( $installation ) ) {
			try {
				$candidate = bin2hex( random_bytes( 16 ) );
			} catch ( \Throwable $exception ) {
				return '';
			}

			// add_option is atomic: a racing request cannot overwrite the ID.
			if ( add_option( self::INSTALLATION_OPTION, $candidate, '', false ) ) {
				$installation = $candidate;
			} else {
				$installation = get_option( self::INSTALLATION_OPTION, '' );
			}
		}

		if ( ! self::valid_installation_id( $installation ) ) {
			return '';
		}

		return self::fingerprint( $installation, site_url( '/' ), (int) get_current_blog_id() );
	}

	/**
	 * Compute a stable per-site fingerprint. Public for deterministic tests.
	 */
	public static function fingerprint( string $installation, string $wordpress_url, int $blog_id ): string {
		if ( ! self::valid_installation_id( $installation ) || '' === $wordpress_url || $blog_id < 1 ) {
			return '';
		}

		return hash(
			'sha256',
			'mcp-bridge-site-v1' . "\0" . $installation . "\0" . rtrim( $wordpress_url, '/' ) . "\0" . (string) $blog_id
		);
	}

	/**
	 * Strict optional precondition. A missing ID may be allowed only for a
	 * legacy API; new dangerous operations must require it at schema level.
	 *
	 * @param mixed $expected Caller-provided site fingerprint.
	 */
	public static function matches( $expected, bool $required = true ): bool {
		if ( null === $expected && ! $required ) {
			return true;
		}

		if ( ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) {
			return false;
		}

		$actual = self::id();
		return '' !== $actual && hash_equals( $actual, $expected );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function describe(): array {
		$wordpress_url = site_url( '/' );
		$home_url      = home_url( '/' );

		return array(
			'site_id'              => self::id(),
			'site_url'             => $home_url,
			'wordpress_url'        => $wordpress_url,
			'site_host'            => (string) wp_parse_url( $home_url, PHP_URL_HOST ),
			'wordpress_host'       => (string) wp_parse_url( $wordpress_url, PHP_URL_HOST ),
			'mcp_endpoint'         => rest_url( 'mcp/mcp-oauth-server' ),
			'blog_id'              => (int) get_current_blog_id(),
			'is_multisite'         => is_multisite(),
			'identity_status'      => 'configured_only',
			'aliases_verified'     => false,
		);
	}

	/**
	 * Structured error for a stale/incorrect destination or missing identity.
	 *
	 * @return array<string, mixed>
	 */
	public static function mismatch(): array {
		return array(
			'success'       => false,
			'error_code'    => 'site_identity_mismatch',
			'error_message' => 'The target site identity is missing, unavailable or does not match this WordPress installation.',
		);
	}

	/**
	 * @param mixed $value Installed option.
	 */
	private static function valid_installation_id( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{32}$/D', $value );
	}

	private function __construct() {
	}
}
