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
		// The catalog is deliberately explicit: future releases must update
		// all three documents and their chronological publication timestamps.
		self::assertCount( 30, $tags );
		self::assertSame( count( $tags ), count( array_unique( $tags ) ) );
		self::assertSame( 'v' . Version::NUMBER, $tags[0] );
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
		foreach ( array( '0.1.0', '0.1.1', '0.1.2', 'ci-divi-5.20.1' ) as $unpublished_version ) {
			self::assertStringNotContainsString( '[`v' . $unpublished_version . '`](', $inventory );
		}
	}
}
