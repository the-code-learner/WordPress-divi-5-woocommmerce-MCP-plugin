<?php
/**
 * Tests for site-bound read-only package update preflight contracts.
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
	use CodeLearner\Divi5WooCommerceMCP\WordPress\PackageUpdatePreflightAbilities;
	use PHPUnit\Framework\TestCase;

	final class PackageUpdatePreflightAbilitiesTest extends TestCase {
		public function test_preflight_schemas_are_read_only_version_bound_and_site_bound(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			PackageUpdatePreflightAbilities::register_abilities();

			$fields = array(
				'wp-plan-plugin-update' => array( 'plugin_file' ),
				'wp-plan-theme-update'  => array( 'stylesheet' ),
				'wp-plan-core-update'   => array(),
			);

			foreach ( $fields as $suffix => $resource_fields ) {
				$ability = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/' . $suffix];
				$schema  = $ability['input_schema'];

				self::assertTrue( $ability['meta']['annotations']['readonly'] );
				self::assertFalse( $ability['meta']['annotations']['destructive'] );
				self::assertTrue( $ability['meta']['annotations']['idempotent'] );
				self::assertSame(
					array_merge(
						array( 'expected_site_id', 'expected_installed_version', 'expected_target_version' ),
						$resource_fields
					),
					$schema['required']
				);
				self::assertFalse( $schema['additionalProperties'] );
				self::assertSame( '^[a-f0-9]{64}$', $schema['properties']['expected_site_id']['pattern'] );
				self::assertSame( 64, $schema['properties']['expected_target_version']['maxLength'] );
			}
		}

		public function test_permissions_do_not_depend_on_caller_supplied_claims(): void {
			$site = array(
				'expected_site_id'          => str_repeat( 'a', 64 ),
				'expected_installed_version' => '1.2.3',
				'expected_target_version'    => '1.2.4',
			);

			self::assertFalse( PackageUpdatePreflightAbilities::can_plan_plugin( $site ) );
			self::assertFalse( PackageUpdatePreflightAbilities::can_plan_theme( $site ) );
			self::assertFalse( PackageUpdatePreflightAbilities::can_plan_core( $site ) );

			self::assertSame(
				'forbidden_or_site_mismatch',
				PackageUpdatePreflightAbilities::plan_plugin( array_merge( $site, array( 'plugin_file' => 'woocommerce/woocommerce.php' ) ) )['error_code']
			);
			self::assertSame(
				'forbidden_or_site_mismatch',
				PackageUpdatePreflightAbilities::plan_theme( array_merge( $site, array( 'stylesheet' => 'Divi' ) ) )['error_code']
			);
			self::assertSame(
				'forbidden_or_site_mismatch',
				PackageUpdatePreflightAbilities::plan_core( $site )['error_code']
			);
		}
	}
}
