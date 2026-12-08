<?php
/**
 * Managed media uploads: strict path/schema boundaries and direct denials.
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
	use CodeLearner\Divi5WooCommerceMCP\Filesystem\ManagedUpload;
	use CodeLearner\Divi5WooCommerceMCP\Filesystem\UploadAbilities;
	use PHPUnit\Framework\TestCase;

	final class ManagedUploadTest extends TestCase {
		public function test_only_simple_public_images_are_valid_destination_names(): void {
			foreach ( array( 'my-photo.png', 'image_1.jpg', 'image2.webp', 'Abc-123.PNG' ) as $valid ) {
				// The upload intentionally excludes uppercase extensions.
				self::assertSame( ! str_ends_with( $valid, '.PNG' ), ManagedUpload::valid_filename( $valid ) );
			}

			foreach ( array(
				'../photo.png',
				'/uploads/photo.png',
				'foo/bar.png',
				'private-photo.png',
				'my-secret-token.webp',
				'.hidden.png',
				'config.php',
				'evil.png.php',
				'script.svg',
				'archive.zip',
				'photo.PnG',
				'name with spaces.jpg',
				'folder\\picture.png',
				str_repeat( 'x', 100 ) . '.png',
				array( 'not-a-filename' ),
			) as $unsafe ) {
				self::assertFalse( ManagedUpload::valid_filename( $unsafe ) );
			}
		}

		public function test_uploads_are_bounded_and_all_mcp_inputs_require_exact_site(): void {
			self::assertSame( 4194304, ManagedUpload::MAX_FILE_BYTES );
			self::assertSame( 65536, ManagedUpload::MAX_CHUNK_BYTES );
			self::assertSame( 900, ManagedUpload::TTL_SECONDS );
			$GLOBALS['divi5_test_registered_abilities'] = array();
			UploadAbilities::register_abilities();

			$fields = array(
				'fs-upload-start'  => array( 'filename', 'total_bytes', 'expected_sha256' ),
				'fs-upload-chunk'  => array( 'upload_id', 'offset', 'data_base64', 'chunk_sha256' ),
				'fs-upload-commit' => array( 'upload_id' ),
				'fs-upload-abort'  => array( 'upload_id' ),
			);

			foreach ( $fields as $suffix => $required_fields ) {
				$ability = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/' . $suffix];
				$schema  = $ability['input_schema'];

				self::assertSame( array_merge( array( 'expected_site_id' ), $required_fields ), $schema['required'] );
				self::assertFalse( $schema['additionalProperties'] );
				self::assertSame( '^[a-f0-9]{64}$', $schema['properties']['expected_site_id']['pattern'] );
				self::assertSame( array( ManagedUpload::class, 'can_upload' ), $ability['permission_callback'] );
				self::assertFalse( $ability['meta']['annotations']['readonly'] );
				self::assertTrue( $ability['meta']['annotations']['destructive'] );
				self::assertFalse( $ability['meta']['annotations']['idempotent'] );
			}

			$start = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/fs-upload-start']['input_schema'];
			$chunk = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/fs-upload-chunk']['input_schema'];
			self::assertSame( 4194304, $start['properties']['total_bytes']['maximum'] );
			self::assertSame( 87384, $chunk['properties']['data_base64']['maxLength'] );
		}

		public function test_unauthenticated_direct_write_callbacks_fail_without_effects(): void {
			$site = array( 'expected_site_id' => str_repeat( '0', 64 ) );
			self::assertFalse( ManagedUpload::can_upload( $site ) );
			foreach ( array(
				ManagedUpload::start( array_merge( $site, array( 'filename' => 'safe.png' ) ) ),
				ManagedUpload::append( $site ),
				ManagedUpload::commit( $site ),
				ManagedUpload::abort( $site ),
			) as $result ) {
				self::assertFalse( $result['success'] );
				self::assertSame( 'forbidden_or_site_mismatch', $result['error_code'] );
			}
		}
	}
}
