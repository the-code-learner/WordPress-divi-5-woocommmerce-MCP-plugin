<?php
/**
 * WordPress dashboard for selecting, previewing and explicitly restoring
 * complete Divi page snapshots. No external renderer is required for humans.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Admin;

use CodeLearner\Divi5WooCommerceMCP\Divi\PageHistory;

final class DiviHistoryAdmin {
	private const SLUG = 'mcp-divi-history';

	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'add_meta_boxes_page', array( self::class, 'meta_box' ) );
		add_action( 'add_meta_boxes_post', array( self::class, 'meta_box' ) );
		add_filter( 'page_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_mcp_divi_restore_history', array( self::class, 'restore' ) );
	}

	public static function menu(): void {
		// Respect sites with custom page-only editing roles. Page contents
		// are still checked against each actual post's edit_post capability.
		$menu_capability = current_user_can( 'edit_posts' ) ? 'edit_posts' : 'edit_pages';
		add_management_page(
			__( 'Divi page versions', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Divi page versions', 'mcp-bridge-for-divi-woocommerce' ),
			$menu_capability,
			self::SLUG,
			array( self::class, 'page' )
		);
	}

	/** Allow editors to open version history directly from Pages/Posts. */
	public static function row_actions( array $actions, \WP_Post $post ): array {
		if ( in_array( $post->post_type, array( 'page', 'post' ), true ) &&
			current_user_can( 'edit_post', (int) $post->ID ) ) {
			$actions['mcp_divi_versions'] = '<a href="' . esc_url( self::admin_url( (int) $post->ID ) ) . '">' .
				esc_html__( 'Divi versions', 'mcp-bridge-for-divi-woocommerce' ) . '</a>';
		}
		return $actions;
	}

	public static function meta_box( \WP_Post $post ): void {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		add_meta_box(
			'mcp-divi-history-meta',
			__( 'Divi version history', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'sidebar' ),
			$post->post_type,
			'side',
			'default'
		);
	}

	private static function admin_url( int $post_id, string $reference = '', int $width = 768, int $before_id = 0 ): string {
		$url = add_query_arg(
			array(
				'page'    => self::SLUG,
				'post_id' => $post_id,
				'width'   => $width,
			),
			admin_url( 'tools.php' )
		);
		if ( $before_id > 0 ) {
			$url = add_query_arg( 'before_id', $before_id, $url );
		}
		return '' !== $reference ? add_query_arg( 'revision_ref', $reference, $url ) : $url;
	}

	public static function sidebar( \WP_Post $post ): void {
		echo '<p>' . esc_html__( 'Every version is a complete page snapshot. Older WordPress revisions also remain readable.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
		$items = PageHistory::listing( (int) $post->ID, 5 );
		if ( empty( $items ) ) {
			echo '<p>' . esc_html__( 'No saved versions yet. The next page save creates history.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
		} else {
			echo '<ul>';
			foreach ( $items as $item ) {
				echo '<li><a href="' . esc_url( self::admin_url( (int) $post->ID, $item['id'] ) ) . '">';
				echo esc_html( $item['date_gmt'] . ' UTC — ' . $item['id'] );
				echo '</a></li>';
			}
			echo '</ul>';
		}
		echo '<p><a class="button button-secondary" href="' . esc_url( self::admin_url( (int) $post->ID ) ) . '">';
		echo esc_html__( 'Open page history', 'mcp-bridge-for-divi-woocommerce' ) . '</a></p>';
	}

	public static function page(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- These GET parameters only select a read-only admin view; edit_post is checked before any history content is shown.
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		echo '<div class="wrap"><h1>' . esc_html__( 'Divi page history', 'mcp-bridge-for-divi-woocommerce' ) . '</h1>';
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			echo '<p>' . esc_html__( 'Open a WordPress page or post in the editor and select Divi version history.', 'mcp-bridge-for-divi-woocommerce' ) . '</p></div>';
			return;
		}
		$post = get_post( $post_id );
		if ( ! ( $post instanceof \WP_Post ) || ! in_array( $post->post_type, array( 'page', 'post' ), true ) ) {
			echo '<p>' . esc_html__( 'This page is unavailable.', 'mcp-bridge-for-divi-woocommerce' ) . '</p></div>';
			return;
		}
		$reference = isset( $_GET['revision_ref'] ) && is_string( $_GET['revision_ref'] )
			? sanitize_text_field( wp_unslash( $_GET['revision_ref'] ) ) : '';
		$snapshot  = '' !== $reference ? PageHistory::snapshot( $post_id, $reference ) : null;
		$width     = isset( $_GET['width'] ) ? absint( $_GET['width'] ) : 768;
		$before_id = isset( $_GET['before_id'] ) ? absint( $_GET['before_id'] ) : 0;
		if ( ! in_array( $width, array( 390, 768, 1440 ), true ) ) {
			$width = 768;
		}
		$notice = isset( $_GET['history_notice'] ) && is_string( $_GET['history_notice'] )
			? sanitize_key( wp_unslash( $_GET['history_notice'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'restored' === $notice ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Version restored as a new complete page commit. All previous versions remain in history.', 'mcp-bridge-for-divi-woocommerce' ) . '</p></div>';
		} elseif ( 'stale_document_token' === $notice || 'draft_required' === $notice || 'restore_failed' === $notice || 'history_commit_failed' === $notice ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The page changed, is not an editable draft, or the restore/history commit failed. Review the current page before retrying; a failed history commit may still have changed the page.', 'mcp-bridge-for-divi-woocommerce' ) . '</p></div>';
		}
		echo '<p><strong>' . esc_html( get_the_title( $post_id ) ) . '</strong> — #' . esc_html( (string) $post_id ) . '</p>';
		echo '<p>' . esc_html__( 'Select a full snapshot to preview. Nothing changes until you explicitly confirm a restore.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
		$history_page = PageHistory::listing_page( $post_id, 50, $before_id );
		$items        = $history_page['versions'];
		if ( empty( $items ) ) {
			echo '<p>' . esc_html__( 'No snapshots have been recorded for this page yet.', 'mcp-bridge-for-divi-woocommerce' ) . '</p></div>';
			return;
		}
		echo '<div style="display:grid;grid-template-columns:minmax(210px,280px) minmax(350px,1fr);gap:20px;align-items:start;">';
		echo '<section aria-label="' . esc_attr__( 'Saved full-page versions', 'mcp-bridge-for-divi-woocommerce' ) . '"><h2>' . esc_html__( 'Saved versions', 'mcp-bridge-for-divi-woocommerce' ) . '</h2><ol>';
		foreach ( $items as $item ) {
			$selected = '' !== $reference && $reference === $item['id'];
			echo '<li' . ( $selected ? ' style="font-weight:bold;"' : '' ) . '><a href="' . esc_url( self::admin_url( $post_id, $item['id'], $width, $before_id ) ) . '">';
			echo esc_html( $item['date_gmt'] . ' UTC' ) . '</a><div>';
			echo esc_html( $item['source'] . ' · ' . $item['id'] ) . '</div>';
			echo '<small>' . esc_html( $item['message'] ) . '</small></li>';
		}
		echo '</ol>';
		if ( $before_id > 0 ) {
			echo '<p><a href="' . esc_url( self::admin_url( $post_id ) ) . '">' .
				esc_html__( 'Latest versions', 'mcp-bridge-for-divi-woocommerce' ) . '</a></p>';
		}
		if ( $history_page['has_more'] && $history_page['next_before_id'] ) {
			echo '<p><a href="' . esc_url( self::admin_url( $post_id, '', $width, (int) $history_page['next_before_id'] ) ) . '">' .
				esc_html__( 'Older versions', 'mcp-bridge-for-divi-woocommerce' ) . '</a></p>';
		}
		echo '</section><section aria-label="' . esc_attr__( 'Historical page preview', 'mcp-bridge-for-divi-woocommerce' ) . '">';
		if ( null === $snapshot ) {
			echo '<h2>' . esc_html__( 'Select a version', 'mcp-bridge-for-divi-woocommerce' ) . '</h2><p>' . esc_html__( 'The saved page preview and differences appear here.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
		} else {
			$fields  = $snapshot['fields'];
			$current = PageHistory::current_fields( $post_id );
			echo '<h2>' . esc_html__( 'Full snapshot preview', 'mcp-bridge-for-divi-woocommerce' ) . ' — ' . esc_html( $reference ) . '</h2>';
			echo '<p>' . esc_html__( 'Authenticated in-browser preview of saved Divi content. External global presets/assets may reflect their current site state.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
			echo '<p>';
			foreach ( array(
				390  => 'Phone',
				768  => 'Tablet',
				1440 => 'Desktop',
			) as $size => $label ) {
				echo '<a style="margin-right:12px;" href="' . esc_url( self::admin_url( $post_id, $reference, $size, $before_id ) ) . '">' . esc_html( $label ) . '</a>';
			}
			echo '</p>';
			$url = PageHistory::preview_url( $post_id, $reference );
			if ( null !== $url ) {
				echo '<div style="max-width:100%;overflow:auto;background:#eee;padding:10px;">';
				echo '<iframe title="' . esc_attr__( 'Saved Divi page version', 'mcp-bridge-for-divi-woocommerce' ) . '" src="' . esc_url( $url ) . '" style="width:' . esc_attr( (string) $width ) . 'px;height:560px;border:1px solid #999;background:white;" loading="lazy"></iframe></div>';
			} else {
				echo '<p>' . esc_html__( 'This historic frontend preview cannot be opened in the current session.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
			}
			if ( is_array( $current ) ) {
				echo '<h3>' . esc_html__( 'Compare with current page', 'mcp-bridge-for-divi-woocommerce' ) . '</h3><ul>';
				echo '<li>' . esc_html( $current['post_title'] === $fields['post_title'] ? 'Title unchanged' : 'Title changed' ) . '</li>';
				echo '<li>' . esc_html( $current['post_content'] === $fields['post_content'] ? 'Native Divi content unchanged' : 'Native Divi content differs' ) . '</li>';
				echo '<li>' . esc_html( 'Saved content: ' . strlen( $fields['post_content'] ) . ' bytes; current: ' . strlen( $current['post_content'] ) . ' bytes' ) . '</li></ul>';
			}
			if ( in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
				echo '<h3>' . esc_html__( 'Restore this complete snapshot', 'mcp-bridge-for-divi-woocommerce' ) . '</h3>';
				echo '<p>' . esc_html__( 'Confirmation creates a NEW full-page version. It does not erase any older commit.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="mcp_divi_restore_history"/>';
				echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $post_id ) . '"/>';
				echo '<input type="hidden" name="revision_ref" value="' . esc_attr( $reference ) . '"/>';
				echo '<input type="hidden" name="expected_document_token" value="' . esc_attr( (string) PageHistory::current_token( $post_id ) ) . '"/>';
				echo '<input type="hidden" name="expected_fields_sha" value="' . esc_attr( (string) PageHistory::current_fingerprint( $post_id ) ) . '"/>';
				wp_nonce_field( 'mcp_divi_restore_' . $post_id . '_' . $reference );
				echo '<p><button class="button button-primary" type="submit">' . esc_html__( 'Confirm: restore as new version', 'mcp-bridge-for-divi-woocommerce' ) . '</button></p></form>';
			} else {
				echo '<p>' . esc_html__( 'Viewing is allowed, but restoring a published/private page directly is disabled. Create an editable draft first.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
			}
		}
		echo '</section></div></div>';
	}

	public static function restore(): void {
		$post_id   = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$reference = isset( $_POST['revision_ref'] ) && is_string( $_POST['revision_ref'] ) ?
			sanitize_text_field( wp_unslash( $_POST['revision_ref'] ) ) : '';
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ||
			! preg_match( '/^(snap|wp):[1-9][0-9]*$/D', $reference ) ) {
			wp_die( esc_html__( 'You cannot restore that page or version.', 'mcp-bridge-for-divi-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'mcp_divi_restore_' . $post_id . '_' . $reference );
		$expected_token = isset( $_POST['expected_document_token'] ) && is_string( $_POST['expected_document_token'] )
			? sanitize_text_field( wp_unslash( $_POST['expected_document_token'] ) ) : '';
		$expected_sha   = isset( $_POST['expected_fields_sha'] ) && is_string( $_POST['expected_fields_sha'] )
			? sanitize_text_field( wp_unslash( $_POST['expected_fields_sha'] ) ) : '';
		$result         = PageHistory::restore( $post_id, $reference, $expected_token, $expected_sha, false );
		$code           = true === ( $result['success'] ?? false ) ? 'restored' : (string) ( $result['error_code'] ?? 'restore_failed' );
		if ( ! in_array( $code, array( 'restored', 'stale_document_token', 'draft_required', 'history_commit_failed' ), true ) ) {
			$code = 'restore_failed';
		}
		wp_safe_redirect( add_query_arg( 'history_notice', $code, self::admin_url( $post_id ) ) );
		exit;
	}

	private function __construct() {}
}
