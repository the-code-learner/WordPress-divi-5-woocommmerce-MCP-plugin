<?php
/**
 * Site-bound WooCommerce simple-product draft authoring via native WC CRUD.
 *
 * No product publication, financial data, SKU, stock, price, shipping,
 * order/customer operation, arbitrary metadata or variation write surface.
 * New drafts set WooCommerce's hidden catalog visibility term.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\WooCommerce;

use CodeLearner\Divi5WooCommerceMCP\Audit\Logger;
use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use Throwable;

final class DraftProductAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	private const MAX_NAME_BYTES = 255;

	private const MAX_DESCRIPTION_BYTES = 65536;

	private const MAX_SHORT_DESCRIPTION_BYTES = 8192;

	private const MAX_PAGE = 1000;

	private const MAX_PAGE_SIZE = 20;

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		self::register(
			'woo-list-draft-products',
			__( 'List editable WooCommerce simple-product drafts', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Read a bounded list of simple draft products for the current authorized WordPress user on the exact site. No sales or customer data.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'list_drafts' ),
			array( self::class, 'can_read' ),
			self::list_schema(),
			true,
			false
		);

		self::register(
			'woo-read-draft-product',
			__( 'Read an editable WooCommerce simple-product draft', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Read name and descriptions of one existing simple-product draft with exact site and per-object edit permission.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'read_draft' ),
			array( self::class, 'can_read_target' ),
			self::id_schema(),
			true,
			false
		);

		self::register(
			'woo-create-draft-product',
			__( 'Create an unpublished WooCommerce simple-product draft', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Create a new hidden, unpublished simple product with name and descriptions only. Never sets price, SKU, stock or published status.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'create_draft' ),
			array( self::class, 'can_create' ),
			self::content_schema( false ),
			false,
			false
		);

		self::register(
			'woo-update-draft-product',
			__( 'Update a WooCommerce simple-product draft description', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Replace only the name and descriptions of an editable, still-unpublished simple product with an exact last-read ETag; no pricing, stock or publication.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'update_draft' ),
			array( self::class, 'can_read_target' ),
			self::content_schema( true ),
			false,
			true
		);
	}

	/**
	 * @param array<string, mixed> $schema Required input schema.
	 */
	private static function register(
		string $suffix,
		string $label,
		string $description,
		callable $execute,
		callable $permission,
		array $schema,
		bool $is_readonly,
		bool $destructive
	): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/' . $suffix,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'execute_callback'    => $execute,
				'permission_callback' => $permission,
				'input_schema'        => $schema,
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'required'             => array( 'success' ),
					'properties'           => array(
						'success' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'mcp'          => array(
						'public' => true,
						'type'   => 'tool',
					),
					'annotations'  => array(
						'readonly'    => $is_readonly,
						'destructive' => $destructive,
						'idempotent'  => $is_readonly,
					),
				),
			)
		);
	}

	/**
	 * Fresh current-WordPress-user checks, never stored OAuth roles.
	 *
	 * @param array<string, mixed> $input Exact site ID.
	 */
	public static function can_read( array $input = array() ): bool {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce-owned capability.
		return DelegatedPermissions::can( 'manage_woocommerce' ) &&
			// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce-owned capability.
			DelegatedPermissions::can( 'edit_products' ) &&
			SiteIdentity::matches( $input['expected_site_id'] ?? null );
	}

	/**
	 * @param array<string, mixed> $input Exact site ID.
	 */
	public static function can_create( array $input = array() ): bool {
		return self::can_read( $input );
	}

	/**
	 * @param array<string, mixed> $input Exact site and draft ID.
	 */
	public static function can_read_target( array $input = array() ): bool {
		$id = $input['product_id'] ?? null;
		return self::can_read( $input ) && is_int( $id ) && $id > 0 &&
			DelegatedPermissions::can( 'edit_post', $id ) &&
			null !== self::load_draft( $id );
	}

	/**
	 * @param array<string, mixed> $input Bounded list query.
	 * @return array<string, mixed>
	 */
	public static function list_drafts( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$page  = $input['page'] ?? 1;
		$limit = $input['limit'] ?? 10;
		if ( ! is_int( $page ) || $page < 1 || $page > self::MAX_PAGE ||
			! is_int( $limit ) || $limit < 1 || $limit > self::MAX_PAGE_SIZE ) {
			return self::failure( 'invalid_pagination' );
		}

		if ( ! self::woocommerce_available() ) {
			return self::failure( 'woocommerce_unavailable' );
		}

		try {
			$products = wc_get_products(
				array(
					'type'    => 'simple',
					'status'  => 'draft',
					'limit'   => $limit + 1,
					'offset'  => ( $page - 1 ) * $limit,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'return'  => 'objects',
				)
			);
		} catch ( Throwable $exception ) {
			return self::failure( 'product_inventory_failed' );
		}

		if ( ! is_array( $products ) ) {
			return self::failure( 'product_inventory_failed' );
		}

		$items = array();
		foreach ( array_slice( $products, 0, $limit ) as $product ) {
			if ( ! ( $product instanceof \WC_Product_Simple ) ||
				'draft' !== $product->get_status() ||
				! DelegatedPermissions::can( 'edit_post', (int) $product->get_id() ) ) {
				continue;
			}

			$items[] = array(
				'product_id' => (int) $product->get_id(),
				'name'       => (string) $product->get_name(),
				'status'     => 'draft',
				'type'       => 'simple',
				'etag'       => self::etag( $product ),
			);
		}

		return array(
			'success'  => true,
			'site_id'  => SiteIdentity::id(),
			'items'    => $items,
			'page'     => $page,
			'limit'    => $limit,
			'has_more' => count( $products ) > $limit,
		);
	}

	/**
	 * @param array<string, mixed> $input Exact draft reference.
	 * @return array<string, mixed>
	 */
	public static function read_draft( array $input ): array {
		if ( ! self::can_read_target( $input ) ) {
			return self::failure( 'forbidden_or_not_editable_draft' );
		}

		$product = self::load_draft( $input['product_id'] );
		if ( null === $product || ! self::within_limits( $product ) ) {
			return self::failure( 'product_not_readable_or_too_large' );
		}

		return self::product_result( $product );
	}

	/**
	 * @param array<string, mixed> $input New text-only product draft.
	 * @return array<string, mixed>
	 */
	public static function create_draft( array $input ): array {
		if ( ! self::can_create( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}
		if ( ! self::woocommerce_available() ) {
			return self::failure( 'woocommerce_unavailable' );
		}
		if ( ! self::valid_text( $input ) ) {
			return self::failure( 'invalid_draft_content' );
		}

		try {
			$product = new \WC_Product_Simple();
			$product->set_status( 'draft' );
			$product->set_catalog_visibility( 'hidden' );
			$product->set_name( sanitize_text_field( $input['name'] ) );
			$product->set_description( wp_kses_post( $input['description'] ) );
			$product->set_short_description( wp_kses_post( $input['short_description'] ) );
			$product->save();
		} catch ( Throwable $exception ) {
			return self::failure( 'product_create_failed' );
		}

		// WooCommerce may hydrate date_modified and catalog terms only when
		// loading a saved product afresh. Return the same ETag the next read
		// will calculate, rather than a pre-reload in-memory fingerprint.
		$saved = self::load_draft( (int) $product->get_id() );
		if ( null === $saved || '' !== (string) $saved->get_price() ||
			! self::within_limits( $saved ) ) {
			return self::failure( 'unexpected_product_state' );
		}

		Logger::record(
			'divi5-woocommerce-mcp/woo-create-draft-product',
			array(
				'success' => true,
				'state'   => 'completed',
			)
		);

		return self::product_result( $saved );
	}

	/**
	 * @param array<string, mixed> $input Full name/description replacement.
	 * @return array<string, mixed>
	 */
	public static function update_draft( array $input ): array {
		if ( ! self::can_read_target( $input ) ) {
			return self::failure( 'forbidden_or_not_editable_draft' );
		}
		if ( ! self::valid_text( $input ) || ! self::valid_etag( $input['expected_etag'] ?? null ) ) {
			return self::failure( 'invalid_draft_content_or_etag' );
		}

		$id      = $input['product_id'];
		$product = self::load_draft( $id );
		if ( null === $product || ! self::within_limits( $product ) ||
			! hash_equals( self::etag( $product ), $input['expected_etag'] ) ) {
			return self::failure( 'draft_changed_or_unavailable' );
		}

		// Recheck site, object permission and the complete product fingerprint
		// immediately before WooCommerce's native save. Not an atomic DB CAS.
		$fresh = self::load_draft( $id );
		if ( null === $fresh || ! self::can_read_target( $input ) ||
			! hash_equals( self::etag( $fresh ), $input['expected_etag'] ) ) {
			return self::failure( 'draft_changed_or_permission_revoked' );
		}

		try {
			$fresh->set_name( sanitize_text_field( $input['name'] ) );
			$fresh->set_description( wp_kses_post( $input['description'] ) );
			$fresh->set_short_description( wp_kses_post( $input['short_description'] ) );
			$fresh->save();
		} catch ( Throwable $exception ) {
			return self::failure( 'product_update_failed' );
		}

		$updated = self::load_draft( $id );
		if ( null === $updated || ! self::within_limits( $updated ) ) {
			return self::failure( 'unexpected_product_state' );
		}

		Logger::record(
			'divi5-woocommerce-mcp/woo-update-draft-product',
			array(
				'success' => true,
				'state'   => 'completed',
			)
		);

		return self::product_result( $updated );
	}

	private static function woocommerce_available(): bool {
		return class_exists( \WC_Product_Simple::class ) &&
			function_exists( 'wc_get_products' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * @return \WC_Product_Simple|null
	 */
	private static function load_draft( int $id ): ?\WC_Product_Simple {
		if ( $id < 1 || ! self::woocommerce_available() ) {
			return null;
		}

		try {
			$product = wc_get_product( $id );
		} catch ( Throwable $exception ) {
			return null;
		}

		return $product instanceof \WC_Product_Simple && 'simple' === $product->get_type() &&
			'draft' === $product->get_status() ? $product : null;
	}

	/**
	 * @param array<string, mixed> $input Only content fields.
	 */
	private static function valid_text( array $input ): bool {
		return isset( $input['name'], $input['description'], $input['short_description'] ) &&
			is_string( $input['name'] ) && '' !== trim( $input['name'] ) &&
			strlen( $input['name'] ) <= self::MAX_NAME_BYTES &&
			is_string( $input['description'] ) &&
			strlen( $input['description'] ) <= self::MAX_DESCRIPTION_BYTES &&
			is_string( $input['short_description'] ) &&
			strlen( $input['short_description'] ) <= self::MAX_SHORT_DESCRIPTION_BYTES;
	}

	private static function within_limits( \WC_Product_Simple $product ): bool {
		return strlen( (string) $product->get_name() ) <= self::MAX_NAME_BYTES &&
			strlen( (string) $product->get_description() ) <= self::MAX_DESCRIPTION_BYTES &&
			strlen( (string) $product->get_short_description() ) <= self::MAX_SHORT_DESCRIPTION_BYTES;
	}

	/**
	 * Includes non-text catalog values to detect concurrent price/stock edits,
	 * without exposing those private details to the client.
	 */
	private static function etag( \WC_Product_Simple $product ): string {
		$modified = $product->get_date_modified();
		$values   = array(
			'id'                 => (int) $product->get_id(),
			'product_type'       => (string) $product->get_type(),
			'status'             => (string) $product->get_status(),
			'name'               => (string) $product->get_name(),
			'description'        => (string) $product->get_description(),
			'short_description'  => (string) $product->get_short_description(),
			'catalog_visibility' => (string) $product->get_catalog_visibility(),
			'sku'                => (string) $product->get_sku(),
			'price'              => (string) $product->get_price(),
			'regular_price'      => (string) $product->get_regular_price(),
			'sale_price'         => (string) $product->get_sale_price(),
			'stock_status'       => (string) $product->get_stock_status(),
			'manage_stock'       => (bool) $product->get_manage_stock(),
			'stock_quantity'     => $product->get_stock_quantity(),
			'modified_unix'      => $modified instanceof \WC_DateTime ? $modified->getTimestamp() : null,
		);

		return hash( 'sha256', SiteIdentity::id() . "\0" . (string) wp_json_encode( $values ) );
	}

	/**
	 * @param mixed $value Last-read ETag.
	 */
	private static function valid_etag( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function product_result( \WC_Product_Simple $product ): array {
		return array(
			'success'            => true,
			'site_id'            => SiteIdentity::id(),
			'product_id'         => (int) $product->get_id(),
			'product_type'       => 'simple',
			'product_status'     => 'draft',
			'name'               => (string) $product->get_name(),
			'description'        => (string) $product->get_description(),
			'short_description'  => (string) $product->get_short_description(),
			'catalog_visibility' => (string) $product->get_catalog_visibility(),
			'etag'               => self::etag( $product ),
		);
	}

	/**
	 * @param array<string, mixed> $properties Additional fields.
	 * @param array<int, string>   $required   Additional required fields.
	 * @return array<string, mixed>
	 */
	private static function schema( array $properties, array $required ): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array_merge( array( 'expected_site_id' ), $required ),
			'properties'           => array_merge(
				array(
					'expected_site_id' => array(
						'type'    => 'string',
						'pattern' => '^[a-f0-9]{64}$',
					),
				),
				$properties
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function list_schema(): array {
		return self::schema(
			array(
				'page'  => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => self::MAX_PAGE,
					'default' => 1,
				),
				'limit' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => self::MAX_PAGE_SIZE,
					'default' => 10,
				),
			),
			array()
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function id_schema(): array {
		return self::schema(
			array(
				'product_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
			array( 'product_id' )
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function content_schema( bool $is_update ): array {
		$props = array(
			'name'              => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => self::MAX_NAME_BYTES,
			),
			'description'       => array(
				'type'      => 'string',
				'maxLength' => self::MAX_DESCRIPTION_BYTES,
			),
			'short_description' => array(
				'type'      => 'string',
				'maxLength' => self::MAX_SHORT_DESCRIPTION_BYTES,
			),
		);

		$required = array( 'name', 'description', 'short_description' );
		if ( $is_update ) {
			$props['product_id']    = array(
				'type'    => 'integer',
				'minimum' => 1,
			);
			$props['expected_etag'] = array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			);
			$required               = array_merge( array( 'product_id', 'expected_etag' ), $required );
		}

		return self::schema( $props, $required );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'The WooCommerce operation is not authorized, targets a non-draft/non-simple product, or violates the bounded text-only draft contract.',
		);
	}

	private function __construct() {
	}
}
