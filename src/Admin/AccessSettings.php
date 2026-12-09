<?php
/**
 * Self-service permission ceiling in the WordPress dashboard.
 *
 * The current logged-in WordPress user controls only their own MCP Bridge
 * delegation. WordPress user roles and capabilities are never modified.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Admin;

use CodeLearner\Divi5WooCommerceMCP\Security\PermissionPolicy;

final class AccessSettings {
	private const PAGE_SLUG = 'mcp-bridge-access';

	private const SAVE_ACTION = 'mcp_bridge_save_permissions';

	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'register_page' ) );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( self::class, 'save' ) );
	}

	public static function register_page(): void {
		add_management_page(
			__( 'MCP Bridge permissions', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'MCP permissions', 'mcp-bridge-for-divi-woocommerce' ),
			'read',
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
	}

	public static function url(): string {
		return admin_url( 'tools.php?page=' . self::PAGE_SLUG );
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'read' ) || get_current_user_id() <= 0 ) {
			wp_die( esc_html__( 'Sign in to WordPress to manage your MCP permissions.', 'mcp-bridge-for-divi-woocommerce' ) );
		}

		$policy  = PermissionPolicy::current();
		$allowed = $policy['allowed'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MCP Bridge — my permissions', 'mcp-bridge-for-divi-woocommerce' ); ?></h1>
			<p><?php esc_html_e( 'These settings control what MCP Bridge may do while connected as your WordPress account. They cannot grant permissions your WordPress account does not already have. Your WordPress role and other plugins are unchanged.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
			<p><?php esc_html_e( 'This setting applies to all MCP Bridge connections authenticated as your account, not to one specific OAuth client. Document-level permissions and WordPress checks are still enforced.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
			<?php if ( isset( $_GET['mcp_saved'] ) && '1' === $_GET['mcp_saved'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice after validated admin-post redirect. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Your MCP permission limits were saved.', 'mcp-bridge-for-divi-woocommerce' ); ?></p></div>
			<?php endif; ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
				<fieldset>
					<legend><strong><?php esc_html_e( 'Permission mode', 'mcp-bridge-for-divi-woocommerce' ); ?></strong></legend>
					<p><label><input type="radio" name="mcp_permission_mode" value="inherit" <?php checked( $policy['mode'], PermissionPolicy::MODE_INHERIT ); ?> /> <?php esc_html_e( 'Use all permissions currently granted to me in WordPress (default)', 'mcp-bridge-for-divi-woocommerce' ); ?></label></p>
					<p><label><input type="radio" name="mcp_permission_mode" value="restricted" <?php checked( $policy['mode'], PermissionPolicy::MODE_RESTRICTED ); ?> /> <?php esc_html_e( 'Allow only the capabilities I select below', 'mcp-bridge-for-divi-woocommerce' ); ?></label></p>
				</fieldset>
				<?php foreach ( PermissionPolicy::groups() as $heading => $group ) : ?>
					<h2><?php echo esc_html( $heading ); ?></h2>
					<table class="widefat striped" style="max-width: 860px;">
						<thead><tr><th scope="col"><?php esc_html_e( 'Delegate to MCP Bridge', 'mcp-bridge-for-divi-woocommerce' ); ?></th><th scope="col"><?php esc_html_e( 'WordPress capability', 'mcp-bridge-for-divi-woocommerce' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $group as $capability => $label ) : ?>
								<?php $has_capability = current_user_can( $capability ); ?>
								<tr>
									<td>
										<label>
											<input
												type="checkbox"
												name="mcp_allowed_capabilities[]"
												value="<?php echo esc_attr( $capability ); ?>"
												<?php checked( $has_capability && in_array( $capability, $allowed, true ) ); ?>
												<?php disabled( ! $has_capability ); ?>
											/>
											<?php echo esc_html( $label ); ?>
										</label>
									</td>
									<td><code><?php echo esc_html( $capability ); ?></code>
										<?php if ( ! $has_capability ) : ?>
											<em><?php esc_html_e( 'Not granted to your WordPress account', 'mcp-bridge-for-divi-woocommerce' ); ?></em>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'When using inherited permissions, the checkboxes are not applied. Switch to restricted mode to enable only the checked capabilities. With none checked, MCP Bridge is denied all listed actions, but you can return here to change the selection.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
				<?php submit_button( __( 'Save my MCP permissions', 'mcp-bridge-for-divi-woocommerce' ) ); ?>
			</form>
		</div>
		<?php
	}

	public static function save(): void {
		if ( ! current_user_can( 'read' ) || get_current_user_id() <= 0 ) {
			wp_die( esc_html__( 'You cannot change MCP permission limits.', 'mcp-bridge-for-divi-woocommerce' ) );
		}

		check_admin_referer( self::SAVE_ACTION );

		// Form values are not trusted as WordPress user privileges. The
		// policy layer intersects these names with live current_user_can.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Protected above by check_admin_referer.
		$raw_mode = isset( $_POST['mcp_permission_mode'] ) && is_string( $_POST['mcp_permission_mode'] ) ? wp_unslash( $_POST['mcp_permission_mode'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Protected above by check_admin_referer.
		$raw_caps = isset( $_POST['mcp_allowed_capabilities'] ) && is_array( $_POST['mcp_allowed_capabilities'] ) ? wp_unslash( $_POST['mcp_allowed_capabilities'] ) : array();
		$selected = array();
		foreach ( $raw_caps as $candidate ) {
			if ( is_string( $candidate ) ) {
				$selected[] = sanitize_key( $candidate );
			}
		}

		if ( ! PermissionPolicy::save_current( $raw_mode, $selected ) ) {
			wp_die( esc_html__( 'Could not save your MCP permissions.', 'mcp-bridge-for-divi-woocommerce' ) );
		}

		wp_safe_redirect( add_query_arg( 'mcp_saved', '1', self::url() ) );
		exit;
	}

	private function __construct() {
	}
}
