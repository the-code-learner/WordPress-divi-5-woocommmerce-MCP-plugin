<?php
/**
 * Read-only, permission-gated WooCommerce product Abilities.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\WooCommerce;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;

use Throwable;

final class Abilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/woocommerce-list-products',
			array(
				'label'               => __( 'List WooCommerce products', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Read a bounded page of product catalog records using WooCommerce CRUD. Requires WooCommerce manager permission and never returns orders or customers.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'list_products' ),
				'permission_callback' => array( self::class, 'can_read_products' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
							'default' => 10,
						),
						'page'   => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 1000,
							'default' => 1,
						),
						'status' => array(
							'type'    => 'string',
							'enum'    => array( 'publish', 'draft', 'pending', 'private' ),
							'default' => 'publish',
						),
					),
				),
				'output_schema'       => self::output_schema(),
				'meta'                => self::mcp_meta(),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/woocommerce-get-product',
			array(
				'label'               => __( 'Inspect a WooCommerce product', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Read basic product price, status, SKU, and inventory metadata by ID using WooCommerce CRUD. No customer data or product modifications.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'get_product' ),
				'permission_callback' => array( self::class, 'can_read_products' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'product_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'product_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
				'output_schema'       => self::output_schema(),
				'meta'                => self::mcp_meta(),
			)
		);
	}

	/**
	 * Requires WooCommerce manager permission, not generic site read.
	 */
	public static function can_read_products(): bool {
		// WooCommerce grants manage_woocommerce to shop managers and administrators.
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce-owned capability.
		return DelegatedPermissions::can( 'manage_woocommerce' );
	}

	/**
	 * @param array<string, mixed> $input Validated Ability input.
	 * @return array<string, mixed>
	 */
	public static function list_products( array $input = array() ): array {
		if ( ! self::can_read_products() ) {
			return self::failure( 'forbidden', 'WooCommerce manager permission is required.' );
		}
		if ( ! Detector::is_available() || ! function_exists( 'wc_get_products' ) ) {
			return self::failure( 'woocommerce_unavailable', 'WooCommerce is not active.' );
		}

		$limit  = isset( $input['limit'] ) ? $input['limit'] : 10;
		$page   = isset( $input['page'] ) ? $input['page'] : 1;
		$status = isset( $input['status'] ) ? $input['status'] : 'publish';

		if ( ! is_int( $limit ) || $limit < 1 || $limit > 20 || ! is_int( $page ) || $page < 1 || $page > 1000 || ! in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) {
			return self::failure( 'invalid_query', 'Use limit 1–20, page 1–1000, and a supported product status.' );
		}

		try {
			$products = wc_get_products(
				array(
					'limit'   => $limit,
					'page'    => $page,
					'status'  => $status,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'return'  => 'objects',
				)
			);
		} catch ( Throwable $throwable ) {
			return self::failure( 'catalog_read_failed', 'WooCommerce could not read the product catalog.' );
		}

		if ( ! is_array( $products ) ) {
			return self::failure( 'catalog_read_failed', 'WooCommerce returned an invalid product list.' );
		}

		$results = array();
		foreach ( $products as $product ) {
			if ( $product instanceof \WC_Product ) {
				$results[] = self::product_summary( $product );
			}
		}

		return array(
			'success'       => true,
			'products'      => $results,
			'count'         => count( $results ),
			'limit'         => $limit,
			'page'          => $page,
			'status'        => $status,
			'error_code'    => null,
			'error_message' => null,
		);
	}

	/**
	 * @param array<string, mixed> $input Validated Ability input.
	 * @return array<string, mixed>
	 */
	public static function get_product( array $input ): array {
		if ( ! self::can_read_products() ) {
			return self::failure( 'forbidden', 'Product editor permission is required.' );
		}
		if ( ! Detector::is_available() || ! function_exists( 'wc_get_product' ) ) {
			return self::failure( 'woocommerce_unavailable', 'WooCommerce is not active.' );
		}

		$id = isset( $input['product_id'] ) ? $input['product_id'] : null;
		if ( ! is_int( $id ) || $id < 1 ) {
			return self::failure( 'invalid_product_id', 'A positive integer product ID is required.' );
		}

		try {
			$product = wc_get_product( $id );
		} catch ( Throwable $throwable ) {
			return self::failure( 'product_read_failed', 'WooCommerce could not read the requested product.' );
		}

		if ( ! $product instanceof \WC_Product ) {
			return self::failure( 'product_not_found', 'No WooCommerce product exists for that ID.' );
		}

		return array(
			'success'       => true,
			'product'       => self::product_summary( $product ),
			'error_code'    => null,
			'error_message' => null,
		);
	}

	/**
	 * Do not expose customer/order fields, raw product metadata or write handles.
	 *
	 * @return array<string, mixed>
	 */
	private static function product_summary( \WC_Product $product ): array {
		$stock_quantity = $product->get_stock_quantity();

		return array(
			'id'             => (int) $product->get_id(),
			'name'           => (string) $product->get_name(),
			'type'           => (string) $product->get_type(),
			'status'         => (string) $product->get_status(),
			'sku'            => (string) $product->get_sku(),
			'price'          => (string) $product->get_price(),
			'regular_price'  => (string) $product->get_regular_price(),
			'sale_price'     => (string) $product->get_sale_price(),
			'currency'       => (string) get_woocommerce_currency(),
			'manage_stock'   => (bool) $product->get_manage_stock(),
			'stock_quantity' => null === $stock_quantity ? null : (int) $stock_quantity,
			'stock_status'   => (string) $product->get_stock_status(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code, string $message ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => $message,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function output_schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'success', 'error_code', 'error_message' ),
			'additionalProperties' => true,
			'properties'           => array(
				'success'       => array( 'type' => 'boolean' ),
				'error_code'    => array( 'type' => array( 'string', 'null' ) ),
				'error_message' => array( 'type' => array( 'string', 'null' ) ),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function mcp_meta(): array {
		return array(
			'public'       => true,
			'show_in_rest' => false,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		);
	}

	private function __construct() {
	}
}
