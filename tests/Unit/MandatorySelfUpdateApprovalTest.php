<?php
/**
 * Mandatory human approval across modern and legacy MCP update interfaces.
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
	use CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities as WordPressAbilities;
	use CodeLearner\Divi5WooCommerceMCP\WordPress\UpdateApprovalAbilities;
	use PHPUnit\Framework\TestCase;

	final class MandatorySelfUpdateApprovalTest extends TestCase {
		public function test_legacy_and_approved_update_abilities_require_identical_approval_preconditions(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			WordPressAbilities::register_abilities();
			UpdateApprovalAbilities::register_abilities();

			$legacy = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/update-self'];
			$modern = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/update-self-approved'];

			foreach ( array( $legacy, $modern ) as $ability ) {
				$schema = $ability['input_schema'];

				self::assertSame(
					array( 'expected_site_id', 'expected_version', 'approval_id' ),
					$schema['required']
				);
				self::assertFalse( $schema['additionalProperties'] );
				self::assertSame( '^[a-f0-9]{64}$', $schema['properties']['expected_site_id']['pattern'] );
				self::assertSame( '^[a-f0-9]{32}$', $schema['properties']['approval_id']['pattern'] );
				self::assertTrue( $ability['meta']['annotations']['destructive'] );
				self::assertFalse( $ability['meta']['annotations']['readonly'] );
				self::assertFalse( $ability['meta']['annotations']['idempotent'] );
			}

			self::assertSame( array( WordPressAbilities::class, 'can_update_self' ), $legacy['permission_callback'] );
			self::assertSame( array( UpdateApprovalAbilities::class, 'can_update' ), $modern['permission_callback'] );
		}

		public function test_approval_request_does_not_itself_grant_update_permission(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			UpdateApprovalAbilities::register_abilities();

			$request = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/request-self-update-approval'];
			$status  = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/get-self-update-approval'];

			self::assertSame( array( 'expected_site_id', 'expected_version' ), $request['input_schema']['required'] );
			self::assertFalse( $request['meta']['annotations']['destructive'] );
			self::assertTrue( $status['meta']['annotations']['readonly'] );
		}
	}
}
