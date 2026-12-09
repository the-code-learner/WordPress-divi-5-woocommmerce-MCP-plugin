<?php
/**
 * Disposable WordPress/WooCommerce simple product draft CRUD acceptance.
 * This script never connects to Hostinger or a real customer shop.
 *
 * @package Divi5WooCommerceMCP
 */

use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\WooCommerce\DraftProductAbilities;

function mcp_woo_draft_assert( bool $okay, string $message ): void {
	if ( ! $okay ) {
		throw new RuntimeException( $message );
	}
}

$admin_id = get_current_user_id();
mcp_woo_draft_assert( $admin_id > 0 && current_user_can( 'manage_woocommerce' ) && current_user_can( 'edit_products' ), 'Woo draft smoke needs WordPress WooCommerce administrator' );

$site_id = SiteIdentity::id();
mcp_woo_draft_assert( strlen( $site_id ) === 64, 'Site fingerprint unavailable' );
$in = array( 'expected_site_id' => $site_id );

$create = wp_get_ability( 'divi5-woocommerce-mcp/woo-create-draft-product' );
$read   = wp_get_ability( 'divi5-woocommerce-mcp/woo-read-draft-product' );
$update = wp_get_ability( 'divi5-woocommerce-mcp/woo-update-draft-product' );
$list   = wp_get_ability( 'divi5-woocommerce-mcp/woo-list-draft-products' );

mcp_woo_draft_assert( $create && $read && $update && $list, 'WooCommerce draft product Abilities not registered' );

$fixture = array_merge(
	$in,
	array(
		'name'              => 'Disposable Woo simple draft CI ' . uniqid( '', false ),
		'description'       => '<p>Draft-only WooCommerce authoring CI product.</p>',
		'short_description' => 'Short unpublished description',
	)
);

$created = $create->execute( $fixture );
mcp_woo_draft_assert( is_array( $created ) && true === ( $created['success'] ?? false ), 'Cannot create disposable WooCommerce draft: ' . (string) ( $created['error_code'] ?? '' ) );
mcp_woo_draft_assert( $created['site_id'] === $site_id && 'draft' === $created['product_status'] && 'simple' === $created['product_type'], 'New Woo product was not a site-bound simple draft' );
mcp_woo_draft_assert( 'hidden' === $created['catalog_visibility'], 'New draft did not have hidden catalog visibility' );

$id = $created['product_id'];
$product = wc_get_product( $id );
mcp_woo_draft_assert( $product instanceof WC_Product_Simple && '' === (string) $product->get_price(), 'Draft product unexpectedly has a price' );
mcp_woo_draft_assert( '' === (string) $product->get_sku() && ! $product->get_manage_stock(), 'Draft product unexpectedly has SKU or stock management' );

$readback = $read->execute( array_merge( $in, array( 'product_id' => $id ) ) );
mcp_woo_draft_assert( is_array( $readback ) && true === ( $readback['success'] ?? false ), 'Draft read failed' );
mcp_woo_draft_assert( $created['etag'] === $readback['etag'], 'Woo draft ETag changed during read' );

$input = array_merge(
	$in,
	array(
		'product_id'        => $id,
		'expected_etag'     => $readback['etag'],
		'name'              => 'Revised CI Woo product',
		'description'       => '<p>Revised description after explicit ETag preflight.</p>',
		'short_description' => 'Revised short description',
	)
);
$revised = $update->execute( $input );
mcp_woo_draft_assert( is_array( $revised ) && true === ( $revised['success'] ?? false ), 'Woo draft text update failed: ' . (string) ( $revised['error_code'] ?? '' ) );
mcp_woo_draft_assert( $revised['etag'] !== $readback['etag'] && 'draft' === $revised['product_status'], 'Woo draft did not advance fingerprint or remained published' );
mcp_woo_draft_assert( $revised['description'] === '<p>Revised description after explicit ETag preflight.</p>', 'Woo draft description did not persist correctly' );

$stale = DraftProductAbilities::update_draft( $input );
mcp_woo_draft_assert( 'draft_changed_or_unavailable' === ( $stale['error_code'] ?? '' ), 'Stale product edit token was reused' );

$listed = $list->execute( array_merge( $in, array( 'limit' => 20 ) ) );
mcp_woo_draft_assert( is_array( $listed ) && true === ( $listed['success'] ?? false ), 'Woo draft list failed' );
mcp_woo_draft_assert( in_array( $id, array_column( $listed['items'], 'product_id' ), true ), 'New simple draft omitted from list' );

