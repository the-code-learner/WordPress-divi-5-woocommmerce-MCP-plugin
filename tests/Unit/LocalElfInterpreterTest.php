<?php
/**
 * PHP-only safe ELF PT_INTERP rewrite regression tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\LocalElfInterpreter;
use PHPUnit\Framework\TestCase;

final class LocalElfInterpreterTest extends TestCase {
	private static function fake_executable( string $interpreter ): string {
		$header = str_repeat( "\0", 64 );
		$header = substr_replace( $header, "\x7fELF\x02\x01", 0, 6 );
		$header = substr_replace( $header, pack( 'v', 62 ), 18, 2 );
		$header = substr_replace( $header, pack( 'P', 64 ), 32, 8 );
		$header = substr_replace( $header, pack( 'v', 56 ), 54, 2 );
		$header = substr_replace( $header, pack( 'v', 1 ), 56, 2 );

		// 56-byte ELF64 program header, PT_INTERP, path at offset 256.
		$phdr  = pack( 'V', 3 );
		$phdr .= pack( 'V', 4 );
		$phdr .= pack( 'P', 256 );
		$phdr .= str_repeat( "\0", 16 );
		$phdr .= pack( 'P', strlen( $interpreter ) );
		$phdr .= pack( 'P', strlen( $interpreter ) );
		$phdr .= pack( 'P', 1 );

		$file = tempnam( sys_get_temp_dir(), 'mcp-elf-test-' );
		self::assertIsString( $file );
		file_put_contents( $file, $header . $phdr . str_repeat( "\0", 136 ) . $interpreter );
		chmod( $file, 0700 );
		return $file;
	}

	public function test_placeholder_is_bound_idempotently_without_changing_other_bytes(): void {
		$loader = realpath( PHP_BINARY );
		self::assertIsString( $loader );
		$slot = LocalElfInterpreter::PLACEHOLDER_PREFIX . str_repeat( '_', 360 ) . "\0";
		$file = self::fake_executable( $slot );

		try {
			$before = file_get_contents( $file );
			self::assertFalse( LocalElfInterpreter::matches( $file, $loader ) );
			self::assertTrue( LocalElfInterpreter::bind( $file, $loader ) );
			self::assertTrue( LocalElfInterpreter::matches( $file, $loader ) );
			self::assertTrue( LocalElfInterpreter::bind( $file, $loader ) );
			$after = file_get_contents( $file );
			self::assertSame( strlen( $before ), strlen( $after ) );
			self::assertSame( substr( $before, 0, 256 ), substr( $after, 0, 256 ) );
			self::assertSame( $loader . "\0", substr( $after, 256, strlen( $loader ) + 1 ) );
			self::assertSame( str_repeat( "\0", strlen( $slot ) - strlen( $loader ) - 1 ), substr( $after, 256 + strlen( $loader ) + 1 ) );
		} finally {
			unlink( $file );
		}
	}

	public function test_refuses_untrusted_binary_wrong_architecture_and_short_slot(): void {
		$loader = realpath( PHP_BINARY );
		self::assertIsString( $loader );
		$file = self::fake_executable( '/not-an-approved-placeholder' . str_repeat( '_', 360 ) . "\0" );
		try {
			self::assertFalse( LocalElfInterpreter::bind( $file, $loader ) );
			self::assertFalse( LocalElfInterpreter::matches( $file, $loader ) );
			$data = file_get_contents( $file );
			file_put_contents( $file, substr_replace( $data, "\0", 0, 1 ) );
			self::assertFalse( LocalElfInterpreter::bind( $file, $loader ) );
		} finally {
			unlink( $file );
		}
	}

	public function test_never_writes_to_symlinks_or_arbitrary_loader_paths(): void {
		$loader = realpath( PHP_BINARY );
		self::assertIsString( $loader );
		$file = self::fake_executable( LocalElfInterpreter::PLACEHOLDER_PREFIX . str_repeat( '_', 360 ) . "\0" );
		$link = $file . '.link';
		try {
			symlink( $file, $link );
			self::assertFalse( LocalElfInterpreter::bind( $link, $loader ) );
			self::assertFalse( LocalElfInterpreter::bind( $file, '/missing/private-loader' ) );
			self::assertFalse( LocalElfInterpreter::matches( $file, '/missing/private-loader' ) );
		} finally {
			unlink( $link );
			unlink( $file );
		}
	}
}
