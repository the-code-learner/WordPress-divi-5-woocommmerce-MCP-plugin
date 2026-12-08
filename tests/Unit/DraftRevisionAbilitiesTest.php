<?php
/**
 * Draft revision MCP contracts and permission denial unit tests.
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
	use CodeLearner\Divi5WooCommerceMCP\WordPress\DraftRevisionAbilities;
	use PHPUnit\Framework\TestCase;

	final class DraftRevisionAbilitiesTest extends TestCase {
		public function test_all_revisions_require_site_and_object_identity_without_exposing_publish(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			DraftRevisionAbilities::register_abilities();

			$abilities = array(
				'wp-list-draft-revisions'    => true,
				'wp-read-draft-revision'     => true,
				'wp-preview-draft-restore'   => true,
				'wp-restore-draft-revision'  => false,
			);

			foreach ( $abilities as $suffix => $is_readonly ) {
				$ability = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/' . $suffix];
				$schema  = $ability['input_schema'];

				self::assertSame( $is_readonly, $ability['meta']['annotations']['readonly'] );
				self::assertSame( $is_readonly, $ability['meta']['annotations']['idempotent'] );
				self::assertSame( ! $is_readonly, $ability['meta']['annotations']['destructive'] );
				self::assertFalse( $schema['additionalProperties'] );
				self::assertContains( 'expected_site_id', $schema['required'] );
				self::assertContains( 'post_id', $schema['required'] );
				self::assertSame( '^[a-f0-9]{64}$', $schema['properties']['expected_site_id']['pattern'] );
				self::assertStringNotContainsString( 'publish', $suffix );
				self::assertStringNotContainsString( 'delete', $suffix );
			}
		}

		public function test_recovery_requires_both_current_and_revision_etag(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			DraftRevisionAbilities::register_abilities();

			$restore = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/wp-restore-draft-revision']['input_schema'];
			$read    = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/wp-read-draft-revision']['input_schema'];
			$list    = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/wp-list-draft-revisions']['input_schema'];

			self::assertSame( array( 'expected_site_id', 'post_id', 'revision_id', 'expected_etag', 'expected_revision_etag' ), $restore['required'] );
			self::assertSame( '^[a-f0-9]{64}$', $restore['properties']['expected_etag']['pattern'] );
			self::assertSame( '^[a-f0-9]{64}$', $restore['properties']['expected_revision_etag']['pattern'] );
			self::assertNotContains( 'expected_etag', $read['required'] );
			self::assertSame( array( 'expected_site_id', 'post_id' ), $list['required'] );
			self::assertArrayNotHasKey( 'revision_id', $list['properties'] );
			self::assertSame( 50, $list['properties']['limit']['maximum'] );
			self::assertSame( 1000, $list['properties']['offset']['maximum'] );
		}

		public function test_no_wordpress_authentication_means_all_direct_revision_operations_deny(): void {
			$site = array(
				'expected_site_id' => str_repeat( 'a', 64 ),
				'post_id'          => 123,
				'revision_id'      => 345,
			);

			self::assertFalse( DraftRevisionAbilities::can_read( $site ) );
			self::assertFalse( DraftRevisionAbilities::can_read_revision( $site ) );
			self::assertSame( 'forbidden_or_site_mismatch', DraftRevisionAbilities::list_revisions( $site )['error_code'] );
			self::assertSame( 'forbidden_or_revision_mismatch', DraftRevisionAbilities::read_revision( $site )['error_code'] );
			self::assertSame( 'forbidden_or_revision_mismatch', DraftRevisionAbilities::preview_restore( $site )['error_code'] );
			self::assertSame( 'forbidden_or_revision_mismatch', DraftRevisionAbilities::restore_revision( $site )['error_code'] );
		}
	}
}
