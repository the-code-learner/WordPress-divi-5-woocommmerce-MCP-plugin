<?php
/**
 * Generic runtime bridge ability registration tests.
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
		/** @param array<string, mixed> $definition Ability definition. */
		function wp_register_ability( string $name, array $definition ): void {
			$GLOBALS['divi5_test_registered_abilities'][ $name ] = $definition;
		}
	}
}

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit {
	use CodeLearner\Divi5WooCommerceMCP\Divi\RuntimeBridgeAbilities;
	use PHPUnit\Framework\TestCase;

	final class RuntimeBridgeAbilitiesRegistrationTest extends TestCase {
		/** @var array<string, array<string, mixed>> */
		private array $abilities = array();

		protected function setUp(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			RuntimeBridgeAbilities::register_abilities();
			$this->abilities = $GLOBALS['divi5_test_registered_abilities'];
		}

		public function test_registers_generic_runtime_surface(): void {
			$expected = array(
				'divi5-woocommerce-mcp/divi-runtime-list-registries',
				'divi5-woocommerce-mcp/divi-runtime-describe-registry',
				'divi5-woocommerce-mcp/divi-document-native-validate',
				'divi5-woocommerce-mcp/divi-document-native-mutate',
				'divi5-woocommerce-mcp/divi-screenshot',
				'divi5-woocommerce-mcp/divi-screenshot-history',
				'divi5-woocommerce-mcp/divi-screenshot-external-start',
				'divi5-woocommerce-mcp/divi-qemu-async-preflight-start',
				'divi5-woocommerce-mcp/divi-qemu-async-preflight-status',
				'divi5-woocommerce-mcp/divi-render',
			);

			foreach ( $expected as $ability_name ) {
				self::assertArrayHasKey( $ability_name, $this->abilities );
				self::assertTrue( $this->abilities[ $ability_name ]['meta']['mcp']['public'] );
			}
		}

		public function test_external_capture_is_separate_and_bounded(): void {
			$external = $this->abilities['divi5-woocommerce-mcp/divi-screenshot-external-start'];
			$schema   = $external['input_schema'];
			self::assertSame( array( 'url', 'preset' ), $schema['required'] );
			self::assertFalse( $schema['additionalProperties'] );
			self::assertArrayNotHasKey( 'post_id', $schema['properties'] );
			self::assertNotContains( 'custom', $schema['properties']['preset']['enum'] );
			self::assertFalse( $external['meta']['annotations']['readonly'] );
			self::assertArrayNotHasKey( 'url', $this->abilities['divi5-woocommerce-mcp/divi-screenshot-start']['input_schema']['properties'] );
		}

		public function test_native_mutation_schema_exposes_generic_operations(): void {
			$schema = $this->abilities['divi5-woocommerce-mcp/divi-document-native-mutate']['input_schema'];
			$ops    = $schema['properties']['operations']['items']['properties']['op']['enum'];

			self::assertSame( array( 'post_id', 'document_token', 'operations' ), $schema['required'] );
			self::assertContains( 'set', $ops );
			self::assertContains( 'unset', $ops );
			self::assertContains( 'attribute', $ops );
			self::assertContains( 'responsive', $ops );
			self::assertContains( 'state', $ops );
			self::assertContains( 'preset', $ops );
		}

		public function test_screenshot_schema_exposes_arbitrary_viewport_and_is_readonly(): void {
			$ability = $this->abilities['divi5-woocommerce-mcp/divi-screenshot'];
			$schema  = $ability['input_schema'];

			self::assertSame( array( 'post_id' ), $schema['required'] );
			self::assertSame( array( 'custom', 'mobile_screen', 'laptop_screen', 'mobile_full_page', 'laptop_full_page' ), $schema['properties']['preset']['enum'] );
			self::assertSame( $schema['properties']['preset'], $this->abilities['divi5-woocommerce-mcp/divi-screenshot-start']['input_schema']['properties']['preset'] );
			self::assertSame( $schema['properties']['anchor'], $this->abilities['divi5-woocommerce-mcp/divi-screenshot-start']['input_schema']['properties']['anchor'] );
			self::assertSame( 129, $schema['properties']['anchor']['maxLength'] );
			self::assertFalse( $schema['additionalProperties'] );
			self::assertSame( 240, $schema['properties']['width']['minimum'] );
			self::assertSame( 4096, $schema['properties']['width']['maximum'] );
			self::assertTrue( $schema['properties']['full_page']['default'] );
			self::assertSame( array( 'png', 'jpeg' ), $schema['properties']['format']['enum'] );
			self::assertSame( 'png', $schema['properties']['format']['default'] );
			self::assertSame( 'boolean', $schema['properties']['javascript']['type'] );
			self::assertTrue( $schema['properties']['javascript']['default'] );
			self::assertTrue( $ability['meta']['annotations']['readonly'] );
			self::assertFalse( $ability['meta']['annotations']['destructive'] );
		}

		public function test_async_preflight_has_admin_callback_and_fixed_job_id_schema(): void {
			$start = $this->abilities['divi5-woocommerce-mcp/divi-qemu-async-preflight-start'];
			$status = $this->abilities['divi5-woocommerce-mcp/divi-qemu-async-preflight-status'];
			self::assertSame(
				array( RuntimeBridgeAbilities::class, 'can_run_async_preflight' ),
				$start['permission_callback']
			);
			self::assertSame( $start['permission_callback'], $status['permission_callback'] );
			self::assertSame( array( 'job_id' ), $status['input_schema']['required'] );
			self::assertFalse( $start['meta']['annotations']['readonly'] );
			self::assertFalse( $start['meta']['annotations']['destructive'] );
			self::assertTrue( $status['meta']['annotations']['readonly'] );
			self::assertFalse( $status['meta']['annotations']['destructive'] );
			self::assertFalse( $start['input_schema']['additionalProperties'] );
			self::assertFalse( $status['input_schema']['additionalProperties'] );
			self::assertSame( '^[a-f0-9]{32}$', $status['input_schema']['properties']['job_id']['pattern'] );
		}

		public function test_native_validation_is_readonly_and_native_mutation_is_destructive(): void {
			$validate = $this->abilities['divi5-woocommerce-mcp/divi-document-native-validate'];
			$mutate   = $this->abilities['divi5-woocommerce-mcp/divi-document-native-mutate'];

			self::assertTrue( $validate['meta']['annotations']['readonly'] );
			self::assertFalse( $validate['meta']['annotations']['destructive'] );
			self::assertFalse( $mutate['meta']['annotations']['readonly'] );
			self::assertTrue( $mutate['meta']['annotations']['destructive'] );
		}
	}
}
