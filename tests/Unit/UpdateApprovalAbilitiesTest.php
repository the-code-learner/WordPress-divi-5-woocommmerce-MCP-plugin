<?php
/**
 * Two-phase approval Ability registration and fail-closed unit tests.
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
	use CodeLearner\Divi5WooCommerceMCP\Security\UpdateApproval;
	use CodeLearner\Divi5WooCommerceMCP\WordPress\UpdateApprovalAbilities;
	use PHPUnit\Framework\TestCase;

	final class UpdateApprovalAbilitiesTest extends TestCase {
		public function test_request_and_approved_execution_require_live_user_permission(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			UpdateApprovalAbilities::register_abilities();

			$request = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/request-self-update-approval'];
			$status  = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/get-self-update-approval'];
			$update  = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/update-self-approved'];

			self::assertSame( array( UpdateApprovalAbilities::class, 'can_update' ), $request['permission_callback'] );
			self::assertSame( array( UpdateApprovalAbilities::class, 'can_update' ), $status['permission_callback'] );
			self::assertSame( array( UpdateApprovalAbilities::class, 'can_update' ), $update['permission_callback'] );
			self::assertFalse( $request['meta']['annotations']['readonly'] );
			self::assertFalse( $request['meta']['annotations']['destructive'] );
			self::assertTrue( $status['meta']['annotations']['readonly'] );
			self::assertTrue( $update['meta']['annotations']['destructive'] );
			self::assertFalse( $update['meta']['annotations']['idempotent'] );
		}

		public function test_approved_update_requires_all_expected_inputs_and_no_unexpected_properties(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			UpdateApprovalAbilities::register_abilities();

			$registration = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/update-self-approved'];
			$schema       = $registration['input_schema'];

			self::assertSame( array( 'expected_site_id', 'expected_version', 'approval_id' ), $schema['required'] );
			self::assertFalse( $schema['additionalProperties'] );
			self::assertSame( '^[a-f0-9]{64}$', $schema['properties']['expected_site_id']['pattern'] );
			self::assertSame( '^[a-f0-9]{32}$', $schema['properties']['approval_id']['pattern'] );
			self::assertSame(
				array( 'expected_site_id', 'expected_version' ),
				$GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/request-self-update-approval']['input_schema']['required']
			);
		}

		public function test_non_wordpress_direct_callbacks_cannot_request_or_execute_an_update(): void {
			self::assertFalse( UpdateApprovalAbilities::can_update() );
			self::assertSame(
				'forbidden',
				UpdateApprovalAbilities::request_update( array() )['error_code']
			);
			self::assertSame(
				'forbidden',
				UpdateApprovalAbilities::update_approved( array() )['error_code']
			);
			self::assertSame(
				'forbidden',
				UpdateApprovalAbilities::get_approval( array() )['error_code']
			);
		}

		public function test_ids_are_strict_lowercase_128_bit_hex(): void {
			self::assertTrue( UpdateApproval::valid_id( str_repeat( 'a', 32 ) ) );
			self::assertFalse( UpdateApproval::valid_id( str_repeat( 'a', 31 ) ) );
			self::assertFalse( UpdateApproval::valid_id( strtoupper( str_repeat( 'a', 32 ) ) ) );
			self::assertFalse( UpdateApproval::valid_id( str_repeat( 'z', 32 ) ) );
		}
	}
}