$wrong_site = DraftProductAbilities::read_draft(
	array_merge( $in, array( 'expected_site_id' => str_repeat( '0', 64 ), 'product_id' => $id ) )
);
mcp_woo_draft_assert( false === ( $wrong_site['success'] ?? true ), 'Wrong-site product read was allowed' );

$bad_content = DraftProductAbilities::create_draft(
	array_merge( $fixture, array( 'name' => str_repeat( 'x', 256 ) ) )
);
mcp_woo_draft_assert( 'invalid_draft_content' === ( $bad_content['error_code'] ?? '' ), 'Oversized Woo product title was allowed' );

// Non-draft products cannot be altered even when WooCommerce permissions
// would otherwise permit a standard WordPress administrator to edit them.
$published = new WC_Product_Simple();
$published->set_name( 'Temporary published product exclusion fixture' );
$published->set_status( 'publish' );
$published->set_regular_price( '10.00' );
$published->save();
mcp_woo_draft_assert( (int) $published->get_id() > 0, 'Cannot make disposable published product fixture' );

$not_draft = DraftProductAbilities::read_draft(
	array_merge( $in, array( 'product_id' => (int) $published->get_id() ) )
);
mcp_woo_draft_assert( false === ( $not_draft['success'] ?? true ), 'Published product was accessible through draft-only read' );

$subscriber = get_user_by( 'login', 'mcp-woo-draft-ci-subscriber' );
if ( ! $subscriber ) {
	$new_id = wp_create_user( 'mcp-woo-draft-ci-subscriber', 'ephemeral-ci-only', 'mcp-woo-draft-ci@example.invalid' );
	mcp_woo_draft_assert( ! is_wp_error( $new_id ), 'Could not create disposable Woo subscriber' );
	$subscriber = get_user_by( 'id', (int) $new_id );
}
mcp_woo_draft_assert( $subscriber instanceof WP_User, 'Missing subscriber identity' );
$subscriber->set_role( 'subscriber' );

wp_set_current_user( (int) $subscriber->ID );
mcp_woo_draft_assert( ! DraftProductAbilities::can_read( $in ), 'Subscriber unexpectedly has Woo product authoring' );
mcp_woo_draft_assert( 'forbidden_or_site_mismatch' === DraftProductAbilities::create_draft( $fixture )['error_code'], 'Subscriber created a Woo product via direct call' );
mcp_woo_draft_assert( 'forbidden_or_not_editable_draft' === DraftProductAbilities::update_draft( $input )['error_code'], 'Subscriber edited a Woo product via direct call' );
wp_set_current_user( $admin_id );

// A valid Woo shop manager should be able to work with drafts; nothing
// in this API elevates someone lacking WooCommerce's native role caps.
$shop_manager = get_user_by( 'login', 'mcp-woo-draft-ci-shop-manager' );
if ( ! $shop_manager ) {
	$new_id = wp_create_user( 'mcp-woo-draft-ci-shop-manager', 'ephemeral-ci-only', 'mcp-woo-draft-ci-shop@example.invalid' );
	mcp_woo_draft_assert( ! is_wp_error( $new_id ), 'Could not create disposable shop manager' );
	$shop_manager = get_user_by( 'id', (int) $new_id );
}
mcp_woo_draft_assert( $shop_manager instanceof WP_User, 'Missing shop manager identity' );
$shop_manager->set_role( 'shop_manager' );
wp_set_current_user( (int) $shop_manager->ID );

mcp_woo_draft_assert( DraftProductAbilities::can_create( $in ), 'Native Woo shop manager was denied valid draft authoring' );
$shop_draft = DraftProductAbilities::create_draft(
	array_merge( $fixture, array( 'name' => 'Shop manager temporary Woo draft fixture' ) )
);
mcp_woo_draft_assert( true === ( $shop_draft['success'] ?? false ), 'Shop manager could not create an unpublished Woo product' );
mcp_woo_draft_assert( 'draft' === get_post_status( $shop_draft['product_id'] ), 'Shop manager draft unexpectedly published' );

wp_set_current_user( $admin_id );
mcp_woo_draft_assert( 'draft' === get_post_status( $id ), 'Draft was published or deleted' );
$preserved = wc_get_product( $id );
mcp_woo_draft_assert( $preserved instanceof WC_Product_Simple && '' === (string) $preserved->get_price() && '' === (string) $preserved->get_sku(), 'Text update unexpectedly changed pricing or SKU' );
mcp_woo_draft_assert( 'publish' === get_post_status( $published->get_id() ), 'Published fixture was modified through draft operation' );

echo 'PASS M5 Woo simple drafts: create/read/update/list, hidden and no price, ETag conflicts, shop manager, subscriber/site/published denials' . PHP_EOL;
