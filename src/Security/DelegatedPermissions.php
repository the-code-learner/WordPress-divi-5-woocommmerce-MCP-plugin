<?php
/**
 * Per-request authorization inherited from the active WordPress user.
 *
 * The OAuth transport authenticates the consenting WordPress user and sets
 * the current user for the MCP request. This class never impersonates an
 * administrator or infers permissions from a stored role or a client name.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Security;

final class DelegatedPermissions {
	/**
	 * Consult current WordPress capabilities on EVERY call. Cached OAuth
	 * consent never grants a capability removed after authorization.
	 */
	public static function can( string $capability, int $object_id = 0 ): bool {
		if ( ! function_exists( 'get_current_user_id' ) || ! function_exists( 'current_user_can' ) || get_current_user_id() <= 0 ) {
			return false;
		}

		if ( $object_id > 0 ) {
			return current_user_can( $capability, $object_id );
		}

		return current_user_can( $capability );
	}

	/**
	 * @param array<string, mixed> $input Ability arguments.
	 */
	public static function can_edit_post( array $input ): bool {
		$id = isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		return $id > 0 && self::can( 'edit_post', $id );
	}

	/**
	 * @param array<string, mixed> $input Ability arguments.
	 */
	public static function can_edit_unfiltered_post( array $input ): bool {
		return self::can_edit_post( $input ) && self::can( 'unfiltered_html' );
	}

	/**
	 * Safe structured failure also for calls that bypass the WordPress Ability
	 * wrapper and invoke an execute_callback directly.
	 *
	 * @return array<string, mixed>
	 */
	public static function forbidden( int $post_id = 0 ): array {
		return array(
			'success'       => false,
			'post_id'       => $post_id > 0 ? $post_id : 0,
			'error_code'    => 'forbidden',
			'error_message' => 'The currently authenticated WordPress user is not authorized to perform this operation.',
		);
	}

	/**
	 * Capabilities of the consenting/current user only. These are diagnostic
	 * facts, NOT portable grants, permissions for every individual post, or a
	 * substitute for authorization checks when an operation is executed.
	 *
	 * @return array<string, mixed>
	 */
	public static function profile(): array {
		if ( ! self::can( 'read' ) ) {
			return self::forbidden();
		}

		$capabilities = array();
		foreach ( array(
			'read',
			'edit_posts',
			'edit_others_posts',
			'upload_files',
			'unfiltered_html',
			'manage_woocommerce',
			'install_plugins',
			'update_plugins',
			'activate_plugins',
			'switch_themes',
			'edit_theme_options',
			'update_themes',
			'update_core',
			'manage_options',
		) as $capability ) {
			$capabilities[ $capability ] = self::can( $capability );
		}

		return array(
			'success'       => true,
			'user_id'       => get_current_user_id(),
			'site_url'      => home_url( '/' ),
			'capabilities'  => $capabilities,
			'features'      => array(
				'site_status'             => $capabilities['read'],
				'divi_module_catalog'     => $capabilities['edit_posts'],
				'divi_content_edit'       => $capabilities['edit_posts'],
				'divi_unfiltered_content' => $capabilities['unfiltered_html'],
				'woocommerce_catalog'     => $capabilities['manage_woocommerce'],
				'media_upload'            => $capabilities['upload_files'],
				'plugin_installations'    => $capabilities['install_plugins'],
				'plugin_updates'          => $capabilities['update_plugins'],
				'theme_updates'           => $capabilities['update_themes'],
				'wordpress_core_updates'  => $capabilities['update_core'],
			),
			'error_code'    => null,
			'error_message' => null,
		);
	}

	private function __construct() {
	}
}
