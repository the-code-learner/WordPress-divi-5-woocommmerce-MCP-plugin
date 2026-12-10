<?php
/**
 * Browser preview studio for editable Divi 5 and WooCommerce drafts.
 *
 * WordPress checks the user's authorization, then the on-host Chromium
 * browser renders pixels. The user's browser only DISPLAYS an already
 * rendered PNG. No frontend iframe, external provider or screen sharing.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Admin;

use CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotRenderer;
use CodeLearner\Divi5WooCommerceMCP\Divi\PhpWireframePreview;
use CodeLearner\Divi5WooCommerceMCP\Divi\PhpCssRenderer;
use CodeLearner\Divi5WooCommerceMCP\Divi\GoCssRenderer;

final class PreviewStudio {
	private const PAGE_SLUG    = 'mcp-bridge-preview';
	private const AJAX_NAME    = 'mcp_bridge_preview_capture';
	private const NONCE_ACTION = 'mcp_bridge_preview_capture';

	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'register_page' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_NAME, array( self::class, 'capture' ) );
		add_filter( 'page_row_actions', array( self::class, 'row_action' ), 10, 2 );
		add_filter( 'post_row_actions', array( self::class, 'row_action' ), 10, 2 );
	}

	public static function url( int $post_id = 0 ): string {
		$url = admin_url( 'tools.php?page=' . self::PAGE_SLUG );
		return $post_id > 0 ? (string) add_query_arg( 'post_id', $post_id, $url ) : $url;
	}

	/**
	 * Link an editable draft straight to the browser-based visual QA.
	 *
	 * @param array<string, string> $actions Existing post-table actions.
	 * @param \WP_Post              $post    The row post.
	 * @return array<string, string>
	 */
	public static function row_action( array $actions, $post ): array {
		if ( is_object( $post ) && isset( $post->ID, $post->post_status )
			&& in_array( (string) $post->post_status, array( 'draft', 'pending' ), true )
			&& current_user_can( 'edit_post', $post->ID ) ) {
			$actions['mcp-preview-studio'] = '<a href="' . esc_url( self::url( (int) $post->ID ) ) . '">' .
				esc_html__( 'MCP Preview Studio', 'mcp-bridge-for-divi-woocommerce' ) . '</a>';
		}
		return $actions;
	}

	public static function register_page(): void {
		add_management_page(
			__( 'MCP Preview Studio', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'MCP Preview Studio', 'mcp-bridge-for-divi-woocommerce' ),
			'read',
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
	}

	/**
	 * The admin-only JavaScript requests server-rendered PNG viewports over a
	 * nonce-verified authenticated WordPress AJAX endpoint.
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( 'tools_page_' . self::PAGE_SLUG !== $hook_suffix || ! current_user_can( 'read' ) ) {
			return;
		}

		wp_enqueue_style(
			'mcp-preview-studio',
			plugins_url( 'assets/preview-studio.css', DIVI5_WC_MCP_FILE ),
			array(),
			\CodeLearner\Divi5WooCommerceMCP\Version::NUMBER
		);
		wp_enqueue_script(
			'mcp-preview-studio',
			plugins_url( 'assets/preview-studio.js', DIVI5_WC_MCP_FILE ),
			array(),
			\CodeLearner\Divi5WooCommerceMCP\Version::NUMBER,
			true
		);
		wp_localize_script(
			'mcp-preview-studio',
			'McpPreviewStudio',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( self::NONCE_ACTION ),
				'action'          => self::AJAX_NAME,
				'workingLabel'    => __( 'Generating real browser screenshot…', 'mcp-bridge-for-divi-woocommerce' ),
				'failureLabel'    => __( 'Screenshot unavailable', 'mcp-bridge-for-divi-woocommerce' ),
				'fallbackLabel'   => __( 'PHP structural diagram ONLY; not a visual screenshot or Divi CSS rendering.', 'mcp-bridge-for-divi-woocommerce' ),
				'layoutLabel'     => __( 'PHP approximate geometry ONLY: this is not a faithful page preview, computed CSS or a screenshot.', 'mcp-bridge-for-divi-woocommerce' ),
				'successLabel'    => __( 'Real browser screenshot', 'mcp-bridge-for-divi-woocommerce' ),
				'phpCssLabel'     => __( 'PHP Dompdf/GD CSS2 subset (not a browser screenshot)', 'mcp-bridge-for-divi-woocommerce' ),
				'goCssLabel'      => __( 'Go HTML/CSS subset (not a browser screenshot)', 'mcp-bridge-for-divi-woocommerce' ),
				'unavailableHint' => __( 'No visually faithful PNG is available. The optional PHP diagram buttons show only simplified structure and colors, not the actual Divi design.', 'mcp-bridge-for-divi-woocommerce' ),
			)
		);
	}

	/**
	 * @return array<int, array{width:int,label:string}>
	 */
	public static function viewports(): array {
		return array(
			array(
				'width' => 1440,
				'label' => 'Desktop · 1440px',
			),
			array(
				'width' => 768,
				'label' => 'Tablet · 768px',
			),
			array(
				'width' => 390,
				'label' => 'Mobile · 390px',
			),
		);
	}

	/**
	 * Never allow an untrusted plugin or URL filter to frame another origin.
	 */
	public static function is_same_origin_preview( string $url, string $home ): bool {
		$target = wp_parse_url( $url );
		$site   = wp_parse_url( $home );
		if ( ! is_array( $target ) || ! is_array( $site ) ) {
			return false;
		}
		return isset( $target['host'], $site['host'], $target['scheme'], $site['scheme'] )
			&& in_array( strtolower( (string) $target['scheme'] ), array( 'https', 'http' ), true )
			&& strtolower( (string) $target['scheme'] ) === strtolower( (string) $site['scheme'] )
			&& strtolower( (string) $target['host'] ) === strtolower( (string) $site['host'] )
			&& (int) ( $target['port'] ?? ( 'https' === $target['scheme'] ? 443 : 80 ) )
				=== (int) ( $site['port'] ?? ( 'https' === $site['scheme'] ? 443 : 80 ) )
			&& ! isset( $target['user'] )
			&& ! isset( $target['pass'] )
			&& ! isset( $target['fragment'] );
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'read' ) || get_current_user_id() <= 0 ) {
			wp_die( esc_html__( 'Sign in to WordPress to use the preview studio.', 'mcp-bridge-for-divi-woocommerce' ) );
		}

		$recent = get_posts(
			array(
				'post_type'        => array( 'page', 'post', 'product' ),
				'post_status'      => array( 'draft', 'pending' ),
				'posts_per_page'   => 50,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => false,
			)
		);
		$recent = array_values(
			array_filter(
				$recent,
				static function ( $post ): bool {
					return is_object( $post ) && current_user_can( 'edit_post', $post->ID );
				}
			)
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post selection, never a mutation.
		$post_id     = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0;
		$post        = $post_id > 0 ? get_post( $post_id ) : ( isset( $recent[0] ) ? $recent[0] : null );
		$authorized  = is_object( $post ) && current_user_can( 'edit_post', $post->ID );
		$preview_url = '';
		if ( $authorized ) {
			$candidate   = get_preview_post_link( $post );
			$preview_url = is_string( $candidate ) && self::is_same_origin_preview( $candidate, home_url( '/' ) ) ? $candidate : '';
		}
		$engine               = ScreenshotRenderer::capability();
		$screenshot_available = 'supported' === ( $engine['status'] ?? '' );
		$php_css_available    = true === ( PhpCssRenderer::capability()['available'] ?? false );
		$go_css_available     = true === ( GoCssRenderer::capability()['available'] ?? false );
		?>
		<div class="wrap mcp-preview-studio">
			<h1><?php esc_html_e( 'MCP Preview Studio', 'mcp-bridge-for-divi-woocommerce' ); ?></h1>
			<p><?php esc_html_e( 'Use Chromium for real frontend screenshots, or explicitly select Go (when host executables work) or PHP/GD (without any child process) for native Divi CSS subset previews. Subset renderers cannot replace full browser CSS/JavaScript. No outside browser or screenshot service.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
			<form method="get" action="<?php echo esc_url( admin_url( 'tools.php' ) ); ?>" class="mcp-preview-select">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
				<label for="mcp-preview-post"><?php esc_html_e( 'Select a draft', 'mcp-bridge-for-divi-woocommerce' ); ?></label>
				<select id="mcp-preview-post" name="post_id">
					<?php foreach ( $recent as $draft ) : ?>
						<option value="<?php echo esc_attr( (string) $draft->ID ); ?>" <?php selected( is_object( $post ) ? $post->ID : 0, $draft->ID ); ?>>
							<?php echo esc_html( sprintf( '%s (#%d) — %s', get_the_title( $draft ), $draft->ID, $draft->post_type ) ); ?>
						</option>
					<?php endforeach; ?>
					<?php if ( $authorized && ! in_array( $post->ID, array_map( 'intval', wp_list_pluck( $recent, 'ID' ) ), true ) ) : ?>
						<option value="<?php echo esc_attr( (string) $post->ID ); ?>" selected="selected"><?php echo esc_html( sprintf( '%s (#%d)', get_the_title( $post ), $post->ID ) ); ?></option>
					<?php endif; ?>
				</select>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Load preview', 'mcp-bridge-for-divi-woocommerce' ); ?></button>
			</form>

			<?php if ( ! $authorized || '' === $preview_url ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Select an editable draft with a valid same-site WordPress preview URL. This tool cannot show posts you cannot edit.', 'mcp-bridge-for-divi-woocommerce' ); ?></p></div>
			<?php else : ?>
				<div class="mcp-preview-toolbar" id="mcp-preview-toolbar" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">
					<div class="mcp-preview-viewport-controls" role="group" aria-label="<?php esc_attr_e( 'Preview viewport', 'mcp-bridge-for-divi-woocommerce' ); ?>">
						<?php foreach ( self::viewports() as $index => $viewport ) : ?>
							<button type="button" class="button mcp-preview-size<?php echo 0 === $index ? ' button-primary' : ''; ?>" data-width="<?php echo esc_attr( (string) $viewport['width'] ); ?>" aria-pressed="<?php echo 0 === $index ? 'true' : 'false'; ?>"><?php echo esc_html( $viewport['label'] ); ?></button>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button" id="mcp-preview-refresh"><?php esc_html_e( 'Refresh', 'mcp-bridge-for-divi-woocommerce' ); ?></button>
					<a class="button" href="<?php echo esc_url( get_edit_post_link( $post->ID, '' ) ); ?>"><?php esc_html_e( 'Edit in WordPress / Divi', 'mcp-bridge-for-divi-woocommerce' ); ?></a>
				</div>
				<div class="mcp-preview-frame-shell">
					<img id="mcp-preview-image" alt="<?php esc_attr_e( 'Real PNG rendered by Chromium on the WordPress hosting server', 'mcp-bridge-for-divi-woocommerce' ); ?>" hidden="hidden" />
				</div>
				<div class="mcp-preview-capture">
					<h2><?php esc_html_e( 'Real browser screenshot for MCP', 'mcp-bridge-for-divi-woocommerce' ); ?></h2>
					<?php if ( $screenshot_available ) : ?>
						<p><?php esc_html_e( 'Capture real PNG pixels with the Chromium browser bundled inside this WordPress plugin; no external screenshot service.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
						<button type="button" class="button button-primary" id="mcp-preview-capture"><?php esc_html_e( 'Capture screenshot', 'mcp-bridge-for-divi-woocommerce' ); ?></button>
					<?php else : ?>
						<p><?php esc_html_e( 'The browser binary must be executable on this WordPress server. Check local browser diagnostics under Settings > MCP Bridge; no remote rendering service will be contacted.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=mcp-bridge-settings' ) ); ?>"><?php esc_html_e( 'Renderer configuration status', 'mcp-bridge-for-divi-woocommerce' ); ?></a>
					<?php endif; ?>
					<?php if ( $go_css_available ) : ?>
						<p><button type="button" class="button" id="mcp-preview-go-css"><?php esc_html_e( 'Go CSS subset preview (not Chromium)', 'mcp-bridge-for-divi-woocommerce' ); ?></button></p>
					<?php else : ?>
						<p><?php esc_html_e( 'Go CSS engine unavailable on this host (missing verified binary or process permission).', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
					<?php endif; ?>
					<?php if ( $php_css_available ) : ?>
						<p><button type="button" class="button" id="mcp-preview-php-css"><?php esc_html_e( 'PHP + GD CSS subset preview (no executable)', 'mcp-bridge-for-divi-woocommerce' ); ?></button></p>
					<?php else : ?>
						<p><?php esc_html_e( 'PHP CSS rendering unavailable: requires GD, DOM and bundled Dompdf.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
					<?php endif; ?>
					<p><button type="button" class="button" id="mcp-preview-layout"><?php esc_html_e( 'PHP geometric sketch (not faithful to the page)', 'mcp-bridge-for-divi-woocommerce' ); ?></button></p>
					<p><button type="button" class="button" id="mcp-preview-wireframe"><?php esc_html_e( 'PHP schematic fallback (not a screenshot)', 'mcp-bridge-for-divi-woocommerce' ); ?></button></p>
					<p><?php esc_html_e( 'PHP modes are diagnostic diagrams only, selected manually. They do not reproduce the page visual design, typography, spacing, CSS, images, JavaScript, or responsive appearance. A failed Chromium capture is never replaced automatically by a PHP image.', 'mcp-bridge-for-divi-woocommerce' ); ?></p>
					<p id="mcp-preview-result" role="status" aria-live="polite"></p>
					<p><a class="button" id="mcp-preview-download" hidden="hidden" download="divi-draft-preview.png"><?php esc_html_e( 'Download PNG', 'mcp-bridge-for-divi-woocommerce' ); ?></a></p>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Authenticated, nonce-checked binary output; never exposes signed draft URLs.
	 * Successful screenshot bytes are validated by ScreenshotRenderer::render().
	 */
	public static function capture(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'read' ) ) {
			wp_send_json_error( array( 'error_code' => 'permission_denied' ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Protected above.
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'error_code' => 'permission_denied' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Protected above.
		$width = isset( $_POST['width'] ) ? absint( wp_unslash( $_POST['width'] ) ) : 1440;
		if ( ! in_array( $width, array( 1440, 768, 390 ), true ) ) {
			wp_send_json_error( array( 'error_code' => 'invalid_viewport_width' ), 400 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Protected above.
		$mode = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'browser';
		if ( ! in_array( $mode, array( 'browser', 'go_css', 'php_css', 'wireframe', 'layout' ), true ) ) {
			wp_send_json_error( array( 'error_code' => 'invalid_preview_mode' ), 400 );
		}
		switch ( $mode ) {
			case 'wireframe':
				$result = PhpWireframePreview::render( $post_id, $width, 800 );
				break;
			case 'layout':
				$result = PhpWireframePreview::render_layout( $post_id, $width, 800 );
				break;
			case 'php_css':
				$result = PhpCssRenderer::render( $post_id, $width, 800 );
				break;
			case 'go_css':
				$result = GoCssRenderer::render( $post_id, $width, 800 );
				break;
			default:
				$result = ScreenshotRenderer::render( $post_id, $width, false, 800, 'png' );
				break;
		}
		if ( true !== ( $result['success'] ?? false ) || ! isset( $result['results'] ) || ! is_string( $result['results'] ) ) {
			wp_send_json_error(
				array(
					'error_code' => isset( $result['error_code'] ) ? (string) $result['error_code'] : 'render_failed',
					'message'    => isset( $result['error_message'] ) ? (string) $result['error_message'] : 'Browser screenshot unavailable.',
				),
				503
			);
		}

		nocache_headers();
		header( 'Content-Type: image/png' );
		$kinds = array(
			'wireframe' => 'structural-wireframe',
			'layout'    => 'layout-approximation',
			'php_css'   => 'php-css-subset',
			'go_css'    => 'go-css-subset',
			'browser'   => 'browser-screenshot',
		);
		header( 'X-MCP-Preview-Kind: ' . $kinds[ $mode ] );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: inline; filename="divi-' . $kinds[ $mode ] . '-' . $post_id . '-' . $width . '.png"' );
		echo $result['results']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Verified raw PNG bytes, never HTML.
		wp_die();
	}

	private function __construct() {
	}
}
