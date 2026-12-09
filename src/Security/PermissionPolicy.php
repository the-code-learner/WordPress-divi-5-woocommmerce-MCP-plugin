<?php
/**
 * Per-WordPress-user ceiling for delegated MCP Bridge permissions.
 *
 * The WordPress user's current capabilities remain the absolute upper
 * bound. A restricted policy can only REMOVE capabilities from this
 * plugin's MCP checks; it never grants a capability to WordPress, never
 * changes the user's roles, and never authorizes other plugins.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Security;

final class PermissionPolicy {
	public const USER_META_KEY = 'mcp_bridge_user_capability_policy';

	public const MODE_INHERIT = 'inherit';

	public const MODE_RESTRICTED = 'restricted';

	/**
	 * Supported primitive WordPress/WooCommerce capabilities, organized
	 * for the authenticated user's WordPress dashboard.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function groups(): array {
		return array(
			'General and content'       => array(
				'read'                 => 'Read MCP Bridge status and content',
				'edit_posts'           => 'Edit posts owned by this user',
				'edit_others_posts'    => 'Edit posts owned by other users',
				'edit_published_posts' => 'Edit published posts where supported',
				'edit_private_posts'   => 'Edit private posts where supported',
				'publish_posts'        => 'Publish posts where an approved MCP tool exists',
				'edit_pages'           => 'Edit pages owned by this user',
				'edit_others_pages'    => 'Edit pages owned by other users',
				'edit_published_pages' => 'Edit published pages where supported',
				'edit_private_pages'   => 'Edit private pages where supported',
				'publish_pages'        => 'Publish pages where an approved MCP tool exists',
				'upload_files'         => 'Use WordPress media capabilities',
				'unfiltered_html'      => 'Use unfiltered HTML where WordPress allows it',
			),
			'WooCommerce'               => array(
				'manage_woocommerce'      => 'Manage WooCommerce settings and catalog views',
				'edit_products'           => 'Edit products owned by this user',
				'edit_others_products'    => 'Edit products owned by other users',
				'edit_published_products' => 'Edit published products where supported',
				'publish_products'        => 'Publish products where an approved MCP tool exists',
			),
			'Administrator and updates' => array(
				'manage_options'     => 'Manage WordPress site options',
				'install_plugins'    => 'Install plugins where an approved tool exists',
				'update_plugins'     => 'Update plugins where an approved tool exists',
				'activate_plugins'   => 'Activate plugins where an approved tool exists',
				'switch_themes'      => 'Switch themes where an approved tool exists',
				'edit_theme_options' => 'Edit supported theme settings',
				'update_themes'      => 'Update themes where an approved tool exists',
				'update_core'        => 'Update WordPress Core where an approved tool exists',
			),
		);
	}

	/**
	 * @return array<int, string>
	 */
	public static function capabilities(): array {
		$names = array();
		foreach ( self::groups() as $group ) {
			$names = array_merge( $names, array_keys( $group ) );
		}
		return $names;
	}

	/**
	 * Strictly normalize a stored or submitted policy. Unknown or invalid
	 * policies fail closed to a restricted empty selection, never inherit.
	 *
	 * @param mixed $raw Policy input or stored metadata.
	 * @return array<string, mixed>
	 */
	public static function normalize( $raw ): array {
		if ( ! is_array( $raw ) || ! isset( $raw['mode'] ) ) {
			return array(
				'mode'    => self::MODE_RESTRICTED,
				'allowed' => array(),
			);
		}

		if ( self::MODE_INHERIT === $raw['mode'] ) {
			return array(
				'mode'    => self::MODE_INHERIT,
				'allowed' => array(),
			);
		}

		if ( self::MODE_RESTRICTED !== $raw['mode'] ) {
			return array(
				'mode'    => self::MODE_RESTRICTED,
				'allowed' => array(),
			);
		}

		$allowed = array();
		$list    = isset( $raw['allowed'] ) && is_array( $raw['allowed'] ) ? $raw['allowed'] : array();
		$known   = self::capabilities();
		foreach ( $list as $candidate ) {
			if ( is_string( $candidate ) && in_array( $candidate, $known, true ) ) {
				$allowed[ $candidate ] = $candidate;
			}
		}

		return array(
			'mode'    => self::MODE_RESTRICTED,
			'allowed' => array_values( $allowed ),
		);
	}

	/**
	 * No user meta means existing users retain the legacy behavior until
	 * they explicitly choose to restrict the plugin.
	 *
	 * @return array<string, mixed>
	 */
	public static function current(): array {
		if ( ! function_exists( 'get_current_user_id' ) || ! function_exists( 'get_user_meta' ) ) {
			return self::normalize( null );
		}

		$user_id = get_current_user_id();
		if ( $user_id < 1 ) {
			return self::normalize( null );
		}

		$saved = get_user_meta( $user_id, self::USER_META_KEY, true );
		if ( '' === $saved ) {
			return array(
				'mode'    => self::MODE_INHERIT,
				'allowed' => array(),
			);
		}

		return self::normalize( $saved );
	}

	/**
	 * Return false for any ability the user chose not to delegate. Called
	 * only AFTER checking current_user_can(), so no policy is a privilege
	 * elevation. Object-specific edit_post checks use mapped primitive
	 * requirements rather than accidentally ignoring edit_others_posts.
	 */
	public static function allows( string $capability, int $object_id = 0 ): bool {
		$policy = self::current();
		if ( self::MODE_INHERIT === $policy['mode'] ) {
			return true;
		}

		$required = array( $capability );
		if ( $object_id > 0 && in_array( $capability, array( 'edit_post', 'read_post', 'delete_post' ), true ) ) {
			if ( ! function_exists( 'map_meta_cap' ) || ! function_exists( 'get_current_user_id' ) ) {
				return false;
			}
			$required = map_meta_cap( $capability, get_current_user_id(), $object_id );
			if ( ! is_array( $required ) || array() === $required ) {
				return false;
			}
		}

		foreach ( $required as $primitive ) {
			if ( ! is_string( $primitive ) ||
				! in_array( $primitive, $policy['allowed'], true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Store only the current authenticated user's selection. The caller
	 * (WordPress admin-post with nonce) authenticates and validates the form.
	 *
	 * @param array<int, string> $requested Selected primitive capabilities.
	 */
	public static function save_current( string $mode, array $requested ): bool {
		if ( ! function_exists( 'get_current_user_id' ) || ! function_exists( 'current_user_can' ) ||
			! function_exists( 'update_user_meta' ) || get_current_user_id() <= 0 ||
			! current_user_can( 'read' ) ) {
			return false;
		}

		if ( self::MODE_INHERIT === $mode ) {
			$policy = self::normalize( array( 'mode' => self::MODE_INHERIT ) );
		} else {
			// A user can select only capabilities they possess at save time.
			$verified = array();
			foreach ( self::capabilities() as $capability ) {
				if ( in_array( $capability, $requested, true ) &&
					current_user_can( $capability ) ) {
					$verified[] = $capability;
				}
			}
			$policy = self::normalize(
				array(
					'mode'    => self::MODE_RESTRICTED,
					'allowed' => $verified,
				)
			);
		}

		$current = self::current();
		if ( $current === $policy ) {
			return true;
		}
		return false !== update_user_meta( get_current_user_id(), self::USER_META_KEY, $policy );
	}

	private function __construct() {
	}
}
