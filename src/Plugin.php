<?php
/**
 * Main plugin bootstrap.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP;

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Admin\PreviewStudio;
use CodeLearner\Divi5WooCommerceMCP\Admin\DiviHistoryAdmin;
use CodeLearner\Divi5WooCommerceMCP\Admin\AccessSettings;
use CodeLearner\Divi5WooCommerceMCP\Divi\Abilities as DiviAbilities;
use CodeLearner\Divi5WooCommerceMCP\Divi\CleanBreakAbilities;
use CodeLearner\Divi5WooCommerceMCP\Divi\PageHistory;
use CodeLearner\Divi5WooCommerceMCP\Divi\PageHistoryAbilities;
use CodeLearner\Divi5WooCommerceMCP\Divi\NativeModuleAbilities;
use CodeLearner\Divi5WooCommerceMCP\Divi\RuntimeBridgeAbilities;
use CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotRenderer;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeAutoInstaller;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotJobs;
use CodeLearner\Divi5WooCommerceMCP\MCP\Server;
use CodeLearner\Divi5WooCommerceMCP\Telemetry\Telemetry;
use CodeLearner\Divi5WooCommerceMCP\Telemetry\Abilities as TelemetryAbilities;
use CodeLearner\Divi5WooCommerceMCP\Updates\GitHubUpdater;
use CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities;
use CodeLearner\Divi5WooCommerceMCP\WooCommerce\Abilities as WooCommerceAbilities;

final class Plugin {
	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		if ( ! function_exists( 'wp_register_ability' ) ) {
			add_action( 'admin_notices', array( self::class, 'render_requirements_notice' ) );
			return;
		}

		Settings::hooks();
		AccessSettings::hooks();
		PreviewStudio::hooks();
		DiviHistoryAdmin::hooks();
		PageHistory::hooks();
		PageHistoryAbilities::hooks();
		GitHubUpdater::boot();
		Telemetry::boot();
		TelemetryAbilities::hooks();
		ScreenshotRenderer::hooks();
		QemuRuntimeAutoInstaller::hooks();
		QemuScreenshotJobs::hooks();
		Abilities::hooks();
		WooCommerceAbilities::hooks();
		DiviAbilities::hooks();
		NativeModuleAbilities::hooks();
		CleanBreakAbilities::hooks();
		RuntimeBridgeAbilities::hooks();
		Server::boot();
	}

	public static function render_requirements_notice(): void {
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'MCP Bridge for Divi 5 and WooCommerce requires WordPress 6.9 or newer because it uses the core Abilities API.', 'mcp-bridge-for-divi-woocommerce' )
		);
	}

	private function __construct() {
	}
}
