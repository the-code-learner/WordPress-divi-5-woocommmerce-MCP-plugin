<?php
/**
 * Beta version display and deny-only personal WordPress permission policies.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Security\PermissionPolicy;
use CodeLearner\Divi5WooCommerceMCP\Version;
use PHPUnit\Framework\TestCase;

final class PersonalPermissionPolicyTest extends TestCase {
	public function test_installed_beta_number_is_distinct_from_selected_update_channel(): void {
		self::assertMatchesRegularExpression( '/^1\.4\.0-beta\.[1-9][0-9]*$/D', Version::NUMBER );
		self::assertSame( 'beta', Version::release_type() );
		self::assertSame( (int) substr( Version::NUMBER, strlen( '1.4.0-beta.' ) ), Version::beta_number() );
		self::assertSame( 'stable', Version::release_type( '1.3.0' ) );
		self::assertNull( Version::beta_number( '1.3.0' ) );
		self::assertSame( 'beta', Version::release_type( '2.0.0-beta.23' ) );
		self::assertSame( 23, Version::beta_number( '2.0.0-beta.23' ) );
	}

	public function test_policy_defaults_fail_closed_when_corrupt_but_valid_inherit_is_explicit(): void {
		$malformed = array(
			null,
			false,
			'mode=inherit',
			array(),
			array( 'mode' => 'unknown', 'allowed' => array( 'manage_options' ) ),
		);

		foreach ( $malformed as $raw ) {
			$policy = PermissionPolicy::normalize( $raw );
			self::assertSame( PermissionPolicy::MODE_RESTRICTED, $policy['mode'] );
			self::assertSame( array(), $policy['allowed'] );
		}

		self::assertSame(
			array( 'mode' => 'inherit', 'allowed' => array() ),
			PermissionPolicy::normalize( array( 'mode' => 'inherit', 'allowed' => array( 'update_plugins' ) ) )
		);
	}

	public function test_restricted_policy_keeps_only_known_unique_capabilities(): void {
		$actual = PermissionPolicy::normalize(
			array(
				'mode'    => 'restricted',
				'allowed' => array(
					'read',
					'edit_posts',
					'read',
					'manage_options',
					'edit_posts',
					'unknown_capability',
					'read,update_plugins',
					17,
					array( 'update_core' ),
					'update_themes',
				),
			)
		);

		self::assertSame( 'restricted', $actual['mode'] );
		self::assertSame(
			array( 'read', 'edit_posts', 'manage_options', 'update_themes' ),
			$actual['allowed']
		);
		self::assertNotContains( 'update_core', $actual['allowed'] );
	}

	public function test_supported_capabilities_are_unique_and_include_essential_bridge_areas(): void {
		$caps = PermissionPolicy::capabilities();
		self::assertSame( $caps, array_values( array_unique( $caps ) ) );

		foreach ( array(
			'read', 'edit_posts', 'edit_pages', 'edit_others_posts',
			'upload_files', 'unfiltered_html', 'manage_woocommerce',
			'edit_products', 'manage_options', 'update_plugins',
			'update_core', 'update_themes',
		) as $cap ) {
			self::assertContains( $cap, $caps );
		}
	}
}
