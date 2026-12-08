<?php
/**
 * Delegated WordPress authorization and MCP registration contracts.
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
		 * @param array<string, mixed> $definition Ability arguments.
		 */
		function wp_register_ability( string $name, array $definition ): void {
			$GLOBALS['divi5_test_registered_abilities'][ $name ] = $definition;
		}
	}
}

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit {
	use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
	use CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities;
	use PHPUnit\Framework\TestCase;

	final class DelegatedPermissionsTest extends TestCase {
		public function test_explicit_forbidden_result_cannot_be_confused_with_a_successful_ability(): void {
			$failure = DelegatedPermissions::forbidden( 42 );

			self::assertFalse( $failure['success'] );
			self::assertSame( 42, $failure['post_id'] );
			self::assertSame( 'forbidden', $failure['error_code'] );
			self::assertIsString( $failure['error_message'] );
			self::assertSame( 0, DelegatedPermissions::forbidden( -2 )['post_id'] );
		}

		public function test_access_profile_is_read_only_and_permission_gated(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			Abilities::register_abilities();
			$profile = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/get-access-profile'];

			self::assertSame( array( Abilities::class, 'get_access_profile' ), $profile['execute_callback'] );
			self::assertSame( array( Abilities::class, 'can_get_status' ), $profile['permission_callback'] );
			self::assertTrue( $profile['meta']['annotations']['readonly'] );
			self::assertFalse( $profile['meta']['annotations']['destructive'] );
			self::assertArrayNotHasKey( 'input_schema', $profile );
			self::assertContains( 'success', $profile['output_schema']['required'] );
			self::assertSame( 'object', $profile['output_schema']['properties']['capabilities']['type'] );
		}

		public function test_site_describe_is_read_only_and_uses_the_live_user(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			Abilities::register_abilities();
			$site = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/site-describe'];

			self::assertSame( array( Abilities::class, 'site_describe' ), $site['execute_callback'] );
			self::assertSame( array( Abilities::class, 'can_get_status' ), $site['permission_callback'] );
			self::assertTrue( $site['meta']['annotations']['readonly'] );
			self::assertFalse( $site['meta']['annotations']['destructive'] );
			self::assertArrayHasKey( 'site_id', $site['output_schema']['properties'] );
			self::assertArrayHasKey( 'aliases_verified', $site['output_schema']['properties'] );
			self::assertContains( 'site_id', $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/get-status']['output_schema']['required'] );
		}

		public function test_update_self_requires_site_and_one_time_approval(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			Abilities::register_abilities();
			$schema = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/update-self']['input_schema'];

			self::assertSame( array( 'expected_site_id', 'expected_version', 'approval_id' ), $schema['required'] );
			self::assertFalse( $schema['additionalProperties'] );
			self::assertSame( '^[a-f0-9]{64}$', $schema['properties']['expected_site_id']['pattern'] );
			self::assertSame( '^[a-f0-9]{32}$', $schema['properties']['approval_id']['pattern'] );
		}

		public function test_self_updater_retains_explicit_update_plugins_guard(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			Abilities::register_abilities();

			$update = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/update-self'];
			self::assertSame( array( Abilities::class, 'can_update_self' ), $update['permission_callback'] );
			self::assertFalse( $update['meta']['annotations']['readonly'] );
			self::assertTrue( $update['meta']['annotations']['destructive'] );
		}
	}
}
