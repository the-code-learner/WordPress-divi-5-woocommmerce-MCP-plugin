<?php
/**
 * Local audit minimization and security regression contracts.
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
	use CodeLearner\Divi5WooCommerceMCP\Audit\Abilities;
	use CodeLearner\Divi5WooCommerceMCP\Audit\Store;
	use PHPUnit\Framework\TestCase;

	final class AuditStoreTest extends TestCase {
		public function test_allowlist_drops_tokens_secrets_payloads_and_spoofed_identity(): void {
			$raw = array(
				'user_id'                => 1000000,
				'site_id'                => str_repeat( 'f', 64 ),
				'authorization'          => 'Bearer secret-token',
				'access_token'           => 'private-oauth-secret',
				'password'               => 'definitely-not-persisted',
				'request_body'           => '{"customer":"private data"}',
				'prompt'                 => 'confidential content',
				'api_key'                => 'abc123',
				'error_message'          => 'Credentials are here',
				'expected_version'       => '1.3.0-beta.2',
				'current_version'        => '1.3.0',
				'state'                  => 'approved',
				'success'                => false,
				'github_updates_enabled' => true,
			);

			self::assertSame(
				array(
					'success'                => false,
					'github_updates_enabled' => true,
					'current_version'        => '1.3.0',
					'expected_version'       => '1.3.0-beta.2',
					'state'                  => 'approved',
				),
				Store::sanitize_context( $raw )
			);

			$json = json_encode( Store::sanitize_context( $raw ) );
			self::assertStringNotContainsString( 'secret', $json );
			self::assertStringNotContainsString( 'customer', $json );
			self::assertStringNotContainsString( 'user_id', $json );
			self::assertStringNotContainsString( 'site_id', $json );
		}

		public function test_context_rejects_unbounded_or_structured_error_fields(): void {
			$raw = array(
				'success'           => 'true',
				'update_available'  => array( 'secret' ),
				'error_code'        => str_repeat( 'x', 500 ),
				'release_channel'   => 'latest; DROP TABLE',
				'source'            => 'http://example.test?token=abc',
				'state'             => 'unapproved',
				'installed_version' => '1.2.3<script>',
				'expected_version'  => '999.1.1',
			);

			self::assertSame(
				array( 'expected_version' => '999.1.1' ),
				Store::sanitize_context( $raw )
			);
		}

		public function test_audit_reader_never_allows_unauthenticated_direct_callback(): void {
			$site = array( 'expected_site_id' => str_repeat( 'a', 64 ) );

			self::assertFalse( Abilities::can_read( $site ) );
			self::assertSame( 'forbidden', Abilities::list_events( $site )['error_code'] );
			self::assertSame( 'forbidden', Abilities::list_events( array() )['error_code'] );
		}

		public function test_audit_ability_schema_is_read_only_bounded_and_site_required(): void {
			$GLOBALS['divi5_test_registered_abilities'] = array();
			Abilities::register_abilities();

			$ability = $GLOBALS['divi5_test_registered_abilities']['divi5-woocommerce-mcp/audit-list'];
			$schema  = $ability['input_schema'];

			self::assertSame( array( Abilities::class, 'can_read' ), $ability['permission_callback'] );
			self::assertTrue( $ability['meta']['annotations']['readonly'] );
			self::assertFalse( $ability['meta']['annotations']['destructive'] );
			self::assertTrue( $ability['meta']['annotations']['idempotent'] );
			self::assertSame( array( 'expected_site_id' ), $schema['required'] );
			self::assertFalse( $schema['additionalProperties'] );
			self::assertSame( 100, $schema['properties']['limit']['maximum'] );
			self::assertSame( 1, $schema['properties']['before_id']['minimum'] );
		}

		public function test_retention_and_schema_constants_do_not_vary_by_request(): void {
			self::assertSame( 30, Store::RETENTION_DAYS );
			self::assertSame( 'mcp_bridge_audit_cleanup', Store::CLEANUP_HOOK );
			self::assertSame( 'mcp_bridge_audit_schema_version', Store::OPTION_SCHEMA );
		}
	}
}
