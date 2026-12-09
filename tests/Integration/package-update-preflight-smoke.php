<?php
/**
 * Advisory WordPress package/core update preflight in disposable CI only.
 * Synthesized WordPress transients are not proof of actual releases.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\WordPress\PackageUpdatePreflightAbilities;

function mcp_plan_assert( bool $okay, string $message ): void {
	if ( ! $okay ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_plan_assert(
	$admin_id > 0 && current_user_can( 'manage_options' ) &&
	current_user_can( 'update_plugins' ) && current_user_can( 'update_themes' ) &&
	current_user_can( 'update_core' ),
	'Package preflight CI requires a real WordPress administrator'
);

$site_id = SiteIdentity::id();
mcp_plan_assert( 64 === strlen( $site_id ), 'Missing exact site fingerprint' );

$abilities = array();
foreach ( array( 'wp-plan-plugin-update', 'wp-plan-theme-update', 'wp-plan-core-update' ) as $suffix ) {
	$abilities[ $suffix ] = wp_get_ability( 'divi5-woocommerce-mcp/' . $suffix );
	mcp_plan_assert( null !== $abilities[ $suffix ], 'Missing registered update preflight: ' . $suffix );
}

if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

$plugins = get_plugins();
mcp_plan_assert( isset( $plugins['woocommerce/woocommerce.php']['Version'] ), 'Disposable WooCommerce fixture missing' );
$plugin_version = (string) $plugins['woocommerce/woocommerce.php']['Version'];

$themes = wp_get_themes();
mcp_plan_assert( isset( $themes['Divi'] ) && $themes['Divi'] instanceof WP_Theme, 'Disposable Divi theme missing' );
$theme_version = (string) $themes['Divi']->get( 'Version' );

$core_version = (string) get_bloginfo( 'version' );
mcp_plan_assert( '' !== $core_version, 'Missing WordPress Core version' );

// Save and restore existing test-site update metadata. These records are
// created in disposable CI only and never trigger WordPress networking.
$original_plugins = get_site_transient( 'update_plugins' );
$original_themes  = get_site_transient( 'update_themes' );
$original_core    = get_site_transient( 'update_core' );

$plugin_cache = (object) array(
	'last_checked' => time(),
	'response'     => array(
		'woocommerce/woocommerce.php' => (object) array(
			'id'          => 'w.org/plugins/woocommerce',
			'slug'        => 'woocommerce',
			'plugin'      => 'woocommerce/woocommerce.php',
			'new_version' => '99.0.0',
		),
	),
);

$theme_cache = (object) array(
	'last_checked' => time(),
	'response'     => array(
		'Divi' => array(
			'theme'       => 'Divi',
			'new_version' => '99.0.0',
		),
	),
);

$core_cache = (object) array(
	'last_checked' => time(),
	'updates'      => array(
		(object) array(
			'response' => 'upgrade',
			'current'  => '99.0.0',
			'locale'   => 'en_US',
		),
	),
);

set_site_transient( 'update_plugins', $plugin_cache, HOUR_IN_SECONDS );
set_site_transient( 'update_themes', $theme_cache, HOUR_IN_SECONDS );
set_site_transient( 'update_core', $core_cache, HOUR_IN_SECONDS );

$site = array( 'expected_site_id' => $site_id );
$plugin_input = array_merge(
	$site,
	array(
		'plugin_file'                => 'woocommerce/woocommerce.php',
		'expected_installed_version' => $plugin_version,
		'expected_target_version'    => '99.0.0',
	)
);
$theme_input = array_merge(
	$site,
	array(
		'stylesheet'                => 'Divi',
		'expected_installed_version' => $theme_version,
		'expected_target_version'    => '99.0.0',
	)
);
$core_input = array_merge(
	$site,
	array(
		'expected_installed_version' => $core_version,
		'expected_target_version'    => '99.0.0',
	)
);

$planned = array(
	$abilities['wp-plan-plugin-update']->execute( $plugin_input ),
	$abilities['wp-plan-theme-update']->execute( $theme_input ),
	$abilities['wp-plan-core-update']->execute( $core_input ),
);

foreach ( $planned as $plan ) {
	mcp_plan_assert( is_array( $plan ) && true === ( $plan['success'] ?? false ), 'Expected matching cached update preflight' );
	mcp_plan_assert( $site_id === $plan['site_id'] && '99.0.0' === $plan['target_version'], 'Preflight lost exact site or target version' );
	mcp_plan_assert( true === $plan['candidate_matched'], 'No exact cached version candidate' );
	mcp_plan_assert(
		false === $plan['performed_network_request'] &&
		false === $plan['downloaded_package'] &&
		false === $plan['modified_wordpress'] &&
		false === $plan['can_execute_from_this_ability'],
		'Read-only preflight was misrepresented as an update executor'
	);
	mcp_plan_assert(
		true === $plan['requires_backup'] &&
		true === $plan['requires_separate_approval'] &&
		true === $plan['requires_source_validation'] &&
		true === $plan['requires_live_recheck'],
		'Preflight did not report all mandatory future execution safeguards'
	);
}

$wrong_site = PackageUpdatePreflightAbilities::plan_plugin(
	array_merge( $plugin_input, array( 'expected_site_id' => str_repeat( '0', 64 ) ) )
);
mcp_plan_assert( 'forbidden_or_site_mismatch' === ( $wrong_site['error_code'] ?? '' ), 'Cross-site update preflight passed' );

$wrong_version = PackageUpdatePreflightAbilities::plan_plugin(
	array_merge( $plugin_input, array( 'expected_target_version' => '99.1.0' ) )
);
mcp_plan_assert( 'target_version_mismatch_or_not_upgrade' === ( $wrong_version['error_code'] ?? '' ), 'Unmatched upgrade target was accepted' );

$wrong_installed = PackageUpdatePreflightAbilities::plan_plugin(
	array_merge( $plugin_input, array( 'expected_installed_version' => '0.0.0' ) )
);
mcp_plan_assert( 'installed_version_changed' === ( $wrong_installed['error_code'] ?? '' ), 'Stale installed version was accepted' );

$wrong_path = PackageUpdatePreflightAbilities::plan_plugin(
	array_merge( $plugin_input, array( 'plugin_file' => '../wp-config.php' ) )
);
mcp_plan_assert( 'invalid_resource_or_version' === ( $wrong_path['error_code'] ?? '' ), 'Filesystem traversal was accepted as an installed plugin' );

$missing_theme = PackageUpdatePreflightAbilities::plan_theme(
	array_merge( $theme_input, array( 'stylesheet' => 'nonexistent-theme' ) )
);
mcp_plan_assert( 'theme_not_installed' === ( $missing_theme['error_code'] ?? '' ), 'Uninstalled theme was accepted' );

$stale_plugin_cache = clone $plugin_cache;
$stale_plugin_cache->last_checked = time() - DAY_IN_SECONDS * 2;
set_site_transient( 'update_plugins', $stale_plugin_cache, HOUR_IN_SECONDS );
$stale = PackageUpdatePreflightAbilities::plan_plugin( $plugin_input );
mcp_plan_assert( 'update_cache_missing_or_stale' === ( $stale['error_code'] ?? '' ), 'Old cached package update data was trusted' );

set_site_transient( 'update_plugins', $plugin_cache, HOUR_IN_SECONDS );
$plugin_without_new_version = clone $plugin_cache;
$plugin_without_new_version->response = array();
set_site_transient( 'update_plugins', $plugin_without_new_version, HOUR_IN_SECONDS );
$not_advertised = PackageUpdatePreflightAbilities::plan_plugin( $plugin_input );
mcp_plan_assert( 'no_matching_cached_update' === ( $not_advertised['error_code'] ?? '' ), 'Invented plugin update accepted without matching WordPress record' );
set_site_transient( 'update_plugins', $plugin_cache, HOUR_IN_SECONDS );

$subscriber = get_user_by( 'login', 'mcp-plan-ci-subscriber' );
if ( ! $subscriber ) {
	$new_id = wp_create_user( 'mcp-plan-ci-subscriber', 'ephemeral-ci-only', 'mcp-plan-ci@example.invalid' );
	mcp_plan_assert( ! is_wp_error( $new_id ), 'Could not create disposable preflight subscriber' );
	$subscriber = get_user_by( 'id', (int) $new_id );
}
mcp_plan_assert( $subscriber instanceof WP_User, 'Missing subscriber identity' );
$subscriber->set_role( 'subscriber' );
wp_set_current_user( (int) $subscriber->ID );

mcp_plan_assert( false === PackageUpdatePreflightAbilities::can_plan_plugin( $site ), 'Subscriber unexpectedly has package updater privilege' );
mcp_plan_assert( 'forbidden_or_site_mismatch' === PackageUpdatePreflightAbilities::plan_plugin( $plugin_input )['error_code'], 'Subscriber bypassed direct plugin preflight permission' );
mcp_plan_assert( 'forbidden_or_site_mismatch' === PackageUpdatePreflightAbilities::plan_theme( $theme_input )['error_code'], 'Subscriber bypassed direct theme preflight permission' );
mcp_plan_assert( 'forbidden_or_site_mismatch' === PackageUpdatePreflightAbilities::plan_core( $core_input )['error_code'], 'Subscriber bypassed direct core preflight permission' );

wp_set_current_user( $admin_id );

// No module, plugin, theme or WordPress version was modified, and no
// synthetic release was downloaded or installed.
mcp_plan_assert( $plugin_version === (string) get_plugins()['woocommerce/woocommerce.php']['Version'], 'Plugin was unexpectedly upgraded' );
mcp_plan_assert( $theme_version === (string) wp_get_theme( 'Divi' )->get( 'Version' ), 'Theme was unexpectedly upgraded' );
mcp_plan_assert( $core_version === (string) get_bloginfo( 'version' ), 'Core was unexpectedly upgraded' );

foreach ( array(
	'update_plugins' => $original_plugins,
	'update_themes'  => $original_themes,
	'update_core'    => $original_core,
) as $key => $original ) {
	if ( false === $original ) {
		delete_site_transient( $key );
	} else {
		set_site_transient( $key, $original, HOUR_IN_SECONDS );
	}
}

echo 'PASS M2 preflight: plugin/theme/core exact cached versions, stale-data denial, live permissions/site, no downloads or writes' . PHP_EOL;
