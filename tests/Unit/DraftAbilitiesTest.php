<?php
/**
 * Draft-only MCP registration and authorization contracts.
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
	use CodeLearner\Divi5WooCommerceMCP\WordPress\DraftAbilities;
	use PHPUnit\Framework\TestCase;

	final class DraftAbilitiesTest extends TestCase {
		public function test_draft_operations_expose_only_post_page_read_and_reversible_draft_writes(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			DraftAbilities::register_abilities();

			$expected = array(
				'wp-list-drafts'  => true,
				'wp-read-draft'   => true,
				'wp-create-draft' => false,
				'wp-update-draft' => false,
			);

			foreach ( $expected as $suffix => $is_readonly ) {
				$ability = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/' . $suffix];
				self::assertSame( $is_readonly, $ability['meta']['annotations']['readonly'] );
				self::assertFalse( $ability['meta']['annotations']['destructive'] );
				self::assertSame( $is_readonly, $ability['meta']['annotations']['idempotent'] );
				self::assertFalse( $ability['input_schema']['additionalProperties'] );
				self::assertContains( 'expected_site_id', $ability['input_schema']['required'] );
				self::assertSame( '^[a-f0-9]{64}$', $ability['input_schema']['properties']['expected_site_id']['pattern'] );
			}

			foreach ( $GLOBALS['divi5_test_registered_abilities'] as $name => $definition ) {
				self::assertStringNotContainsString( 'publish', $name );
				self::assertStringNotContainsString( 'trash', $name );
				self::assertStringNotContainsString( 'delete', $name );
			}
		}

		public function test_create_and_update_require_exact_type_content_and_concurrency_token(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			DraftAbilities::register_abilities();

			$create = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/wp-create-draft']['input_schema'];
			$update = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/wp-update-draft']['input_schema'];

			self::assertSame( array( 'expected_site_id', 'post_type', 'title', 'content' ), $create['required'] );
			self::assertSame( array( 'post', 'page' ), $create['properties']['post_type']['enum'] );
			self::assertSame( array( 'expected_site_id', 'post_id', 'expected_etag', 'title', 'content' ), $update['required'] );
			self::assertSame( '^[a-f0-9]{64}$', $update['properties']['expected_etag']['pattern'] );
			self::assertSame( 262144, $update['properties']['content']['maxLength'] );
			self::assertSame( 50, $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/wp-list-drafts']['input_schema']['properties']['limit']['maximum'] );
		}

		public function test_direct_draft_callbacks_fail_without_a_real_wordpress_user(): void {
			$site = array( 'expected_site_id' => str_repeat( 'a', 64 ) );
			self::assertFalse( DraftAbilities::can_list( array_merge( $site, array( 'post_type' => 'page' ) ) ) );
			self::assertFalse( DraftAbilities::can_read( array_merge( $site, array( 'post_id' => 1 ) ) ) );
			self::assertFalse( DraftAbilities::can_update( array_merge( $site, array( 'post_id' => 1 ) ) ) );
			self::assertFalse( DraftAbilities::can_create( array_merge( $site, array( 'post_type' => 'post' ) ) ) );
			self::assertSame( 'forbidden_or_site_mismatch', DraftAbilities::read_draft( array_merge( $site, array( 'post_id' => 1 ) ) )['error_code'] );
			self::assertSame( 'forbidden_or_site_mismatch', DraftAbilities::update_draft( array_merge( $site, array( 'post_id' => 1 ) ) )['error_code'] );
			self::assertSame( 'forbidden_or_site_mismatch', DraftAbilities::create_draft( array_merge( $site, array( 'post_type' => 'post' ) ) )['error_code'] );
		}
	}
}
