<?php
/**
 * Read-only WooCommerce Abilities registration contracts.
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
	use CodeLearner\Divi5WooCommerceMCP\WooCommerce\Abilities;
	use PHPUnit\Framework\TestCase;

	final class WooCommerceAbilitiesRegistrationTest extends TestCase {
		/** @var array<string, array<string, mixed>> */
		private array $abilities = array();

		protected function setUp(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			Abilities::register_abilities();
			$this->abilities = $GLOBALS['divi5_test_registered_abilities'];
		}

		public function test_registers_read_only_product_abilities(): void {
			foreach ( array( 'woocommerce-list-products', 'woocommerce-get-product' ) as $suffix ) {
				$ability = $this->abilities['divi5-woocommerce-mcp/' . $suffix];
				self::assertTrue( $ability['meta']['public'] );
				self::assertTrue( $ability['meta']['mcp']['public'] );
				self::assertTrue( $ability['meta']['annotations']['readonly'] );
				self::assertFalse( $ability['meta']['annotations']['destructive'] );
				self::assertTrue( $ability['meta']['annotations']['idempotent'] );
				self::assertFalse( $ability['meta']['show_in_rest'] );
				self::assertSame( array( Abilities::class, 'can_read_products' ), $ability['permission_callback'] );
				self::assertSame( array( 'success', 'error_code', 'error_message' ), $ability['output_schema']['required'] );
			}
		}

		public function test_catalog_is_bounded_and_explicitly_filters_product_status(): void {
			$schema = $this->abilities['divi5-woocommerce-mcp/woocommerce-list-products']['input_schema'];

			self::assertFalse( $schema['additionalProperties'] );
			self::assertSame( 1, $schema['properties']['limit']['minimum'] );
			self::assertSame( 20, $schema['properties']['limit']['maximum'] );
			self::assertSame( 1000, $schema['properties']['page']['maximum'] );
			self::assertSame( 'publish', $schema['properties']['status']['default'] );
			self::assertSame( array( 'publish', 'draft', 'pending', 'private' ), $schema['properties']['status']['enum'] );
		}

		public function test_product_lookup_has_exact_id_only_schema(): void {
			$schema = $this->abilities['divi5-woocommerce-mcp/woocommerce-get-product']['input_schema'];

			self::assertSame( array( 'product_id' ), $schema['required'] );
			self::assertSame( array( 'product_id' ), array_keys( $schema['properties'] ) );
			self::assertSame( 1, $schema['properties']['product_id']['minimum'] );
			self::assertFalse( $schema['additionalProperties'] );
		}
	}
}
