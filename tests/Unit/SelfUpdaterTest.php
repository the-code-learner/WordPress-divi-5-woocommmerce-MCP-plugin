<?php
/**
 * MCP self updater tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Updates\SelfUpdater;
use PHPUnit\Framework\TestCase;

final class SelfUpdaterTest extends TestCase {
	public function test_expected_version_is_compare_and_swap_guard(): void {
		self::assertTrue( SelfUpdater::expected_version_matches( '0.1.3', '0.1.3' ) );
		self::assertFalse( SelfUpdater::expected_version_matches( '0.1.2', '0.1.3' ) );
		self::assertFalse( SelfUpdater::expected_version_matches( '', '0.1.3' ) );
		self::assertFalse( SelfUpdater::expected_version_matches( '0.1.3-beta.1', '0.1.3' ) );
	}

	public function test_valid_candidate_targets_current_plugin_and_exact_asset(): void {
		$update = (object) array(
			'version'      => '0.1.3',
			'filename'     => 'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php',
			'download_url' => 'https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/download/v0.1.3/mcp-bridge-for-divi-woocommerce.zip',
		);

		self::assertSame(
			'',
			SelfUpdater::validate_candidate(
				$update,
				'0.1.2',
				'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php'
			)
		);
	}

	public function test_candidate_rejects_other_plugin_path(): void {
		$update = (object) array(
			'version'      => '0.1.3',
			'filename'     => 'other-plugin/other-plugin.php',
			'download_url' => 'https://github.com/example/repo/releases/download/v0.1.3/mcp-bridge-for-divi-woocommerce.zip',
		);

		self::assertSame(
			'invalid_plugin_target',
			SelfUpdater::validate_candidate(
				$update,
				'0.1.2',
				'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php'
			)
		);
	}

	public function test_candidate_rejects_prerelease_and_downgrade(): void {
		$prerelease = (object) array(
			'version'      => '0.1.3-beta.1',
			'filename'     => 'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php',
			'download_url' => 'https://github.com/example/repo/releases/download/v0.1.3-beta.1/mcp-bridge-for-divi-woocommerce.zip',
		);
		$downgrade  = (object) array(
			'version'      => '0.1.1',
			'filename'     => 'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php',
			'download_url' => 'https://github.com/example/repo/releases/download/v0.1.1/mcp-bridge-for-divi-woocommerce.zip',
		);

		self::assertSame(
			'prerelease_not_allowed',
			SelfUpdater::validate_candidate(
				$prerelease,
				'0.1.2',
				'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php'
			)
		);
		self::assertSame(
			'no_update_available',
			SelfUpdater::validate_candidate(
				$downgrade,
				'0.1.2',
				'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php'
			)
		);
	}


	public function test_explicit_latest_channel_can_accept_beta_without_bypassing_version_guard(): void {
		$beta = (object) array(
			'version'      => '1.4.0-beta.1',
			'filename'     => 'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php',
			'download_url' => 'https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/download/v1.4.0-beta.1/mcp-bridge-for-divi-woocommerce.zip',
		);
		$basename = 'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php';
		self::assertSame( 'prerelease_not_allowed', SelfUpdater::validate_candidate( $beta, '1.3.0', $basename, 'stable' ) );
		self::assertSame( '', SelfUpdater::validate_candidate( $beta, '1.3.0', $basename, 'latest' ) );
		self::assertTrue( SelfUpdater::expected_version_matches( '1.4.0-beta.1', '1.4.0-beta.1' ) );
		self::assertFalse( SelfUpdater::expected_version_matches( '1.4.0-beta.2', '1.4.0-beta.1' ) );
		$beta->download_url = 'https://attacker.example/releases/download/v1.4.0-beta.1/mcp-bridge-for-divi-woocommerce.zip';
		self::assertSame( 'invalid_update_source', SelfUpdater::validate_candidate( $beta, '1.3.0', $basename, 'latest' ) );
	}

	public function test_candidate_rejects_arbitrary_package_name(): void {
		$update = (object) array(
			'version'      => '0.1.3',
			'filename'     => 'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php',
			'download_url' => 'https://example.test/releases/arbitrary-package.zip',
		);

		self::assertSame(
			'invalid_update_source',
			SelfUpdater::validate_candidate(
				$update,
				'0.1.2',
				'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php'
			)
		);
	}
	public function test_single_plugin_upgrader_only_accepts_wordpress_true_result(): void {
		$method = new \ReflectionMethod( SelfUpdater::class, 'single_plugin_upgrade_succeeded' );
		$method->setAccessible( true );
		self::assertTrue( $method->invoke( null, true ) );
		foreach ( array( false, null, array(), array( 'plugin' => true ), 1, 'true' ) as $failed ) {
			self::assertFalse( $method->invoke( null, $failed ) );
		}
	}

}
