<?php
/**
 * Published GitHub plugin release documentation invariants.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Version;
use PHPUnit\Framework\TestCase;

final class ReleaseHistoryTest extends TestCase {
	public function test_published_releases_are_complete_and_in_true_chronological_order(): void {
		$root = dirname( __DIR__, 2 );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test reads trusted local repository documentation.
		$inventory = file_get_contents( $root . '/docs/release-history.md' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test reads trusted local repository documentation.
		$readme = file_get_contents( $root . '/readme.txt' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test reads trusted local repository documentation.
		$changelog = file_get_contents( $root . '/CHANGELOG.md' );

		self::assertIsString( $inventory );
		self::assertIsString( $readme );
		self::assertIsString( $changelog );

		preg_match_all(
			'/^\\| (\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2}) \\| \\[\\x60(v\\d+\\.\\d+\\.\\d+(?:-beta\\.\\d+)?)\\x60\\]\\(/m',
			$inventory,
			$rows
		);
		$dates = $rows[1];
		$tags  = $rows[2];
		// The 44 published releases through beta104 are the verified historical baseline.
		// A future Version::NUMBER may be unreleased, so do not require it
		// to appear as a published entry before the GitHub release exists.
		self::assertGreaterThanOrEqual( 44, count( $tags ) );
		self::assertSame( count( $tags ), count( array_unique( $tags ) ) );
		self::assertSame( 'v0.1.3', $tags[ count( $tags ) - 1 ] );
		foreach ( array( 'v0.1.9', 'v0.2.0', 'v0.2.1', 'v1.4.0-beta.10', 'v1.4.0-beta.90' ) as $historically_missing ) {
			self::assertContains( $historically_missing, $tags );
		}
		for ( $i = 1; $i < count( $dates ); $i++ ) {
			self::assertGreaterThan( strtotime( $dates[ $i ] ), strtotime( $dates[ $i - 1 ] ) );
		}

		preg_match_all(
			'/^= (\\d+\\.\\d+\\.\\d+(?:-beta\\.\\d+)?) =\\n\\* Published: (\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2}) UTC\\./m',
			$readme,
			$readme_matches
		);
		self::assertSame( $tags, array_map( static function ( string $v ): string {
			return 'v' . $v;
		}, $readme_matches[1] ) );
		self::assertSame( $dates, $readme_matches[2] );

		preg_match_all(
			'/^## \\[(\\d+\\.\\d+\\.\\d+(?:-beta\\.\\d+)?)\\] - (\\d{4}-\\d{2}-\\d{2})$/m',
			$changelog,
			$changelog_matches
		);
		// During a new beta PR, CHANGELOG.md must already describe the
		// upcoming version, but it is NOT in the published UTC catalog until
		// GitHub actually creates a release asset. Permit only that one
		// current-version candidate before the verified historical entries.
		if ( isset( $changelog_matches[1][0] )
			&& Version::NUMBER === $changelog_matches[1][0]
			&& 'v' . Version::NUMBER !== $tags[0]
		) {
			array_shift( $changelog_matches[1] );
			array_shift( $changelog_matches[2] );
		}
		self::assertSame( $tags, array_map( static function ( string $v ): string {
			return 'v' . $v;
		}, $changelog_matches[1] ) );
		self::assertSame(
			array_map( static function ( string $date ): string {
				return substr( $date, 0, 10 );
			}, $dates ),
			$changelog_matches[2]
		);
	}

	public function test_historical_dev_milestones_and_divi_ci_fixture_are_not_published_plugin_releases(): void {
		$root = dirname( __DIR__, 2 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test reads trusted local docs.
		$inventory = file_get_contents( $root . '/docs/release-history.md' );
		self::assertIsString( $inventory );
		foreach ( array( '0.1.0', '0.1.1', '0.1.2' ) as $unpublished_version ) {
			self::assertStringNotContainsString( '[`v' . $unpublished_version . '`](', $inventory );
		}
		// The independently published Divi fixture is not a plugin release.
		self::assertStringNotContainsString( '| [`ci-divi-5.20.1`](', $inventory );
	}
}
