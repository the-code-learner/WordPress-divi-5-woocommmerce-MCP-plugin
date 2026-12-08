<?php
/**
 * Site-bound, permission-gated WordPress Core/plugin/theme discovery over MCP.
 *
 * The M2 inventory deliberately provides no install, delete, activate,
 * arbitrary package URL or WordPress updater execution abilities.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\WordPress;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;
use CodeLearner\Divi5WooCommerceMCP\Version;

final class PackageInventoryAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	private const MAX_LIMIT = 100;

	private const MAX_OFFSET = 10000;

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/wp-core-describe',
			array(
				'label'               => __( 'Describe WordPress Core installation', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Read a safe snapshot of the connected WordPress installation and runtime. Requires administrator permissions and an exact site ID; performs no updates.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'core_describe' ),
				'permission_callback' => array( self::class, 'can_read' ),
				'input_schema'        => self::input_schema( false ),
				'output_schema'       => self::output_schema(),
				'meta'                => self::mcp_meta(),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/wp-list-plugins',
			array(
				'label'               => __( 'List installed WordPress plugins', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Paginate installed plugins, versions, activation state and cached update metadata on the exact WordPress site. Never installs or updates a plugin.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'list_plugins' ),
				'permission_callback' => array( self::class, 'can_read' ),
				'input_schema'        => self::input_schema( true ),
				'output_schema'       => self::output_schema(),
				'meta'                => self::mcp_meta(),
			)
		);

		wp_register_ability(
			'divi5-woocommerce-mcp/wp-list-themes',
			array(
				'label'               => __( 'List installed WordPress themes', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Paginate installed themes, parent templates, active status and cached update hints for this exact WordPress installation. Does not switch or install themes.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'list_themes' ),
				'permission_callback' => array( self::class, 'can_read' ),
				'input_schema'        => self::input_schema( true ),
				'output_schema'       => self::output_schema(),
				'meta'                => self::mcp_meta(),
			)
		);
	}

	/**
	 * Rechecked both by the Ability API and direct execute callbacks.
	 *
	 * @param array<string, mixed> $input Input including exact site fingerprint.
	 */
	public static function can_read( array $input = array() ): bool {
		return DelegatedPermissions::can( 'manage_options' ) &&
			SiteIdentity::matches( $input['expected_site_id'] ?? null );
	}

	/**
	 * @param array<string, mixed> $input Site target.
	 * @return array<string, mixed>
	 */
	public static function core_describe( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		return array(
			'success'             => true,
			'site_id'             => SiteIdentity::id(),
			'wordpress_version'   => (string) get_bloginfo( 'version' ),
			'plugin_version'      => Version::NUMBER,
			'php_version'         => PHP_VERSION,
			'blog_id'             => (int) get_current_blog_id(),
			'is_multisite'        => is_multisite(),
			'environment_type'    => function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'unknown',
			'core_update_checked' => false,
			'core_update_state'   => 'not_checked',
		);
	}

	/**
	 * @param array<string, mixed> $input Site and pagination.
	 * @return array<string, mixed>
	 */
	public static function list_plugins( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$page = self::page( $input );
		if ( null === $page ) {
			return self::failure( 'invalid_pagination' );
		}

		if ( ! defined( 'ABSPATH' ) ) {
			return self::failure( 'wordpress_runtime_unavailable' );
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		if ( ! is_array( $plugins ) ) {
			return self::failure( 'plugin_inventory_unavailable' );
		}

		ksort( $plugins, SORT_STRING );
		$total = count( $plugins );
		$items = array();
		$slice = array_slice( $plugins, $page['offset'], $page['limit'], true );

		// Cached update metadata is not a fresh network check.
		$update         = get_site_transient( 'update_plugins' );
		$update_records = is_object( $update ) && isset( $update->response ) && is_array( $update->response ) ? $update->response : array();

		foreach ( $slice as $filename => $meta ) {
			if ( ! is_string( $filename ) || ! is_array( $meta ) ) {
				continue;
			}

			$available = isset( $update_records[ $filename ] ) && is_object( $update_records[ $filename ] ) &&
				isset( $update_records[ $filename ]->new_version ) && is_string( $update_records[ $filename ]->new_version )
				? $update_records[ $filename ]->new_version
				: null;

			$items[] = array(
				'plugin_file'       => $filename,
				'name'              => isset( $meta['Name'] ) && is_string( $meta['Name'] ) ? $meta['Name'] : '',
				'version'           => isset( $meta['Version'] ) && is_string( $meta['Version'] ) ? $meta['Version'] : '',
				'active'            => function_exists( 'is_plugin_active' ) && is_plugin_active( $filename ),
				'network_active'    => function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $filename ),
				'cached_update_to'  => $available,
			);
		}

		return self::page_result( 'plugins', $items, $total, $page, is_object( $update ) );
	}

	/**
	 * @param array<string, mixed> $input Site and pagination.
	 * @return array<string, mixed>
	 */
	public static function list_themes( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$page = self::page( $input );
		if ( null === $page ) {
			return self::failure( 'invalid_pagination' );
		}

		$themes = wp_get_themes();
		if ( ! is_array( $themes ) ) {
			return self::failure( 'theme_inventory_unavailable' );
		}

		ksort( $themes, SORT_STRING );
		$total          = count( $themes );
		$items          = array();
		$current_theme  = get_stylesheet();
		$update         = get_site_transient( 'update_themes' );
		$update_records = is_object( $update ) && isset( $update->response ) && is_array( $update->response ) ? $update->response : array();

		foreach ( array_slice( $themes, $page['offset'], $page['limit'], true ) as $stylesheet => $theme ) {
			if ( ! is_string( $stylesheet ) || ! ( $theme instanceof \WP_Theme ) ) {
				continue;
			}

			$cached_update = isset( $update_records[ $stylesheet ] ) && is_array( $update_records[ $stylesheet ] ) &&
				isset( $update_records[ $stylesheet ]['new_version'] ) && is_string( $update_records[ $stylesheet ]['new_version'] )
				? $update_records[ $stylesheet ]['new_version']
				: null;

			$items[] = array(
				'stylesheet'       => $stylesheet,
				'name'             => (string) $theme->get( 'Name' ),
				'version'          => (string) $theme->get( 'Version' ),
				'template'         => (string) $theme->get_template(),
				'active'           => $stylesheet === $current_theme,
				'cached_update_to' => $cached_update,
			);
		}

		return self::page_result( 'themes', $items, $total, $page, is_object( $update ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function input_schema( bool $paginate ): array {
		$properties = array(
			'expected_site_id' => array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			),
		);

		if ( $paginate ) {
			$properties['offset'] = array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => self::MAX_OFFSET,
				'default' => 0,
			);
			$properties['limit']  = array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => self::MAX_LIMIT,
				'default' => 50,
			);
		}

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'expected_site_id' ),
			'properties'           => $properties,
		);
	}

	/**
	 * Strict arguments even when called directly outside the Ability API.
	 *
	 * @param array<string, mixed> $input Pagination fields.
	 * @return array<string, int>|null
	 */
	private static function page( array $input ): ?array {
		$offset = $input['offset'] ?? 0;
		$limit  = $input['limit'] ?? 50;

		if ( ! is_int( $offset ) || $offset < 0 || $offset > self::MAX_OFFSET ||
			! is_int( $limit ) || $limit < 1 || $limit > self::MAX_LIMIT ) {
			return null;
		}

		return array(
			'offset' => $offset,
			'limit'  => $limit,
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $items List items.
	 * @param array<string, int>               $page  Pagination.
	 * @return array<string, mixed>
	 */
	private static function page_result( string $name, array $items, int $total, array $page, bool $has_cache ): array {
		$next = $page['offset'] + $page['limit'];
		return array(
			'success'           => true,
			'site_id'           => SiteIdentity::id(),
			'kind'              => $name,
			'items'             => $items,
			'total'             => $total,
			'offset'            => $page['offset'],
			'limit'             => $page['limit'],
			'next_offset'       => $next < $total ? $next : null,
			'update_data_state' => $has_cache ? 'cached_not_refreshed' : 'unknown',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function output_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'required'             => array( 'success' ),
			'properties'           => array(
				'success' => array( 'type' => 'boolean' ),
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

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'The current WordPress user, site or pagination is not authorized for this package inventory.',
		);
	}

	private function __construct() {
	}
}
