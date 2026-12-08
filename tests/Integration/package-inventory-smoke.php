<?php
/**
 * Site-bound Core/plugin/theme MCP inventory in disposable WordPress CI.
 * No packages or update operations are changed by this test.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\WordPress\PackageInventoryAbilities;

function mcp_inventory_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_inventory_assert( $admin_id > 0 && current_user_can( 'manage_options' ), 'CI inventory must run under WP admin' );

$site_id = SiteIdentity::id();
mcp_inventory_assert( strlen( $site_id ) === 64, 'Site fingerprint unavailable' );
$in = array( 'expected_site_id' => $site_id );

$core_ability = wp_get_ability( 'divi5-woocommerce-mcp/wp-core-describe' );
mcp_inventory_assert( null !== $core_ability, 'Core inventory Ability unregistered' );
$core = $core_ability->execute( $in );
mcp_inventory_assert( is_array( $core ) && true === ( $core['success'] ?? false ), 'Core inventory failed' );
mcp_inventory_assert( $core['site_id'] === $site_id && (int) $core['blog_id'] >= 1, 'Core inventory returned wrong site' );
mcp_inventory_assert( is_string( $core['wordpress_version'] ) && '' !== $core['wordpress_version'], 'WordPress version missing' );
mcp_inventory_assert( false === ( $core['core_update_checked'] ?? true ), 'Core inventory must not claim a fresh network update check' );

$plugin_ability = wp_get_ability( 'divi5-woocommerce-mcp/wp-list-plugins' );
mcp_inventory_assert( null !== $plugin_ability, 'Plugin inventory Ability unregistered' );
$plugins = $plugin_ability->execute( array_merge( $in, array( 'offset' => 0, 'limit' => 100 ) ) );
mcp_inventory_assert( is_array( $plugins ) && true === ( $plugins['success'] ?? false ), 'Plugin inventory failed' );
mcp_inventory_assert( $plugins['site_id'] === $site_id && count( $plugins['items'] ) >= 2, 'Plugin inventory missing baseline plugins' );
$by_name = array_column( $plugins['items'], null, 'plugin_file' );
mcp_inventory_assert( isset( $by_name['mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php'] ), 'MCP bridge plugin missing from inventory' );
mcp_inventory_assert( isset( $by_name['woocommerce/woocommerce.php'] ), 'WooCommerce plugin missing from inventory' );
mcp_inventory_assert( true === $by_name['woocommerce/woocommerce.php']['active'], 'WooCommerce activity reported incorrectly' );

$theme_ability = wp_get_ability( 'divi5-woocommerce-mcp/wp-list-themes' );
mcp_inventory_assert( null !== $theme_ability, 'Theme inventory Ability unregistered' );
$themes = $theme_ability->execute( array_merge( $in, array( 'limit' => 100 ) ) );
mcp_inventory_assert( is_array( $themes ) && true === ( $themes['success'] ?? false ), 'Theme inventory failed' );
$theme_by_name = array_column( $themes['items'], null, 'stylesheet' );
mcp_inventory_assert( isset( $theme_by_name['Divi'] ) && true === $theme_by_name['Divi']['active'], 'Divi theme activity mismatch' );

$empty_page = PackageInventoryAbilities::list_plugins( array_merge( $in, array( 'offset' => 10000, 'limit' => 100 ) ) );
mcp_inventory_assert( true === $empty_page['success'] && count( $empty_page['items'] ) === 0, 'Pagination did not return bounded empty page' );
$bad_page = PackageInventoryAbilities::list_plugins( array_merge( $in, array( 'limit' => 101 ) ) );
mcp_inventory_assert( 'invalid_pagination' === ( $bad_page['error_code'] ?? '' ), 'Direct callback accepted unbounded pagination' );

$wrong = PackageInventoryAbilities::core_describe( array( 'expected_site_id' => str_repeat( '0', 64 ) ) );
mcp_inventory_assert( 'forbidden_or_site_mismatch' === ( $wrong['error_code'] ?? '' ), 'Cross-site Core inventory was not blocked' );

$subscriber = get_user_by( 'login', 'mcp-inventory-ci-subscriber' );
if ( ! $subscriber ) {
	$new_id = wp_create_user( 'mcp-inventory-ci-subscriber', 'ephemeral-ci-only', 'mcp-inventory-ci@example.invalid' );
	mcp_inventory_assert( ! is_wp_error( $new_id ), 'Could not create disposable inventory subscriber' );
	$subscriber = get_user_by( 'id', (int) $new_id );
}
mcp_inventory_assert( $subscriber instanceof WP_User, 'Missing subscriber identity' );
$subscriber->set_role( 'subscriber' );
wp_set_current_user( (int) $subscriber->ID );

mcp_inventory_assert( ! PackageInventoryAbilities::can_read( $in ), 'Subscriber unexpectedly has package inventory permissions' );
$denied = PackageInventoryAbilities::list_plugins( $in );
mcp_inventory_assert( 'forbidden_or_site_mismatch' === ( $denied['error_code'] ?? '' ), 'Direct package inventory callback bypassed user permission' );

wp_set_current_user( $admin_id );
echo 'PASS M2 WordPress package inventory: Core, plugins, Divi theme, cached update truthfulness, pagination, site mismatch and subscriber denial' . PHP_EOL;
