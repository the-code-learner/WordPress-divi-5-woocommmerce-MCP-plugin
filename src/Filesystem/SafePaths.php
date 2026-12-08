<?php
/**
 * Fail-closed filesystem path validation for WordPress MCP file reads.
 *
 * The initial M1 surface is confined to the local uploads directory, requires
 * WordPress administrator permissions, and will not expose executable code,
 * secrets, dotfiles or symlinks. No arbitrary hosting/root access is offered.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Filesystem;

final class SafePaths {
	private const MAX_PATH_BYTES = 512;

	private const TEXT_EXTENSIONS = array( 'txt', 'md', 'csv', 'json', 'xml' );

	private const BINARY_EXTENSIONS = array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'pdf', 'mp3', 'mp4', 'webm' );

	/**
	 * Normalize an uploads-relative path without filesystem access.
	 *
	 * @param mixed $path Untrusted client path.
	 * @return string|null Empty string denotes the uploads directory itself.
	 */
	public static function normalize( $path ): ?string {
		if ( ! is_string( $path ) || strlen( $path ) > self::MAX_PATH_BYTES ) {
			return null;
		}

		if ( '' === $path ) {
			return '';
		}

		if ( '/' === $path[0] || false !== strpos( $path, '//' ) || preg_match( '/[\\x00-\\x1f\\x7f\\\\%:]/', $path ) ) {
			return null;
		}

		$parts = explode( '/', $path );
		foreach ( $parts as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part || '.' === $part[0] ) {
				return null;
			}

			if ( self::sensitive_name( $part ) ) {
				return null;
			}
		}

		return $path;
	}

	/**
	 * Reject obvious credential, archive, database and executable names.
	 */
	public static function sensitive_name( string $name ): bool {
		$lower = strtolower( $name );
		if ( '' === $lower || '.' === $lower[0] ) {
			return true;
		}

		return 1 === preg_match( '/(?:password|passwd|secret|credential|private|token|session|backup|dump|database|wp-config|\\.env|\\.htaccess|\\.htpasswd)/i', $lower );
	}

	/**
	 * Safe filetypes intentionally exclude code, SVG, ZIP and generic blobs.
	 */
	public static function allowed_file( string $relative, string $kind ): bool {
		$normalized = self::normalize( $relative );
		if ( null === $normalized || '' === $normalized ) {
			return false;
		}

		$ext = strtolower( (string) pathinfo( $normalized, PATHINFO_EXTENSION ) );
		if ( 'text' === $kind ) {
			return in_array( $ext, self::TEXT_EXTENSIONS, true );
		}

		if ( 'binary' === $kind ) {
			return in_array( $ext, self::BINARY_EXTENSIONS, true );
		}

		return false;
	}

	/**
	 * The root must be inside the real WordPress installation and must not be a
	 * symlink. This rejects uploads offload mounts or external paths by default.
	 */
	public static function uploads_root(): ?string {
		if ( ! defined( 'ABSPATH' ) || ! function_exists( 'wp_get_upload_dir' ) ) {
			return null;
		}

		$uploads = wp_get_upload_dir();
		if ( ! is_array( $uploads ) || ! isset( $uploads['basedir'] ) || ! is_string( $uploads['basedir'] ) ) {
			return null;
		}

		if ( ! empty( $uploads['error'] ) || is_link( $uploads['basedir'] ) ) {
			return null;
		}

		$wordpress = realpath( ABSPATH );
		$root      = realpath( $uploads['basedir'] );

		if ( false === $wordpress || false === $root || ! is_dir( $root ) ) {
			return null;
		}

		if ( ! self::is_within( $root, $wordpress ) ) {
			return null;
		}

		return $root;
	}

	/**
	 * Resolve an existing file or directory; reject all nested symlinks and
	 * re-verify the real path remains inside the authorized uploads root.
	 *
	 * @param mixed  $relative Untrusted relative path.
	 * @param string $kind     file, directory or any.
	 */
	public static function resolve( $relative, string $kind = 'any' ): ?string {
		$clean = self::normalize( $relative );
		$root  = self::uploads_root();
		if ( null === $clean || null === $root ) {
			return null;
		}

		$candidate = $root;
		if ( '' !== $clean ) {
			foreach ( explode( '/', $clean ) as $segment ) {
				$candidate .= DIRECTORY_SEPARATOR . $segment;
				if ( is_link( $candidate ) ) {
					return null;
				}
			}
		}

		$resolved = realpath( $candidate );
		if ( false === $resolved || ! self::is_within( $resolved, $root ) ) {
			return null;
		}

		if ( 'file' === $kind && ! is_file( $resolved ) ) {
			return null;
		}

		if ( 'directory' === $kind && ! is_dir( $resolved ) ) {
			return null;
		}

		if ( 'any' !== $kind && 'file' !== $kind && 'directory' !== $kind ) {
			return null;
		}

		return $resolved;
	}

	/**
	 * Prefix matching must be directory-aware (uploads2 is not within uploads).
	 */
	public static function is_within( string $candidate, string $root ): bool {
		$root = rtrim( $root, DIRECTORY_SEPARATOR );
		return $candidate === $root || 0 === strpos( $candidate, $root . DIRECTORY_SEPARATOR );
	}

	private function __construct() {
	}
}
