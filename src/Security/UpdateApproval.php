<?php
/**
 * Two-phase human approval for the opt-in self-update MCP workflow.
 *
 * The MCP client can request an approval but cannot approve it. Approval
 * requires a logged-in WordPress administrator on the WordPress settings
 * page, with a session nonce and the same delegated user/site identity.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Security;

use CodeLearner\Divi5WooCommerceMCP\Audit\Logger;
use CodeLearner\Divi5WooCommerceMCP\Updates\GitHubUpdater;

final class UpdateApproval {
	private const OPTION_PREFIX = 'mcp_bridge_update_approval_';

	private const TTL_SECONDS = 600;

	private const MAX_ID_LENGTH = 32;

	public static function hooks(): void {
		add_action( 'admin_post_mcp_bridge_approve_self_update', array( self::class, 'handle_admin_approval' ) );
	}

	/**
	 * MCP may only REQUEST an approval. It cannot grant that approval.
	 *
	 * @return array<string, mixed>
	 */
	public static function request( string $expected_site_id, string $version ): array {
		if ( ! DelegatedPermissions::can( 'update_plugins' ) || ! SiteIdentity::matches( $expected_site_id ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		if ( ! GitHubUpdater::is_supported_version( $version ) ) {
			return self::failure( 'invalid_expected_version' );
		}

		if ( ! GitHubUpdater::is_enabled() ) {
			return self::failure( 'github_updates_disabled' );
		}

		try {
			$request_id = bin2hex( random_bytes( 16 ) );
		} catch ( \Throwable $exception ) {
			return self::failure( 'randomness_unavailable' );
		}

		$user_id   = get_current_user_id();
		$expires   = time() + self::TTL_SECONDS;
		$option    = self::option_key( $expected_site_id, $user_id );
		$requested = array(
			'request_id'        => $request_id,
			'site_id'           => $expected_site_id,
			'user_id'           => $user_id,
			'expected_version'  => $version,
			'state'             => 'pending',
			'expires'           => $expires,
		);

		$encoded = wp_json_encode( $requested );
		if ( ! is_string( $encoded ) ) {
			return self::failure( 'approval_storage_failed' );
		}

		// Exactly one active request per WordPress user and site. A second
		// request revokes the first by replacing the same option.
		if ( false === get_option( $option, false ) ) {
			add_option( $option, $encoded, '', false );
		} else {
			update_option( $option, $encoded, false );
		}

		if ( ! hash_equals( $encoded, (string) get_option( $option, '' ) ) ) {
			return self::failure( 'approval_storage_failed' );
		}

		Logger::record(
			'divi5-woocommerce-mcp/request-self-update-approval',
			array(
				'user_id'          => $user_id,
				'site_id'          => $expected_site_id,
				'expected_version' => $version,
				'state'            => 'pending',
			)
		);

		return array(
			'success'             => true,
			'approval_id'         => $request_id,
			'expected_site_id'    => $expected_site_id,
			'expected_version'    => $version,
			'state'               => 'pending',
			'expires_at'          => gmdate( 'c', $expires ),
			'approval_admin_url'  => admin_url( 'options-general.php?page=mcp-bridge-settings' ),
			'error_code'          => null,
		);
	}

	/**
	 * Return only the current authenticated user's approval state.
	 *
	 * @return array<string, mixed>
	 */
	public static function status( string $request_id ): array {
		if ( ! DelegatedPermissions::can( 'update_plugins' ) || ! self::valid_id( $request_id ) ) {
			return self::failure( 'forbidden_or_invalid_approval' );
		}

		$site_id = SiteIdentity::id();
		if ( '' === $site_id ) {
			return self::failure( 'site_identity_unavailable' );
		}

		$record = self::read_current( $site_id, get_current_user_id() );
		if ( ! self::record_matches( $record, $request_id, $site_id, get_current_user_id() ) ) {
			return self::failure( 'approval_not_found' );
		}

		return array(
			'success'          => true,
			'approval_id'      => $request_id,
			'state'            => time() >= (int) $record['expires'] ? 'expired' : $record['state'],
			'expected_version' => $record['expected_version'],
			'expires_at'       => gmdate( 'c', (int) $record['expires'] ),
		);
	}

	/**
	 * The admin page shows only this user's current request.
	 *
	 * @return array<string, mixed>
	 */
	public static function current_pending(): array {
		if ( ! self::can_approve() ) {
			return array();
		}

		$site_id = SiteIdentity::id();
		if ( '' === $site_id ) {
			return array();
		}

		$record = self::read_current( $site_id, get_current_user_id() );
		if ( ! isset( $record['request_id'] ) || ! is_string( $record['request_id'] ) ||
			! self::record_matches( $record, $record['request_id'], $site_id, get_current_user_id() ) ||
			'pending' !== $record['state'] || time() >= $record['expires'] ) {
			return array();
		}

		return $record;
	}

	/**
	 * Execute only after WordPress admin authentication and a verified nonce.
	 */
	public static function handle_admin_approval(): void {
		$request_id = isset( $_POST['approval_id'] ) && is_string( $_POST['approval_id'] )
			? sanitize_text_field( wp_unslash( $_POST['approval_id'] ) )
			: '';

		if ( ! self::can_approve() || ! self::valid_id( $request_id ) ) {
			wp_die( esc_html__( 'You cannot approve this MCP operation.', 'mcp-bridge-for-divi-woocommerce' ) );
		}

		check_admin_referer( 'mcp_bridge_approve_update_' . $request_id );

		$approved = self::approve_pending( $request_id );
		$target   = admin_url( 'options-general.php?page=mcp-bridge-settings' );
		$target   = add_query_arg( 'mcp_approval', $approved ? 'approved' : 'unavailable', $target );
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Render an independent approval form after the existing settings form.
	 */
	public static function render_admin_pending(): void {
		$record = self::current_pending();
		if ( array() === $record ) {
			return;
		}

		$request_id = (string) $record['request_id'];
		echo '<hr />';
		echo '<h2>' . esc_html__( 'Pending MCP plugin update approval', 'mcp-bridge-for-divi-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Review this proposed version carefully. Approval authorizes one matching MCP update attempt by your connected WordPress user; it does not install an update on this screen.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Requested version:', 'mcp-bridge-for-divi-woocommerce' ) . '</strong> ' . esc_html( (string) $record['expected_version'] ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="mcp_bridge_approve_self_update" />';
		echo '<input type="hidden" name="approval_id" value="' . esc_attr( $request_id ) . '" />';
		wp_nonce_field( 'mcp_bridge_approve_update_' . $request_id );
		submit_button( __( 'Approve this one-time MCP update request', 'mcp-bridge-for-divi-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Approve after the UI route has verified the logged-in WP session nonce.
	 *
	 * @internal This helper is also exercised by disposable WordPress CI.
	 */
	public static function approve_pending( string $request_id ): bool {
		if ( ! self::can_approve() || ! self::valid_id( $request_id ) ) {
			return false;
		}

		$site_id = SiteIdentity::id();
		$user_id = get_current_user_id();
		$before  = self::read_current( $site_id, $user_id );
		if ( ! self::record_matches( $before, $request_id, $site_id, $user_id ) ||
			'pending' !== $before['state'] || time() >= (int) $before['expires'] ) {
			return false;
		}

		$after                = $before;
		$after['state']       = 'approved';
		$after['approved_at'] = time();

		if ( ! self::compare_and_swap( $site_id, $user_id, $before, $after ) ) {
			return false;
		}

		Logger::record(
			'divi5-woocommerce-mcp/approve-self-update',
			array(
				'user_id'          => $user_id,
				'site_id'          => $site_id,
				'expected_version' => $before['expected_version'],
				'state'            => 'approved',
			)
		);
		return true;
	}

	/**
	 * Only ONE concurrent caller can consume an approved request.
	 * Validate the WordPress user, site, version and TTL first. Deleting the
	 * exact expected option value makes consumption an atomic DB operation.
	 */
	public static function consume( string $request_id, string $expected_site_id, string $version ): bool {
		if ( ! DelegatedPermissions::can( 'update_plugins' ) ||
			! SiteIdentity::matches( $expected_site_id ) || ! self::valid_id( $request_id ) ) {
			return false;
		}

		$user_id = get_current_user_id();
		$record  = self::read_current( $expected_site_id, $user_id );
		if ( ! self::record_matches( $record, $request_id, $expected_site_id, $user_id ) ||
			'approved' !== $record['state'] || time() >= (int) $record['expires'] ||
			! is_string( $record['expected_version'] ) ||
			! hash_equals( $record['expected_version'], $version ) ) {
			return false;
		}

		global $wpdb;
		$option = self::option_key( $expected_site_id, $user_id );
		$raw    = wp_json_encode( $record );
		if ( ! is_string( $raw ) ) {
			return false;
		}

		// WordPress options are the controlled store for this single bounded
		// per-user request. Matching both columns prevents double execution.
		$deleted = $wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => $option,
				'option_value' => $raw,
			),
			array( '%s', '%s' )
		);
		wp_cache_delete( $option, 'options' );

		if ( 1 !== $deleted ) {
			return false;
		}

		Logger::record(
			'divi5-woocommerce-mcp/consume-self-update-approval',
			array(
				'user_id'          => $user_id,
				'site_id'          => $expected_site_id,
				'expected_version' => $version,
				'state'            => 'consumed',
			)
		);

		return true;
	}

	/**
	 * Constrained to the original WordPress user, not another administrator.
	 */
	public static function can_approve(): bool {
		return DelegatedPermissions::can( 'manage_options' ) && DelegatedPermissions::can( 'update_plugins' );
	}

	public static function valid_id( string $id ): bool {
		return self::MAX_ID_LENGTH === strlen( $id ) && 1 === preg_match( '/^[a-f0-9]{32}$/D', $id );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function read_current( string $site_id, int $user_id ): array {
		if ( '' === $site_id || $user_id < 1 ) {
			return array();
		}

		$stored = get_option( self::option_key( $site_id, $user_id ), '' );
		$parsed = is_string( $stored ) ? json_decode( $stored, true ) : false;
		return is_array( $parsed ) ? $parsed : array();
	}

	/**
	 * @param array<string, mixed> $record Stored request.
	 */
	private static function record_matches( array $record, string $request_id, string $site_id, int $user_id ): bool {
		return isset( $record['request_id'], $record['site_id'], $record['user_id'], $record['state'], $record['expected_version'], $record['expires'] ) &&
			is_string( $record['request_id'] ) && hash_equals( $record['request_id'], $request_id ) &&
			$record['site_id'] === $site_id && $record['user_id'] === $user_id &&
			is_int( $record['expires'] ) && is_string( $record['state'] );
	}

	private static function option_key( string $site_id, int $user_id ): string {
		return self::OPTION_PREFIX . hash( 'sha256', $site_id . ':' . (string) $user_id );
	}

	/**
	 * Atomic state transition: only the exact pending option may become approved.
	 *
	 * @param array<string, mixed> $before Existing state.
	 * @param array<string, mixed> $after  Desired state.
	 */
	private static function compare_and_swap( string $site_id, int $user_id, array $before, array $after ): bool {
		global $wpdb;
		$old = wp_json_encode( $before );
		$new = wp_json_encode( $after );
		if ( ! is_string( $old ) || ! is_string( $new ) ) {
			return false;
		}

		$option  = self::option_key( $site_id, $user_id );
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $new ),
			array(
				'option_name'  => $option,
				'option_value' => $old,
			),
			array( '%s' ),
			array( '%s', '%s' )
		);
		wp_cache_delete( $option, 'options' );
		return 1 === $updated;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code ): array {
		return array(
			'success'    => false,
			'error_code' => $code,
		);
	}

	private function __construct() {
	}
}
