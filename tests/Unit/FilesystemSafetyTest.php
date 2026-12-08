<?php
/**
 * Read-only MCP filesystem scope and path-validation contracts.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace {
	if ( ! function_exists( '__' ) ) {
		function __( string $text, string $domain = 'default' ): string {
			return $text;
		}
	}

	if ( ! function_exists( 'wp_register_ability' ) ) {
		/**
		 * @param array<string, mixed> $definition Ability definition.
		 */
		function wp_register_ability( string $name, array $definition ): void {
			$GLOBALS['divi5_test_registered_abilities'][ $name ] = $definition;
		}
	}
}

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit {
	use CodeLearner\Divi5WooCommerceMCP\Filesystem\Abilities;
	use CodeLearner\Divi5WooCommerceMCP\Filesystem\SafePaths;
	use PHPUnit\Framework\TestCase;

	final class FilesystemSafetyTest extends TestCase {
		public function test_paths_reject_traversal_absolute_symlink_ambiguous_and_sensitive_names(): void {
			foreach ( array(
				'../secrets.txt',
				'folder/../safe.txt',
				'folder/./safe.txt',
				'/etc/passwd',
				'folder//safe.txt',
				'folder\\safe.txt',
				'folder%2fsecret.txt',
				'folder/private-key.txt',
				'backup.sql',
				'wp-config.php',
				'.env',
				'folder/.htaccess',
				'config:stream',
			) as $unsafe ) {
				self::assertNull( SafePaths::normalize( $unsafe ), 'Unsafe path accepted: ' . $unsafe );
			}

			self::assertNull( SafePaths::normalize( array( 'not-a-string' ) ) );
			self::assertNull( SafePaths::normalize( str_repeat( 'a', 513 ) ) );
		}

		public function test_path_policy_allows_only_explicit_text_or_media_extensions(): void {
			self::assertSame( '', SafePaths::normalize( '' ) );
			self::assertSame( '2026/12/photo.jpeg', SafePaths::normalize( '2026/12/photo.jpeg' ) );
			self::assertTrue( SafePaths::allowed_file( 'docs/readme.txt', 'text' ) );
			self::assertTrue( SafePaths::allowed_file( '2026/12/photo.jpeg', 'binary' ) );
			self::assertFalse( SafePaths::allowed_file( '2026/12/photo.jpeg', 'text' ) );
			self::assertFalse( SafePaths::allowed_file( 'plugin.php', 'binary' ) );
			self::assertFalse( SafePaths::allowed_file( 'credentials.json', 'text' ) );
			self::assertFalse( SafePaths::allowed_file( 'archive.zip', 'binary' ) );
			self::assertFalse( SafePaths::allowed_file( 'image.svg', 'binary' ) );
		}

		public function test_root_containment_is_directory_aware(): void {
			self::assertTrue( SafePaths::is_within( '/srv/wordpress/wp-content/uploads', '/srv/wordpress/wp-content/uploads' ) );
			self::assertTrue( SafePaths::is_within( '/srv/wordpress/wp-content/uploads/2026/picture.jpg', '/srv/wordpress/wp-content/uploads' ) );
			self::assertFalse( SafePaths::is_within( '/srv/wordpress/wp-content/uploads2/key.txt', '/srv/wordpress/wp-content/uploads' ) );
			self::assertFalse( SafePaths::is_within( '/etc/passwd', '/srv/wordpress' ) );
		}

		public function test_every_file_read_ability_requires_site_and_server_permissions(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			Abilities::register_abilities();

			foreach ( array( 'fs-capabilities', 'fs-list', 'fs-stat', 'fs-read-text', 'fs-read-chunk' ) as $suffix ) {
				$ability = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/' . $suffix];
				self::assertTrue( $ability['meta']['annotations']['readonly'] );
				self::assertFalse( $ability['meta']['annotations']['destructive'] );
			}

			foreach ( array( 'fs-list', 'fs-stat', 'fs-read-text', 'fs-read-chunk' ) as $suffix ) {
				$ability = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/' . $suffix];
				self::assertSame( array( Abilities::class, 'can_read_files' ), $ability['permission_callback'] );
				self::assertContains( 'expected_site_id', $ability['input_schema']['required'] );
				self::assertFalse( $ability['input_schema']['additionalProperties'] );
			}

			self::assertArrayNotHasKey( 'input_schema', $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/fs-capabilities'] );
		}

		public function test_privileged_file_callback_is_not_authorized_in_unit_process(): void {
			// No logged-in WordPress user exists in standalone PHPUnit.
			self::assertFalse( Abilities::can_read_files( array( 'expected_site_id' => str_repeat( 'a', 64 ) ) ) );
			self::assertSame( 'forbidden_or_site_mismatch', Abilities::list_files( array() )['error_code'] );
			self::assertSame( 'forbidden_or_site_mismatch', Abilities::read_chunk( array() )['error_code'] );
		}
	}
}
