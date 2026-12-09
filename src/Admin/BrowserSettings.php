<?php
/**
 * Guided remote-browser configuration in the WordPress administration.
 *
 * The remote Chromium browser runs at Cloudflare, not in PHP. WordPress keeps
 * the site-specific API credentials encrypted with a key derived from the
 * WordPress salts. Decryption fails closed if salts or crypto are unavailable.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Admin;

use CodeLearner\Divi5WooCommerceMCP\Divi\CloudflareScreenshotEngine;

final class BrowserSettings {
	public const OPTION_CREDENTIALS = 'mcp_bridge_browser_credentials';

	private const SAVE_ACTION  = 'mcp_bridge_browser_save';
	private const CLEAR_ACTION = 'mcp_bridge_browser_clear';
	private const TEST_ACTION  = 'mcp_bridge_browser_test';
	private const NONCE_ACTION = 'mcp_bridge_browser_manage';

	public static function hooks(): void {
		add_action( 'admin_post_' . self::SAVE_ACTION, array( self::class, 'save' ) );
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( self::class, 'clear' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( self::class, 'test_connection' ) );
	}

	/**
	 * Decrypt credentials only for the trusted server-side screenshot engine.
	 *
	 * @return array{account_id:string,api_token:string}|null
	 */
	public static function credentials(): ?array {
		if ( ! function_exists( 'get_option' ) ) {
			return null;
		}

		$saved = get_option( self::OPTION_CREDENTIALS, array() );
		if ( ! is_array( $saved ) || empty( $saved['account_id'] ) || empty( $saved['encrypted_token'] )
			|| ! is_string( $saved['account_id'] ) || ! is_string( $saved['encrypted_token'] ) ) {
			return null;
		}
		if ( ! self::valid_account_id( $saved['account_id'] ) ) {
			return null;
		}
		$token = self::decrypt( $saved['encrypted_token'] );
		if ( null === $token || ! self::valid_api_token( $token ) ) {
			return null;
		}

		return array(
			'account_id' => $saved['account_id'],
			'api_token'  => $token,
		);
	}

	public static function is_configured(): bool {
		return null !== self::credentials();
	}

	/**
	 * Credentials can be written only from an authenticated WordPress
	 * administration form, never through an unauthenticated REST/MCP endpoint.
	 */
	public static function save(): void {
		self::authorize();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Protected by authorize().
		$account_id = isset( $_POST['account_id'] ) && is_string( $_POST['account_id'] ) ? trim( wp_unslash( $_POST['account_id'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Protected by authorize().
		$token = isset( $_POST['api_token'] ) && is_string( $_POST['api_token'] ) ? trim( wp_unslash( $_POST['api_token'] ) ) : '';

		if ( ! self::valid_account_id( $account_id ) || ! self::valid_api_token( $token ) ) {
			self::redirect( 'invalid_credentials' );
		}

		$encrypted = self::encrypt( $token );
		if ( null === $encrypted ) {
			self::redirect( 'encryption_unavailable' );
		}

		// Explicit autoload=false prevents loading secrets for ordinary visitors.
		$saved = update_option(
			self::OPTION_CREDENTIALS,
			array(
				'account_id'      => strtolower( $account_id ),
				'encrypted_token' => $encrypted,
			),
			false
		);
		if ( false === $saved && ! self::is_configured() ) {
			self::redirect( 'not_saved' );
		}
		self::redirect( 'saved' );
	}

	public static function clear(): void {
		self::authorize();
		delete_option( self::OPTION_CREDENTIALS );
		self::redirect( 'disconnected' );
	}

	/**
	 * Actual provider health test on the public homepage, not a private draft.
	 * A successful status requires genuine PNG bytes, not just HTTP 200.
	 */
	public static function test_connection(): void {
		self::authorize();
		$engine = new CloudflareScreenshotEngine();
		if ( ! $engine->is_available() ) {
			self::redirect( 'not_configured' );
		}
		$result = $engine->render(
			array(
				'url'       => home_url( '/' ),
				'width'     => 390,
				'height'    => 320,
				'full_page' => false,
				'format'    => 'png',
				'max_bytes' => 1000000,
			)
		);
		if ( true === ( $result['success'] ?? false )
			&& is_string( $result['image_data'] ?? null )
			&& 0 === strpos( $result['image_data'], "\x89PNG\r\n\x1a\n" )
			&& function_exists( 'getimagesizefromstring' )
		) {
			$dimensions = getimagesizefromstring( $result['image_data'] );
			if ( is_array( $dimensions ) && 390 === ( $dimensions[0] ?? 0 ) && 320 === ( $dimensions[1] ?? 0 ) ) {
				self::redirect( 'connected' );
			}
		}
		$error = isset( $result['error_code'] ) && is_string( $result['error_code'] ) ? $result['error_code'] : 'render_failed';
		self::redirect( in_array( $error, array( 'render_provider_rate_limited', 'render_provider_unauthorized' ), true ) ? $error : 'test_failed' );
	}

	public static function render(): void {
		$configured = self::is_configured();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status from a nonce-protected admin-post redirect.
		$status     = isset( $_GET['mcp_browser_status'] ) && is_string( $_GET['mcp_browser_status'] ) ? sanitize_key( wp_unslash( $_GET['mcp_browser_status'] ) ) : '';
		$messages = array(
			'saved'                        => __( 'Credentials encrypted and saved. Run the connection test.', 'mcp-bridge-for-divi-woocommerce' ),
			'connected'                    => __( 'Connection tested: Cloudflare returned a valid browser screenshot.', 'mcp-bridge-for-divi-woocommerce' ),
			'disconnected'                 => __( 'Remote browser disconnected and stored credentials deleted.', 'mcp-bridge-for-divi-woocommerce' ),
			'invalid_credentials'          => __( 'Account ID or token format is invalid.', 'mcp-bridge-for-divi-woocommerce' ),
			'encryption_unavailable'       => __( 'Unable to encrypt the browser token securely on this WordPress server.', 'mcp-bridge-for-divi-woocommerce' ),
			'not_saved'                    => __( 'The browser credentials were not saved.', 'mcp-bridge-for-divi-woocommerce' ),
			'not_configured'               => __( 'Connect the remote browser first.', 'mcp-bridge-for-divi-woocommerce' ),
			'render_provider_rate_limited' => __( 'Cloudflare rate limit or browser quota reached. Try later or check your plan.', 'mcp-bridge-for-divi-woocommerce' ),
			'render_provider_unauthorized' => __( 'Cloudflare denied access. Check the token scope and account ID.', 'mcp-bridge-for-divi-woocommerce' ),
			'test_failed'                  => __( 'Browser test failed. Check connectivity, Cloudflare quota, and outbound HTTPS.', 'mcp-bridge-for-divi-woocommerce' ),
		);
		?>
		<hr />
		<h2><?php esc_html_e( 'Remote browser — guided connection', 'mcp-bridge-for-divi-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'The browser runs remotely in Cloudflare Chromium; nothing needs installing on your hosting server. Connect it once here, then use Tools → MCP Preview Studio to capture actual desktop/mobile pixels.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
		<p><strong><?php echo esc_html( $configured ? __( 'Credentials saved (connection not necessarily tested)', 'mcp-bridge-for-divi-woocommerce' ) : __( 'Not connected', 'mcp-bridge-for-divi-woocommerce' ) ); ?></strong></p>
		<?php if ( isset( $messages[ $status ] ) ) : ?>
			<p role="status"><?php echo esc_html( $messages[ $status ] ); ?></p>
		<?php endif; ?>
		<?php if ( defined( 'DIVI5_WC_MCP_CF_ACCOUNT_ID' ) || defined( 'DIVI5_WC_MCP_CF_API_TOKEN' ) ) : ?>
			<p><?php esc_html_e( 'Server wp-config.php constants are active and override dashboard credentials. Remove those constants before switching entirely to dashboard management.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
		<?php endif; ?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
			<?php wp_nonce_field( self::NONCE_ACTION ); ?>
			<p><label for="mcp-browser-account"><?php esc_html_e( 'Cloudflare Account ID (32 hexadecimal characters)', 'mcp-bridge-for-divi-woocommerce' ); ?></label></p>
			<p><input id="mcp-browser-account" class="regular-text" name="account_id" type="text" maxlength="32" autocomplete="off" spellcheck="false" required="required" /></p>
			<p><label for="mcp-browser-api-token"><?php esc_html_e( 'Browser Rendering API token', 'mcp-bridge-for-divi-woocommerce' ); ?></label></p>
			<p><input id="mcp-browser-api-token" class="regular-text" name="api_token" type="password" maxlength="512" autocomplete="new-password" spellcheck="false" required="required" /></p>
			<p><?php esc_html_e( 'The key is never displayed again. Changing it replaces the previous encrypted key. The remote browser processes draft previews, so connect only if you accept processing by Cloudflare.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
			<?php submit_button( __( 'Connect remote browser', 'mcp-bridge-for-divi-woocommerce' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php if ( $configured ) : ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" style="display:inline-block;margin-right:8px">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::TEST_ACTION ); ?>" />
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<?php submit_button( __( 'Test connection and PNG', 'mcp-bridge-for-divi-woocommerce' ), 'secondary', 'submit', false ); ?>
			</form>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" style="display:inline-block">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_ACTION ); ?>" />
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<?php submit_button( __( 'Disconnect browser', 'mcp-bridge-for-divi-woocommerce' ), 'delete', 'submit', false ); ?>
			</form>
		<?php endif; ?>
		<p><?php esc_html_e( 'Create a scoped API token in Cloudflare with Browser Rendering edit permission for your account, then paste its Account ID and token here. No SSH, Composer, Chromium, wp-config.php edits or separate WordPress plugin are required.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * @return string|null Encrypted blob safe for WordPress option storage.
	 */
	public static function encrypt( string $token ): ?string {
		$key = self::encryption_key();
		if ( null === $key || ! function_exists( 'openssl_encrypt' ) || ! self::valid_api_token( $token ) ) {
			return null;
		}
		try {
			$iv = random_bytes( 12 );
		} catch ( \Throwable $throwable ) {
			return null;
		}
		$tag        = '';
		$ciphertext = openssl_encrypt( $token, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		if ( ! is_string( $ciphertext ) || 16 !== strlen( $tag ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary AES-GCM ciphertext is encoded for safe WordPress option storage, not to obfuscate code.
		return base64_encode( "\x01" . $iv . $tag . $ciphertext );
	}

	public static function decrypt( string $blob ): ?string {
		$key = self::encryption_key();
		if ( null === $key || ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode authenticated encrypted storage bytes, never executable code.
		$data = base64_decode( $blob, true );
		if ( ! is_string( $data ) || strlen( $data ) < 49 || "\x01" !== substr( $data, 0, 1 ) ) {
			return null;
		}
		$token = openssl_decrypt(
			substr( $data, 29 ),
			'aes-256-gcm',
			$key,
			OPENSSL_RAW_DATA,
			substr( $data, 1, 12 ),
			substr( $data, 13, 16 )
		);
		return is_string( $token ) && self::valid_api_token( $token ) ? $token : null;
	}

	private static function valid_account_id( string $value ): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}$/iD', $value );
	}

	private static function valid_api_token( string $value ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9._~+\/=\-]{20,512}$/D', $value );
	}

	private static function encryption_key(): ?string {
		if ( ! function_exists( 'wp_salt' ) ) {
			return null;
		}
		$salt = (string) wp_salt( 'auth' ) . (string) wp_salt( 'secure_auth' );
		if ( strlen( $salt ) < 32 ) {
			return null;
		}
		return hash( 'sha256', $salt . '|mcp-bridge-browser-v1', true );
	}

	private static function authorize(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot configure the remote browser.', 'mcp-bridge-for-divi-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE_ACTION );
	}

	private static function redirect( string $code ): void {
		wp_safe_redirect(
			add_query_arg( 'mcp_browser_status', $code, admin_url( 'options-general.php?page=mcp-bridge-settings' ) )
		);
		exit;
	}

	private function __construct() {
	}
}
