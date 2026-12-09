<?php
/**
 * WooCommerce draft product MCP schema and authorization contracts.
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
	use CodeLearner\Divi5WooCommerceMCP\WooCommerce\DraftProductAbilities;
	use PHPUnit\Framework\TestCase;

	final class DraftProductAbilitiesTest extends TestCase {
		public function test_draft_product_operations_restrict_types_status_and_site(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			DraftProductAbilities::register_abilities();

			$abilities = array(
				'woo-list-draft-products'  => array( true, false ),
				'woo-read-draft-product'   => array( true, false ),
				'woo-create-draft-product' => array( false, false ),
				'woo-update-draft-product' => array( false, true ),
			);

			foreach ( $abilities as $suffix => $annotations ) {
				$ability = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/' . $suffix];
				$schema  = $ability['input_schema'];

				self::assertSame( $annotations[0], $ability['meta']['annotations']['readonly'] );
				self::assertSame( $annotations[1], $ability['meta']['annotations']['destructive'] );
				self::assertSame( $annotations[0], $ability['meta']['annotations']['idempotent'] );
				self::assertContains( 'expected_site_id', $schema['required'] );
				self::assertFalse( $schema['additionalProperties'] );
				self::assertSame( '^[a-f0-9]{64}$', $schema['properties']['expected_site_id']['pattern'] );
				self::assertStringNotContainsString( 'publish', $suffix );
				self::assertStringNotContainsString( 'order', $suffix );
				self::assertStringNotContainsString( 'customer', $suffix );
			}
		}

		public function test_only_bounded_product_text_fields_are_writable(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			DraftProductAbilities::register_abilities();

			$create = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/woo-create-draft-product']['input_schema'];
			$update = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/woo-update-draft-product']['input_schema'];
			$list   = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/woo-list-draft-products']['input_schema'];

			self::assertSame(
				array( 'expected_site_id', 'name', 'description', 'short_description' ),
				$create['required']
			);
			self::assertSame(
				array( 'expected_site_id', 'product_id', 'expected_etag', 'name', 'description', 'short_description' ),
				$update['required']
			);
			self::assertSame( 255, $create['properties']['name']['maxLength'] );
			self::assertSame( 65536, $create['properties']['description']['maxLength'] );
			self::assertSame( 8192, $create['properties']['short_description']['maxLength'] );
			self::assertSame( 20, $list['properties']['limit']['maximum'] );

			foreach ( array( $create, $update ) as $schema ) {
				foreach ( array( 'sku', 'price', 'stock', 'status', 'catalog_visibility', 'type', 'orders', 'metadata' ) as $forbidden ) {
					self::assertArrayNotHasKey( $forbidden, $schema['properties'] );
				}
			}
		}

		public function test_no_wordpress_authentication_means_all_direct_writes_deny(): void {
			$site = array( 'expected_site_id' => str_repeat( 'a', 64 ) );
			self::assertFalse( DraftProductAbilities::can_read( $site ) );
			self::assertFalse( DraftProductAbilities::can_create( $site ) );
			self::assertFalse( DraftProductAbilities::can_read_target( array_merge( $site, array( 'product_id' => 42 ) ) ) );
			self::assertSame( 'forbidden_or_site_mismatch', DraftProductAbilities::create_draft( $site )['error_code'] );
			self::assertSame( 'forbidden_or_not_editable_draft', DraftProductAbilities::read_draft( $site )['error_code'] );
			self::assertSame( 'forbidden_or_not_editable_draft', DraftProductAbilities::update_draft( $site )['error_code'] );
			self::assertSame( 'forbidden_or_site_mismatch', DraftProductAbilities::list_drafts( $site )['error_code'] );
		}
	}
}
