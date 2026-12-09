<?php
/**
 * GitHub updater tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Updates\GitHubUpdater;
use PHPUnit\Framework\TestCase;

final class GitHubUpdaterTest extends TestCase {
	public function test_update_detection_is_release_only(): void {
		$release = static function (): string {
			return 'release';
		};
		$tag = static function (): string {
			return 'tag';
		};
		$branch = static function (): string {
			return 'branch';
		};

		$filtered = GitHubUpdater::filter_update_detection_strategies(
			array(
				'latest_release' => $release,
				'latest_tag'     => $tag,
				'branch'         => $branch,
			)
		);

		self::assertSame( array( 'latest_release' => array( GitHubUpdater::class, 'get_highest_version_release' ) ), $filtered );
	}

	public function test_update_detection_has_no_fallback_without_release_strategy(): void {
		$filtered = GitHubUpdater::filter_update_detection_strategies(
			array(
				'latest_tag' => static function (): string {
					return 'tag';
				},
				'branch'     => static function (): string {
					return 'branch';
				},
			)
		);

		self::assertSame( array(), $filtered );
	}


	public function test_release_filter_requires_our_tag_asset_and_matching_prerelease_flag(): void {
		$base = 'https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/download/';
		$asset = static function ( string $version ) use ( $base ): object {
			return (object) array(
				'name'                 => 'mcp-bridge-for-divi-woocommerce.zip',
				'browser_download_url' => $base . 'v' . $version . '/mcp-bridge-for-divi-woocommerce.zip',
			);
		};
		$release = (object) array( 'tag_name' => 'v1.3.0', 'prerelease' => false, 'draft' => false, 'assets' => array( $asset( '1.3.0' ) ) );
		self::assertTrue( GitHubUpdater::is_eligible_release( '1.3.0', $release ) );
		$beta = (object) array( 'tag_name' => 'v1.4.0-beta.1', 'prerelease' => true, 'draft' => false, 'assets' => array( $asset( '1.4.0-beta.1' ) ) );
		self::assertTrue( GitHubUpdater::is_eligible_release( '1.4.0-beta.1', $beta ) );

		$beta->prerelease = false;
		self::assertFalse( GitHubUpdater::is_eligible_release( '1.4.0-beta.1', $beta ) );
		$beta->prerelease = true;
		$beta->assets = array();
		self::assertFalse( GitHubUpdater::is_eligible_release( '1.4.0-beta.1', $beta ) );

		$release->tag_name = 'ci-divi-5.20.1';
		self::assertFalse( GitHubUpdater::is_eligible_release( '1.3.0', $release ) );
		$release->tag_name = 'v1.3.0';
		$release->assets = array( (object) array( 'name' => 'mcp-bridge-for-divi-woocommerce.zip', 'browser_download_url' => 'https://evil.example/plugin.zip' ) );
		self::assertFalse( GitHubUpdater::is_eligible_release( '1.3.0', $release ) );
	}

	public function test_release_selection_uses_semantic_versions_not_lexical_tag_order(): void {
		$base = 'https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/download/';
		$make = static function ( string $version ) use ( $base ): object {
			return (object) array(
				'tag_name'   => 'v' . $version,
				'prerelease' => false !== strpos( $version, '-beta.' ),
				'draft'      => false,
				'assets'     => array(
					(object) array(
						'name'                 => 'mcp-bridge-for-divi-woocommerce.zip',
						'browser_download_url' => $base . 'v' . $version . '/mcp-bridge-for-divi-woocommerce.zip',
					),
				),
			);
		};
		$beta9  = $make( '1.4.0-beta.9' );
		$beta2  = $make( '1.4.0-beta.2' );
		$beta10 = $make( '1.4.0-beta.10' );
		$stable = $make( '1.3.0' );
		$releases = array( $beta9, $beta2, $beta10, $stable );
		self::assertSame( $beta10, GitHubUpdater::select_highest_eligible_release( $releases, 'latest' ) );
		self::assertSame( $stable, GitHubUpdater::select_highest_eligible_release( $releases, 'stable' ) );

		$beta90 = $make( '1.4.0-beta.90' );
		$bad    = $make( '1.4.0-beta.999' );
		$bad->assets[0]->browser_download_url = 'https://evil.example/unsafe.zip';
		$releases = array( $beta9, $bad, $beta90, $beta2, $beta10, $stable );
		self::assertSame( $beta90, GitHubUpdater::select_highest_eligible_release( $releases, 'latest' ) );
		self::assertSame( $stable, GitHubUpdater::select_highest_eligible_release( $releases, 'stable' ) );
		self::assertNull( GitHubUpdater::select_highest_eligible_release( array( $bad ), 'latest' ) );
	}

	public function test_versions_are_strict_stable_or_numbered_beta(): void {
		self::assertTrue( GitHubUpdater::is_supported_version( '1.3.0' ) );
		self::assertTrue( GitHubUpdater::is_supported_version( '1.4.0-beta.2' ) );
		foreach ( array( 'v1.3.0', '1.4.0-rc.1', '1.4.0-beta.0', '1.4.0-beta', '1.4.0-preview.2', 'ci-divi-5.20.1' ) as $bad ) {
			self::assertFalse( GitHubUpdater::is_supported_version( $bad ) );
		}
	}

	public function test_only_exact_distribution_asset_name_is_accepted(): void {
		self::assertTrue(
			GitHubUpdater::is_release_asset_url(
				'https://github.com/the-code-learner/WordPress-divi-5-woocommmerce-MCP-plugin/releases/download/v0.1.3/mcp-bridge-for-divi-woocommerce.zip'
			)
		);
		self::assertFalse(
			GitHubUpdater::is_release_asset_url(
				'https://example.test/releases/plugin.zip'
			)
		);
		self::assertFalse(
			GitHubUpdater::is_release_asset_url(
				'https://example.test/releases/mcp-bridge-for-divi-woocommerce-beta.zip'
			)
		);
	}
}
