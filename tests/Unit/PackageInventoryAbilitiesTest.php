<?php
/**
 * WordPress site-bound package inventory Ability registration tests.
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
	use CodeLearner\Divi5WooCommerceMCP\WordPress\PackageInventoryAbilities;
	use PHPUnit\Framework\TestCase;

	final class PackageInventoryAbilitiesTest extends TestCase {
		public function test_inventory_tools_are_read_only_site_bound_and_admin_gated(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			PackageInventoryAbilities::register_abilities();

			foreach ( array( 'wp-core-describe', 'wp-list-plugins', 'wp-list-themes' ) as $suffix ) {
				$ability = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/' . $suffix];
				self::assertTrue( $ability['meta']['annotations']['readonly'] );
				self::assertFalse( $ability['meta']['annotations']['destructive'] );
				self::assertTrue( $ability['meta']['annotations']['idempotent'] );
				self::assertSame( array( PackageInventoryAbilities::class, 'can_read' ), $ability['permission_callback'] );
				self::assertSame( array( 'expected_site_id' ), $ability['input_schema']['required'] );
				self::assertFalse( $ability['input_schema']['additionalProperties'] );
				self::assertSame( '^[a-f0-9]{64}$', $ability['input_schema']['properties']['expected_site_id']['pattern'] );
				self::assertSame( array( 'success' ), $ability['output_schema']['required'] );
			}
		}

		public function test_pagination_is_bounded_and_not_required_for_core_status(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			PackageInventoryAbilities::register_abilities();

			$core = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/wp-core-describe']['input_schema'];
			self::assertArrayNotHasKey( 'limit', $core['properties'] );

			foreach ( array( 'wp-list-plugins', 'wp-list-themes' ) as $suffix ) {
				$schema = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/' . $suffix]['input_schema'];
				self::assertSame( 100, $schema['properties']['limit']['maximum'] );
				self::assertSame( 10000, $schema['properties']['offset']['maximum'] );
				self::assertSame( 1, $schema['properties']['limit']['minimum'] );
			}
		}

		public function test_direct_inventory_callbacks_require_authenticated_wordpress_admin(): void {
			$site = array( 'expected_site_id' => str_repeat( 'a', 64 ) );
			self::assertFalse( PackageInventoryAbilities::can_read( $site ) );
			self::assertSame( 'forbidden_or_site_mismatch', PackageInventoryAbilities::core_describe( $site )['error_code'] );
			self::assertSame( 'forbidden_or_site_mismatch', PackageInventoryAbilities::list_plugins( $site )['error_code'] );
			self::assertSame( 'forbidden_or_site_mismatch', PackageInventoryAbilities::list_themes( $site )['error_code'] );
		}
	}
}
