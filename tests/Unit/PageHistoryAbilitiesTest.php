<?php
/**
 * Divi full-page history MCP registration contract tests.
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
	use CodeLearner\Divi5WooCommerceMCP\Divi\PageHistoryAbilities;
	use PHPUnit\Framework\TestCase;

	final class PageHistoryAbilitiesTest extends TestCase {
		/** @var array<string, array<string, mixed>> */
		private array $registered;

		protected function setUp(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			PageHistoryAbilities::register_abilities();
			$this->registered = $GLOBALS['divi5_test_registered_abilities'];
		}

		public function test_six_tools_use_exact_post_identity_and_correct_write_annotations(): void {
			$names = array(
				'divi-history-list',
				'divi-history-get',
				'divi-history-diff',
				'divi-history-preview',
				'divi-history-image-preview',
				'divi-history-restore',
			);
			foreach ( $names as $name ) {
				$ability = $this->registered['divi5-woocommerce-mcp/' . $name];
				$schema = $ability['input_schema'];
				self::assertSame( array( 'post_id' ), array_slice( $schema['required'], 0, 1 ) );
				self::assertFalse( $schema['additionalProperties'] );
				self::assertTrue( $ability['meta']['mcp']['public'] );
				self::assertSame( 'integer', $schema['properties']['post_id']['type'] );
				$write = 'divi-history-restore' === $name;
				self::assertSame( ! $write, $ability['meta']['annotations']['readonly'] );
				self::assertSame( $write, $ability['meta']['annotations']['destructive'] );
			}
		}

		public function test_restore_is_copy_commit_gated_by_both_live_hashes(): void {
			$schema = $this->registered['divi5-woocommerce-mcp/divi-history-restore']['input_schema'];
			self::assertSame(
				array( 'post_id', 'revision_ref', 'expected_document_token', 'expected_fields_sha' ),
				$schema['required']
			);
			self::assertSame( '^(snap|wp):[1-9][0-9]*$', $schema['properties']['revision_ref']['pattern'] );
			self::assertSame( '^[a-f0-9]{64}$', $schema['properties']['expected_document_token']['pattern'] );
			self::assertSame( '^[a-f0-9]{64}$', $schema['properties']['expected_fields_sha']['pattern'] );
			self::assertFalse( $schema['additionalProperties'] );
		}

		public function test_version_get_is_readonly_and_content_is_opt_in(): void {
			$get = $this->registered['divi5-woocommerce-mcp/divi-history-get'];
			self::assertTrue( $get['meta']['annotations']['readonly'] );
			self::assertFalse( $get['input_schema']['properties']['include_content']['default'] );
			self::assertSame( 50, $this->registered['divi5-woocommerce-mcp/divi-history-list']['input_schema']['properties']['limit']['maximum'] );
			self::assertSame( 'integer', $this->registered['divi5-woocommerce-mcp/divi-history-list']['input_schema']['properties']['before_id']['type'] );
		}

		public function test_historical_image_preview_is_bounded_and_not_a_browser_tool(): void {
			$ability = $this->registered['divi5-woocommerce-mcp/divi-history-image-preview'];
			$schema  = $ability['input_schema'];
			self::assertSame( array( 'post_id', 'revision_ref' ), $schema['required'] );
			self::assertSame( 240, $schema['properties']['width']['minimum'] );
			self::assertSame( 1600, $schema['properties']['width']['maximum'] );
			self::assertSame( 320, $schema['properties']['height']['minimum'] );
			self::assertSame( 1200, $schema['properties']['height']['maximum'] );
			self::assertSame( array( 'php', 'go' ), $schema['properties']['engine']['enum'] );
			self::assertSame( 'php', $schema['properties']['engine']['default'] );
			self::assertSame( 'string', $schema['properties']['engine']['type'] );
			self::assertFalse( $schema['additionalProperties'] );
			self::assertTrue( $ability['meta']['annotations']['readonly'] );
			self::assertFalse( $ability['meta']['annotations']['destructive'] );
			self::assertSame( array( PageHistoryAbilities::class, 'image_preview' ), $ability['execute_callback'] );
		}

		public function test_unauthenticated_direct_callbacks_fail_closed(): void {
			$input = array( 'post_id' => 99999, 'revision_ref' => 'snap:1' );
			self::assertFalse( PageHistoryAbilities::can_read( $input ) );
			self::assertFalse( PageHistoryAbilities::listing( $input )['success'] );
			self::assertFalse( PageHistoryAbilities::get( $input )['success'] );
			self::assertFalse( PageHistoryAbilities::diff( $input )['success'] );
			self::assertFalse( PageHistoryAbilities::image_preview( $input )['success'] );
		}
	}
}
