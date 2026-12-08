<?php
/**
 * Settings tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {
	public function test_github_updates_setting_accepts_enabled_values(): void {
		self::assertTrue( Settings::sanitize_github_updates_enabled( '1' ) );
		self::assertTrue( Settings::sanitize_github_updates_enabled( true ) );
	}

	public function test_github_updates_setting_accepts_disabled_values(): void {
		self::assertFalse( Settings::sanitize_github_updates_enabled( '0' ) );
		self::assertFalse( Settings::sanitize_github_updates_enabled( false ) );
		self::assertFalse( Settings::sanitize_github_updates_enabled( null ) );
	}

	public function test_filesystem_access_requires_explicit_opt_in(): void {
		self::assertSame( 'mcp_bridge_filesystem_reads_enabled', Settings::OPTION_FILESYSTEM_READS );
		self::assertFalse( Settings::sanitize_filesystem_reads_enabled( '0' ) );
		self::assertFalse( Settings::sanitize_filesystem_reads_enabled( null ) );
		self::assertTrue( Settings::sanitize_filesystem_reads_enabled( '1' ) );
	}

	public function test_release_channel_is_stable_by_default_and_opt_in_for_latest_beta(): void {
		self::assertSame( 'stable', Settings::sanitize_release_channel( '' ) );
		self::assertSame( 'stable', Settings::sanitize_release_channel( 'beta' ) );
		self::assertSame( 'stable', Settings::sanitize_release_channel( array( 'latest' ) ) );
		self::assertSame( 'stable', Settings::sanitize_release_channel( false ) );
		self::assertSame( 'latest', Settings::sanitize_release_channel( 'latest' ) );
	}

	public function test_telemetry_settings_default_sanitizers_support_opt_out(): void {
		self::assertTrue( Settings::sanitize_usage_telemetry_enabled( '1' ) );
		self::assertFalse( Settings::sanitize_usage_telemetry_enabled( '0' ) );
		self::assertTrue( Settings::sanitize_error_reporting_enabled( true ) );
		self::assertFalse( Settings::sanitize_error_reporting_enabled( false ) );
	}
}
