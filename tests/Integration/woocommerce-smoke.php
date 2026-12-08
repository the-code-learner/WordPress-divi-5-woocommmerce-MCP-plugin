<?php
/**
 * Read-only WooCommerce acceptance against a disposable WP-CLI installation.
 * No orders, customers, checkout, emails or external payments are created.
 */
// This script is evaluated by WP-CLI inside eval(); do not declare strict_types.

use CodeLearner\Divi5WooCommerceMCP\WooCommerce\Abilities as WooProductAbilities;

function mcp_woo_ci_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

mcp_woo_ci_assert( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' ), 'WooCommerce must be installed and active' );
mcp_woo_ci_assert( current_user_can( 'manage_woocommerce' ), 'The CI admin must have WooCommerce manager permission' );
mcp_woo_ci_assert( '1' === getenv( 'TEST_WOOCOMMERCE' ), 'WooCommerce CI must be explicitly enabled' );

$integration_status = \CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities::get_status();
mcp_woo_ci_assert( true === $integration_status['woocommerce_detected'], 'WooCommerce detection failed' );

$names = array(
	'divi5-woocommerce-mcp/woocommerce-list-products',
	'divi5-woocommerce-mcp/woocommerce-get-product',
);
foreach ( $names as $name ) {
	mcp_woo_ci_assert( null !== wp_get_ability( $name ), 'Missing WooCommerce Ability: ' . $name );
}

$sku = 'mcp-ephemeral-ci-simple-001';
$id  = (int) wc_get_product_id_by_sku( $sku );
if ( $id < 1 ) {
	$product = new \WC_Product_Simple();
	$product->set_name( 'MCP isolated WooCommerce test product' );
	$product->set_status( 'publish' );
	$product->set_sku( $sku );
	$product->set_regular_price( '19.95' );
	$product->set_price( '19.95' );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( 5 );
	$id = (int) $product->save();
}
mcp_woo_ci_assert( $id > 0, 'Unable to save WooCommerce product fixture' );

$draft_sku = 'mcp-ephemeral-ci-draft-001';
$draft_id  = (int) wc_get_product_id_by_sku( $draft_sku );
if ( $draft_id < 1 ) {
	$draft = new \WC_Product_Simple();
	$draft->set_name( 'MCP isolated draft product' );
	$draft->set_status( 'draft' );
	$draft->set_sku( $draft_sku );
	$draft->set_regular_price( '45.00' );
	$draft_id = (int) $draft->save();
}
mcp_woo_ci_assert( $draft_id > 0, 'Unable to save unpublished WooCommerce fixture' );

$list_ability = wp_get_ability( $names[0] );
$get_ability  = wp_get_ability( $names[1] );

$published = $list_ability->execute( array( 'limit' => 5, 'status' => 'publish' ) );
mcp_woo_ci_assert( is_array( $published ) && true === ( $published['success'] ?? false ), 'Product catalog Ability failed: ' . wp_json_encode( $published ) );
mcp_woo_ci_assert( ( $published['count'] ?? 0 ) > 0 && ( $published['count'] ?? 0 ) <= 5, 'Product listing ignores bounds' );
$published_ids = array_column( $published['products'], 'id' );
mcp_woo_ci_assert( in_array( $id, $published_ids, true ), 'Published fixture absent from catalog' );
mcp_woo_ci_assert( ! in_array( $draft_id, $published_ids, true ), 'Unpublished product leaked into published catalog' );

$drafts = $list_ability->execute( array( 'limit' => 5, 'status' => 'draft' ) );
mcp_woo_ci_assert( is_array( $drafts ) && true === ( $drafts['success'] ?? false ), 'Draft catalog Ability failed: ' . wp_json_encode( $drafts ) );
mcp_woo_ci_assert( in_array( $draft_id, array_column( $drafts['products'], 'id' ), true ), 'Draft fixture absent from authorized draft catalog' );

$one = $get_ability->execute( array( 'product_id' => $id ) );
mcp_woo_ci_assert( is_array( $one ) && true === ( $one['success'] ?? false ), 'Product inspect Ability failed: ' . wp_json_encode( $one ) );
$info = $one['product'];
mcp_woo_ci_assert( $info['id'] === $id && $info['sku'] === $sku, 'Product ID/SKU mismatched' );
mcp_woo_ci_assert( '19.95' === $info['price'] && '19.95' === $info['regular_price'], 'Monetary string precision lost' );
mcp_woo_ci_assert( true === $info['manage_stock'] && 5 === $info['stock_quantity'], 'Inventory snapshot incorrect' );
mcp_woo_ci_assert( is_string( $info['currency'] ) && '' !== $info['currency'], 'Currency missing from product snapshot' );

$missing = $get_ability->execute( array( 'product_id' => 2147483647 ) );
mcp_woo_ci_assert( is_array( $missing ) && false === ( $missing['success'] ?? true ) && 'product_not_found' === ( $missing['error_code'] ?? '' ), 'Missing product was not handled safely' );

$admin_id = get_current_user_id();
$subscriber = get_user_by( 'login', 'mcp-ephemeral-ci-subscriber' );
if ( ! $subscriber ) {
	$subscriber_id = wp_create_user( 'mcp-ephemeral-ci-subscriber', 'ephemeral-ci-password-not-reused', 'mcp-ci-subscriber@example.invalid' );
	mcp_woo_ci_assert( ! is_wp_error( $subscriber_id ), 'Unable to create disposable subscriber' );
	$subscriber = get_user_by( 'id', (int) $subscriber_id );
}
$subscriber->set_role( 'subscriber' );
wp_set_current_user( (int) $subscriber->ID );
mcp_woo_ci_assert( false === WooProductAbilities::can_read_products(), 'Subscriber must not receive WooCommerce manager capabilities' );
$blocked_list = WooProductAbilities::list_products();
$blocked_get  = WooProductAbilities::get_product( array( 'product_id' => $id ) );
mcp_woo_ci_assert( false === $blocked_list['success'] && 'forbidden' === $blocked_list['error_code'], 'Direct catalog callback leaked privileged product data' );
mcp_woo_ci_assert( false === $blocked_get['success'] && 'forbidden' === $blocked_get['error_code'], 'Direct product callback leaked privileged product data' );
$ability_denied = $get_ability->execute( array( 'product_id' => $id ) );
mcp_woo_ci_assert( is_wp_error( $ability_denied ) || ( is_array( $ability_denied ) && false === ( $ability_denied['success'] ?? true ) ), 'WordPress Ability bypassed subscriber authorization' );
wp_set_current_user( $admin_id );

echo 'PASS WooCommerce catalog CRUD, published/draft filtering, price, inventory and subscriber authorization; fixtures=' . $id . ',' . $draft_id . PHP_EOL;
