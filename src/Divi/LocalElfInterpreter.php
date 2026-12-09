<?php
/**
 * Bind the trusted bundled Chromium ELF program to its bundled GLIBC loader.
 *
 * The official release build reserves an oversized PT_INTERP field with
 * patchelf. An ordinary hosted WordPress installation has no stable absolute
 * plugin path at build time, so we replace ONLY that reserved field after the
 * ZIP is installed. No shell, external updater, host libraries or system paths
 * are modified. The browser remains the kernel-executed program, preserving
 * /proc/self/exe and Chromium subprocess launch semantics.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class LocalElfInterpreter {
	public const PLACEHOLDER_PREFIX = '/__mcp_bridge_private_chromium_elf_interpreter__';

	/**
	 * Replace an explicitly reserved PT_INTERP path with the installed trusted
	 * private ELF loader. Never rewrite another ELF program or section.
	 */
	public static function bind( string $executable, string $loader ): bool {
		return self::inspect( $executable, $loader, true );
	}

	/**
	 * Check that the Linux kernel will load this Chromium child using the
	 * installed private loader, without modifying its bytes.
	 */
	public static function matches( string $executable, string $loader ): bool {
		return self::inspect( $executable, $loader, false );
	}

	private static function inspect( string $executable, string $loader, bool $rewrite ): bool {
		if ( PHP_INT_SIZE < 8 || '' === $executable || '' === $loader || '/' !== $loader[0]
			|| is_link( $executable ) || is_link( $loader )
			|| ! is_file( $executable ) || ! is_file( $loader ) || ! is_executable( $loader )
		) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.PHP.NoSilencedErrors.Discouraged -- Private, fixed plugin ELF; binary offset rewrite cannot be implemented with WP_Filesystem.
		$stream = @fopen( $executable, $rewrite ? 'r+b' : 'rb' );
		if ( false === $stream ) {
			return false;
		}

		try {
			if ( ! flock( $stream, $rewrite ? LOCK_EX : LOCK_SH ) ) {
				return false;
			}
			$before = lstat( $executable );
			$opened = fstat( $stream );
			if ( ! is_array( $before ) || ! is_array( $opened )
				|| $before['dev'] !== $opened['dev'] || $before['ino'] !== $opened['ino']
				|| $opened['size'] < 128
			) {
				return false;
			}

			if ( 0 !== fseek( $stream, 0 ) ) {
				return false;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary ELF header cannot be read with text-oriented WordPress Filesystem API.
			$header = fread( $stream, 64 );
			if ( ! is_string( $header ) || 64 !== strlen( $header )
				|| "\x7fELF" !== substr( $header, 0, 4 )
				|| "\x02\x01" !== substr( $header, 4, 2 )
				|| 62 !== self::u16( $header, 18 )
			) {
				return false;
			}
			$program_offset = self::u64( $header, 32 );
			$entry_size     = self::u16( $header, 54 );
			$entry_count    = self::u16( $header, 56 );
			if ( $program_offset < 64 || $entry_size < 56 || $entry_size > 512 || $entry_count < 1 || $entry_count > 128
				|| $program_offset + $entry_size * $entry_count > $opened['size']
			) {
				return false;
			}

			for ( $i = 0; $i < $entry_count; $i++ ) {
				if ( 0 !== fseek( $stream, $program_offset + $i * $entry_size ) ) {
					return false;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reads validated PT_INTERP program header bytes only.
				$entry = fread( $stream, 56 );
				if ( ! is_string( $entry ) || 56 !== strlen( $entry ) ) {
					return false;
				}
				// PT_INTERP = 3, ELF64 little-endian e_machine = x86_64.
				if ( 3 !== self::u32( $entry, 0 ) ) {
					continue;
				}
				$offset = self::u64( $entry, 8 );
				$length = self::u64( $entry, 32 );
				if ( $length < 160 || $length > 1024 || $offset < 64 || $offset + $length > $opened['size'] || strlen( $loader ) + 1 > $length ) {
					return false;
				}
				if ( 0 !== fseek( $stream, $offset ) ) {
					return false;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reads only the reserved ELF interpreter slot.
				$value = fread( $stream, $length );
				if ( ! is_string( $value ) || strlen( $value ) !== $length ) {
					return false;
				}
				$nul = strpos( $value, "\0" );
				if ( false === $nul || "\0" !== substr( $value, -1 ) || trim( substr( $value, $nul ), "\0" ) !== '' ) {
					return false;
				}
				$current = substr( $value, 0, $nul );
				if ( hash_equals( $current, $loader ) ) {
					return true;
				}
				if ( ! $rewrite || 0 !== strpos( $current, self::PLACEHOLDER_PREFIX ) ) {
					return false;
				}
				$suffix = substr( $current, strlen( self::PLACEHOLDER_PREFIX ) );
				if ( strlen( $suffix ) < 120 || 1 !== preg_match( '/^_+$/D', $suffix ) ) {
					return false;
				}
				$replacement = $loader . "\0" . str_repeat( "\0", $length - strlen( $loader ) - 1 );
				if ( 0 !== fseek( $stream, $offset ) ) {
					return false;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes only the reserved PT_INTERP bytes of one validated, fixed plugin ELF.
				return strlen( $replacement ) === fwrite( $stream, $replacement ) && fflush( $stream );
			}
			return false;
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Releases private, locked ELF byte stream.
			fclose( $stream );
		}
	}

	private static function u16( string $value, int $offset ): int {
		$parts = unpack( 'vvalue', substr( $value, $offset, 2 ) );
		return (int) $parts['value'];
	}

	private static function u32( string $value, int $offset ): int {
		$parts = unpack( 'Vvalue', substr( $value, $offset, 4 ) );
		return (int) $parts['value'];
	}

	private static function u64( string $value, int $offset ): int {
		$parts = unpack( 'Pvalue', substr( $value, $offset, 8 ) );
		return (int) $parts['value'];
	}

	private function __construct() {
	}
}
