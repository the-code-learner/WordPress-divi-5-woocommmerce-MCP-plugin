<?php
/**
 * Linear, full-content Divi snapshot history stored entirely within WordPress.
 *
 * Every commit contains the exact native Gutenberg/Divi post_content and the
 * page title/excerpt. Snapshots are never deltas. Restore creates a new commit.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;

final class PageHistory {
	const POST_TYPE                        = 'mcp_divi_snapshot';
	const MAX_BYTES                        = 8388608;
	const MAX_LIST                         = 50;
	private const CLEANUP_BATCH_SIZE       = 100;
	private const CLEANUP_EVENT            = 'mcp_divi_history_cleanup';
	private const CLEANUP_OPTION_PREFIX    = 'mcp_divi_history_cleanup_';
	private const CLEANUP_CURSOR_OPTION    = 'mcp_divi_history_scan_position';
	private static bool $recording         = false;
	private static array $mcp_sources      = array();
	private static array $suppress_capture = array();

	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register_type' ), 0 );
		add_action( 'post_updated', array( self::class, 'post_updated' ), 20, 3 );
		add_action( 'wp_after_insert_post', array( self::class, 'post_inserted' ), 20, 3 );
		add_action( 'init', array( self::class, 'prepare_preview' ), 20 );
		add_action( 'before_delete_post', array( self::class, 'delete_page_history' ), 10, 2 );
		add_action( self::CLEANUP_EVENT, array( self::class, 'cleanup_scheduled' ), 10, 1 );
		add_action( 'admin_init', array( self::class, 'cleanup_admin' ), 100 );
	}

	/**
	 * Delete one bounded batch before WordPress permanently deletes a page.
	 *
	 * A large journal is never silently capped at 10,000 rows. Remaining
	 * private copies are marked for retry before this request ends. WP-Cron
	 * resumes the work, or an authorized administrator visit recovers it when
	 * WP-Cron is disabled/missed; both paths are idempotent and local-only.
	 */
	public static function delete_page_history( int $post_id, \WP_Post $post ): void {
		if ( ! in_array( $post->post_type, array( 'page', 'post' ), true ) ) {
			return;
		}
		if ( self::delete_snapshot_batch( $post_id ) ) {
			self::queue_cleanup( $post_id );
		}
	}

	/**
	 * Never load all history content into PHP: each query fetches only IDs.
	 * The WordPress deletion API still loads each individual row to run the
	 * normal associated cleanup hooks, intentionally capped per request.
	 */
	private static function snapshot_ids( int $post_id, int $limit ): array {
		$entries = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'any',
				'post_parent'            => $post_id,
				'posts_per_page'         => $limit,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'suppress_filters'       => true,
			)
		);
		return is_array( $entries ) ? array_map( 'intval', $entries ) : array();
	}

	/** Return true if the page still has private snapshots to purge. */
	private static function delete_snapshot_batch( int $post_id ): bool {
		if ( $post_id < 1 ) {
			return false;
		}
		$ids = self::snapshot_ids( $post_id, self::CLEANUP_BATCH_SIZE );
		foreach ( $ids as $id ) {
			$entry = get_post( $id );
			// Check again after querying: never remove another page's content.
			if ( ! ( $entry instanceof \WP_Post ) || self::POST_TYPE !== $entry->post_type ||
				$post_id !== (int) $entry->post_parent ) {
				continue;
			}
			wp_delete_post( $id, true );
		}
		return array() !== self::snapshot_ids( $post_id, 1 );
	}

	/** Keep a per-parent durable recovery marker, without full page content. */
	private static function queue_cleanup( int $post_id ): void {
		if ( $post_id < 1 ) {
			return;
		}
		add_option( self::CLEANUP_OPTION_PREFIX . $post_id, '1', '', false );
		if ( ! wp_next_scheduled( self::CLEANUP_EVENT, array( $post_id ) ) ) {
			wp_schedule_single_event( time() + 60, self::CLEANUP_EVENT, array( $post_id ) );
		}
	}

	/** Called only for a pending cleanup; safe to retry after interrupted runs. */
	public static function cleanup_scheduled( int $post_id ): void {
		if ( $post_id < 1 || false === get_option( self::CLEANUP_OPTION_PREFIX . $post_id, false ) ) {
			return;
		}
		// A delayed event must not delete content of a restored or recreated page.
		if ( get_post( $post_id ) instanceof \WP_Post ) {
			delete_option( self::CLEANUP_OPTION_PREFIX . $post_id );
			wp_clear_scheduled_hook( self::CLEANUP_EVENT, array( $post_id ) );
			return;
		}
		if ( self::delete_snapshot_batch( $post_id ) ) {
			self::queue_cleanup( $post_id );
			return;
		}
		delete_option( self::CLEANUP_OPTION_PREFIX . $post_id );
		wp_clear_scheduled_hook( self::CLEANUP_EVENT, array( $post_id ) );
	}

	/**
	 * WP-Cron may be disabled on shared hosting. Each administrator request
	 * resumes at most one waiting parent's 100-row batch, without scanning or
	 * fetching any stored page body. No new admin permission role is needed.
	 */
	public static function cleanup_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$prefix = self::CLEANUP_OPTION_PREFIX;
		$like   = $wpdb->esc_like( $prefix ) . '%';
		// Use a small, durable round-robin cursor: one failed or malformed
		// cleanup marker must not permanently starve other deleted pages.
		// The cursor is not itself under CLEANUP_OPTION_PREFIX.
		$stored = get_option( self::CLEANUP_CURSOR_OPTION, '' );
		$cursor = is_string( $stored ) && strlen( $stored ) <= 191 &&
			0 === strpos( $stored, $prefix ) ? $stored : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Indexed, bounded option-name lookup only; no page content is read.
		$option = $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name > %s ORDER BY option_name ASC LIMIT 1", $like, $cursor ) );
		if ( ( ! is_string( $option ) || 0 !== strpos( $option, $prefix ) ) && '' !== $cursor ) {
			// Wrap once after reaching the final marker, using another
			// indexed single-row lookup. Never loop over all option rows.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded fallback for disabled/missed WP-Cron.
			$option = $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name ASC LIMIT 1", $like ) );
		}
		if ( ! is_string( $option ) || 0 !== strpos( $option, $prefix ) ) {
			return;
		}
		// Advance before deletion, so even a persistent post-level delete
		// failure does not monopolize every later administrator request.
		update_option( self::CLEANUP_CURSOR_OPTION, $option, false );
		$id = substr( $option, strlen( $prefix ) );
		if ( 1 === preg_match( '/^[1-9][0-9]*$/D', $id ) ) {
			self::cleanup_scheduled( (int) $id );
		}
	}

	public static function register_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'               => 'MCP Divi history snapshots',
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_in_rest'        => false,
				'show_ui'             => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array(),
			)
		);
	}

	/** Annotate the next explicitly initiated MCP save without its content. */
	public static function mark_mcp_save( int $post_id, string $ability ): void {
		self::$mcp_sources[ $post_id ] = sanitize_key( $ability );
	}

	public static function post_inserted( int $id, \WP_Post $post, bool $update ): void {
		if ( $update || ! self::is_divi( $post ) ) {
			return;
		}
		self::record( $post, 'initial', 'Page created' );
	}

	public static function post_updated( int $id, \WP_Post $after, \WP_Post $before ): void {
		if ( self::$recording || isset( self::$suppress_capture[ $id ] ) ) {
			return;
		}
		// Once a page has Divi history, continue recording its full content
		// even if an editor removes all Divi blocks in a later save. That
		// blank/plain intermediate state must remain restorable too.
		if ( ! self::is_divi( $before ) && ! self::is_divi( $after ) && null === self::latest( $id ) ) {
			return;
		}
		$source = self::$mcp_sources[ $id ] ?? ( defined( 'REST_REQUEST' ) && REST_REQUEST ? 'rest' : 'WordPress' );
		unset( self::$mcp_sources[ $id ] );
		// Record the initial unsaved baseline when a page enters history.
		if ( null === self::latest( $id ) ) {
			self::record( $before, 'baseline', 'Original page state', true );
		}
		self::record( $after, $source, 'Complete page snapshot' );
	}

	private static function is_divi( \WP_Post $post ): bool {
		if ( ! in_array( $post->post_type, array( 'page', 'post' ), true ) || 'auto-draft' === $post->post_status ) {
			return false;
		}
		$content = (string) $post->post_content;
		return false !== strpos( $content, '<!-- wp:divi/' )
			|| false !== strpos( $content, '[et_pb_' )
			|| 'on' === get_post_meta( (int) $post->ID, '_et_pb_use_builder', true );
	}

	/** A complete page snapshot is preserved, independently of WP revision pruning. */
	public static function record( \WP_Post $post, string $source, string $message, bool $force = false, bool $always_new = false ): ?int {
		if ( self::$recording || ( ! $force && ! self::is_divi( $post ) && null === self::latest( (int) $post->ID ) ) ) {
			return null;
		}
		$fields = self::fields( $post );
		$json   = wp_json_encode( $fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) || strlen( $json ) > self::MAX_BYTES ) {
			return null;
		}
		$hash   = hash( 'sha256', $json );
		$latest = self::latest( (int) $post->ID );
		if ( ! $always_new && $latest && hash_equals( $latest['hash'], $hash ) ) {
			return $latest['id'];
		}
		$compressed = function_exists( 'gzencode' ) ? gzencode( $json, 6 ) : false;
		$format     = is_string( $compressed ) ? 'gzip' : 'plain';
		$bytes      = is_string( $compressed ) ? $compressed : $json;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode binary gzip for safe post storage; checksum and exact content are verified on readback.
		$payload = base64_encode( $bytes );
		if ( strlen( $payload ) > self::MAX_BYTES * 2 ) {
			return null;
		}
		self::$recording = true;
		try {
			$created = wp_insert_post(
				array(
					'post_type'    => self::POST_TYPE,
					'post_status'  => 'publish',
					'post_parent'  => (int) $post->ID,
					'post_author'  => get_current_user_id(),
					'post_title'   => 'Divi page snapshot',
					'post_content' => wp_slash( $payload ),
					'meta_input'   => array(
						'_mcp_divi_history_hash'    => $hash,
						'_mcp_divi_history_format'  => $format,
						'_mcp_divi_history_source'  => sanitize_key( $source ),
						'_mcp_divi_history_message' => sanitize_text_field( $message ),
						'_mcp_divi_history_prev'    => $latest ? $latest['id'] : 0,
					),
				),
				true
			);
		} finally {
			self::$recording = false;
		}
		if ( ! is_int( $created ) || $created <= 0 ) {
			return null;
		}
		// Treat a journal write as a commit only if its full byte-for-byte
		// snapshot can be read back and verified after persistence.
		$verified = self::snapshot( (int) $post->ID, 'snap:' . $created );
		if ( null === $verified || ! hash_equals( $hash, $verified['hash'] ) ||
			$verified['fields'] !== $fields ) {
			// A failed readback must never remain the newest journal entry.
			// Otherwise latest() could treat this unreadable post as a valid
			// commit and silently suppress a subsequent identical full save.
			wp_delete_post( $created, true );
			return null;
		}
		return $created;
	}

	private static function fields( \WP_Post $post ): array {
		return array(
			'post_title'   => (string) $post->post_title,
			'post_content' => (string) $post->post_content,
			'post_excerpt' => (string) $post->post_excerpt,
		);
	}

	private static function latest( int $post_id ): ?array {
		$items = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_parent'      => $post_id,
				'post_status'      => 'publish',
				'posts_per_page'   => 1,
				'orderby'          => 'ID',
				'order'            => 'DESC',
				'suppress_filters' => true,
			)
		);
		if ( empty( $items ) || ! ( $items[0] instanceof \WP_Post ) ) {
			return null;
		}
		return array(
			'id'   => (int) $items[0]->ID,
			'hash' => (string) get_post_meta( (int) $items[0]->ID, '_mcp_divi_history_hash', true ),
		);
	}

	public static function snapshot( int $post_id, string $reference ): ?array {
		if ( ! preg_match( '/^(snap|wp):([1-9][0-9]*)$/D', $reference, $match ) ) {
			return null;
		}
		$id   = (int) $match[2];
		$post = 'wp' === $match[1] && function_exists( 'wp_get_post_revision' )
			? wp_get_post_revision( $id ) : get_post( $id );
		if ( ! ( $post instanceof \WP_Post ) || (int) $post->post_parent !== $post_id ) {
			return null;
		}
		if ( 'wp' === $match[1] ) {
			if ( 'revision' !== $post->post_type || ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post ) ) ) {
				return null;
			}
			$fields     = self::fields( $post );
			$serialized = wp_json_encode( $fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( ! is_string( $serialized ) || strlen( $serialized ) > self::MAX_BYTES ) {
				return null;
			}
			return array(
				'id'        => $reference,
				'hash'      => hash( 'sha256', $serialized ),
				'fields'    => $fields,
				'source'    => 'wordpress_revision',
				'author_id' => (int) $post->post_author,
				'date_gmt'  => (string) $post->post_date_gmt,
			);
		}
		if ( self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$format = (string) get_post_meta( $id, '_mcp_divi_history_format', true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode trusted WordPress-local binary snapshot, bounded by size and verified with SHA-256 before use.
		$bytes = base64_decode( (string) $post->post_content, true );
		if ( false === $bytes ) {
			return null;
		}
		if ( 'gzip' === $format ) {
			$bytes = function_exists( 'gzdecode' ) ? gzdecode( $bytes, self::MAX_BYTES ) : false;
		} elseif ( 'plain' !== $format ) {
			return null;
		}
		if ( ! is_string( $bytes ) || strlen( $bytes ) > self::MAX_BYTES ) {
			return null;
		}
		$hash = (string) get_post_meta( $id, '_mcp_divi_history_hash', true );
		if ( ! hash_equals( $hash, hash( 'sha256', $bytes ) ) ) {
			return null;
		}
		$fields = json_decode( $bytes, true );
		if ( ! is_array( $fields ) || ! isset( $fields['post_title'], $fields['post_content'], $fields['post_excerpt'] )
			|| ! is_string( $fields['post_title'] ) || ! is_string( $fields['post_content'] ) || ! is_string( $fields['post_excerpt'] ) ) {
			return null;
		}
		return array(
			'id'        => $reference,
			'hash'      => $hash,
			'fields'    => $fields,
			'source'    => (string) get_post_meta( $id, '_mcp_divi_history_source', true ),
			'message'   => (string) get_post_meta( $id, '_mcp_divi_history_message', true ),
			'author_id' => (int) $post->post_author,
			'date_gmt'  => (string) $post->post_date_gmt,
		);
	}

	/** Read a bounded chronological page without materializing whole saved HTML. */
	public static function listing_page( int $post_id, int $limit = 25, int $before_id = 0 ): array {
		global $wpdb;

		$limit            = min( self::MAX_LIST, max( 1, $limit ) );
		$before           = $before_id > 0 ? $before_id : PHP_INT_MAX;
		$autosave_pattern = $wpdb->esc_like( $post_id . '-autosave' ) . '%';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress-owned posts table identifier, with all user-provided values bound separately.
		$query = $wpdb->prepare(
			"SELECT ID, post_type, post_date_gmt, post_author FROM {$wpdb->posts}
				WHERE post_parent = %d AND ID < %d
				AND ( ( post_type = %s AND post_status = 'publish' )
					OR ( post_type = 'revision' AND post_status = 'inherit' AND post_name NOT LIKE %s ) )
				ORDER BY ID DESC LIMIT %d",
			$post_id,
			$before,
			self::POST_TYPE,
			$autosave_pattern,
			$limit + 1
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Bounded, read-only projection of history metadata avoids loading up to 50 full 8MiB post_contents into shared-host PHP memory.
		$rows = $wpdb->get_results( $query, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array(
				'versions'       => array(),
				'has_more'       => false,
				'next_before_id' => null,
			);
		}
		$has_more = count( $rows ) > $limit;
		$rows     = array_slice( $rows, 0, $limit );
		$ids      = array();
		foreach ( $rows as $row ) {
			if ( self::POST_TYPE === $row['post_type'] ) {
				$ids[] = (int) $row['ID'];
			}
		}
		if ( ! empty( $ids ) ) {
			update_meta_cache( 'post', $ids );
		}
		$items = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['ID'];
			if ( self::POST_TYPE === $row['post_type'] ) {
				$items[] = array(
					'id'        => 'snap:' . $id,
					'date_gmt'  => (string) $row['post_date_gmt'],
					'author_id' => (int) $row['post_author'],
					'hash'      => (string) get_post_meta( $id, '_mcp_divi_history_hash', true ),
					'source'    => (string) get_post_meta( $id, '_mcp_divi_history_source', true ),
					'message'   => (string) get_post_meta( $id, '_mcp_divi_history_message', true ),
				);
			} else {
				// Original WordPress revisions predate our checksummed journal.
				// Their full hash is computed by snapshot() only on inspection.
				$items[] = array(
					'id'        => 'wp:' . $id,
					'date_gmt'  => (string) $row['post_date_gmt'],
					'author_id' => (int) $row['post_author'],
					'hash'      => null,
					'source'    => 'wordpress_revision',
					'message'   => 'Existing WordPress revision',
				);
			}
		}
		$last = ! empty( $rows ) ? (int) $rows[ count( $rows ) - 1 ]['ID'] : null;
		return array(
			'versions'       => $items,
			'has_more'       => $has_more,
			'next_before_id' => $has_more ? $last : null,
		);
	}

	/** Compatibility helper: the first chronological page of version records. */
	public static function listing( int $post_id, int $limit = 25 ): array {
		$page = self::listing_page( $post_id, $limit );
		return $page['versions'];
	}

	public static function current_fields( int $post_id ): ?array {
		$post = get_post( $post_id );
		return $post instanceof \WP_Post ? self::fields( $post ) : null;
	}

	public static function current_fingerprint( int $post_id ): ?string {
		$fields = self::current_fields( $post_id );
		if ( null === $fields ) {
			return null;
		}
		$json = wp_json_encode( $fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return is_string( $json ) ? hash( 'sha256', $json ) : null;
	}

	public static function current_token( int $post_id ): ?string {
		$post = get_post( $post_id );
		return $post instanceof \WP_Post ? hash( 'sha256', $post_id . '|' . (string) $post->post_content ) : null;
	}

	/** Restoring is a new complete copy, not a destructive history rewrite. */
	public static function restore( int $post_id, string $reference, string $expected_token, string $expected_fields_sha, bool $via_mcp = true ): array {
		$can_edit = $via_mcp ? DelegatedPermissions::can_edit_post( array( 'post_id' => $post_id ) ) : current_user_can( 'edit_post', $post_id );
		if ( ! $can_edit ) {
			return array(
				'success'    => false,
				'error_code' => 'forbidden',
			);
		}
		$post = get_post( $post_id );
		if ( ! ( $post instanceof \WP_Post ) || ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			return array(
				'success'    => false,
				'error_code' => 'draft_required',
			);
		}
		if ( ! hash_equals( (string) self::current_token( $post_id ), $expected_token ) ||
			! hash_equals( (string) self::current_fingerprint( $post_id ), $expected_fields_sha ) ) {
			return array(
				'success'    => false,
				'error_code' => 'stale_document_token',
			);
		}
		$old = self::snapshot( $post_id, $reference );
		if ( null === $old ) {
			return array(
				'success'    => false,
				'error_code' => 'snapshot_not_found',
			);
		}
		// A second guard immediately before the post update. Other native WP
		// writers are not transactionally locked by this best-effort check.
		if ( ! hash_equals( (string) self::current_token( $post_id ), $expected_token ) ||
			! hash_equals( (string) self::current_fingerprint( $post_id ), $expected_fields_sha ) ) {
			return array(
				'success'    => false,
				'error_code' => 'stale_document_token',
			);
		}
		if ( null === self::latest( $post_id ) ) {
			self::record( $post, 'baseline', 'Page state before first restore', true );
		}
		// Suppress the ordinary post_updated history hook for this one write.
		// The explicit full-copy commit below is always created, even if the
		// selected historical content equals the current content.
		self::$suppress_capture[ $post_id ] = true;
		try {
			$result = wp_update_post(
				array(
					'ID'           => $post_id,
					'post_title'   => wp_slash( $old['fields']['post_title'] ),
					'post_content' => wp_slash( $old['fields']['post_content'] ),
					'post_excerpt' => wp_slash( $old['fields']['post_excerpt'] ),
				),
				true
			);
		} finally {
			unset( self::$suppress_capture[ $post_id ] );
		}
		if ( is_wp_error( $result ) ) {
			return array(
				'success'    => false,
				'error_code' => 'restore_failed',
			);
		}
		$updated = get_post( $post_id );
		if ( ! ( $updated instanceof \WP_Post ) ) {
			return array(
				'success'    => false,
				'persisted'  => true,
				'error_code' => 'restore_verification_failed',
			);
		}
		// Commit exactly what WordPress actually persisted. A plugin's
		// content sanitization/filter can change the requested snapshot;
		// such a restore must not be reported as a successful exact copy.
		$new_id = self::record( $updated, 'restore', 'Restored a previous complete snapshot', true, true );
		if ( null === $new_id ) {
			return array(
				'success'        => false,
				'persisted'      => true,
				'error_code'     => 'history_commit_failed',
				'post_id'        => $post_id,
				'document_token' => self::current_token( $post_id ),
			);
		}
		if ( self::fields( $updated ) !== $old['fields'] ) {
			return array(
				'success'        => false,
				'persisted'      => true,
				'error_code'     => 'restore_content_mismatch',
				'post_id'        => $post_id,
				'new_commit'     => 'snap:' . $new_id,
				'document_token' => self::current_token( $post_id ),
			);
		}
		$head = self::latest( $post_id );
		return array(
			'success'        => true,
			'post_id'        => $post_id,
			'restored_from'  => $reference,
			'new_commit'     => $head ? 'snap:' . $head['id'] : null,
			'document_token' => self::current_token( $post_id ),
		);
	}

	/** Preview tokens are bound to an authorized WordPress editor. */
	public static function preview_url( int $post_id, string $reference ): ?string {
		if ( ! current_user_can( 'edit_post', $post_id ) || null === self::snapshot( $post_id, $reference ) ) {
			return null;
		}
		$post = get_post( $post_id );
		if ( ! ( $post instanceof \WP_Post ) ) {
			return null;
		}
		$url = get_preview_post_link( $post );
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}
		$expires      = time() + 600;
		$nonce_action = 'mcp_divi_history_' . $post_id . '_' . $reference . '_' . $expires;
		return add_query_arg(
			array(
				'mcp_divi_history_ref'   => $reference,
				'mcp_divi_history_post'  => $post_id,
				'mcp_divi_history_exp'   => $expires,
				'mcp_divi_history_nonce' => wp_create_nonce( $nonce_action ),
			),
			$url
		);
	}

	public static function prepare_preview(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request signal; preview_posts and preview_content verify user, expiry and nonce before any historical data is returned.
		if ( ! isset( $_GET['mcp_divi_history_ref'] ) ) {
			return;
		}
		add_filter( 'the_posts', array( self::class, 'preview_posts' ), 99, 2 );
		// Divi themes may construct content from a separately loaded post.
		// Run before WordPress do_blocks() to preserve the saved native tree.
		add_filter( 'the_content', array( self::class, 'preview_content' ), 0 );
		add_action( 'template_redirect', array( self::class, 'reject_invalid_preview' ), 0 );
	}

	private static function requested_preview(): ?array {
		$reference = isset( $_GET['mcp_divi_history_ref'] ) && is_string( $_GET['mcp_divi_history_ref'] )
			? wp_unslash( $_GET['mcp_divi_history_ref'] ) : '';
		$post_id   = isset( $_GET['mcp_divi_history_post'] ) ? absint( $_GET['mcp_divi_history_post'] ) : 0;
		$nonce     = isset( $_GET['mcp_divi_history_nonce'] ) && is_string( $_GET['mcp_divi_history_nonce'] ) ?
			wp_unslash( $_GET['mcp_divi_history_nonce'] ) : '';
		$expires   = isset( $_GET['mcp_divi_history_exp'] ) ? absint( $_GET['mcp_divi_history_exp'] ) : 0;
		if ( ! $post_id || ! preg_match( '/^(snap|wp):[1-9][0-9]*$/D', $reference ) ||
			$expires <= time() || $expires > time() + 600 ||
			! current_user_can( 'edit_post', $post_id ) ||
			! wp_verify_nonce( $nonce, 'mcp_divi_history_' . $post_id . '_' . $reference . '_' . $expires ) ) {
			return null;
		}
		$snapshot = self::snapshot( $post_id, $reference );
		return null === $snapshot ? null : array(
			'post_id'  => $post_id,
			'snapshot' => $snapshot,
		);
	}

	public static function reject_invalid_preview(): void {
		if ( null === self::requested_preview() ) {
			wp_die( esc_html__( 'Historical page preview is unavailable or not authorized.', 'mcp-bridge-for-divi-woocommerce' ), '', array( 'response' => 403 ) );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}

	/** Frontend preview changes only in-memory query results, never database content. */
	public static function preview_posts( array $posts, \WP_Query $query ): array {
		if ( ! $query->is_main_query() ) {
			return $posts;
		}
		$request = self::requested_preview();
		if ( null === $request ) {
			return array();
		}
		foreach ( $posts as $index => $post ) {
			if ( $post instanceof \WP_Post && (int) $post->ID === $request['post_id'] ) {
				$copy = clone $post;
				foreach ( $request['snapshot']['fields'] as $name => $value ) {
					$copy->{$name} = $value;
				}
				$posts[ $index ] = $copy;
			}
		}
		return $posts;
	}

	/**
	 * Ensure the visible main-page content uses the selected snapshot even
	 * when the frontend renderer fetched the live post through get_post().
	 * Do not change unrelated posts, sidebars, AJAX or WordPress database.
	 */
	public static function preview_content( string $content ): string {
		if ( ! is_main_query() || ! in_the_loop() ) {
			return $content;
		}
		$request = self::requested_preview();
		if ( null === $request || (int) get_the_ID() !== $request['post_id'] ) {
			return $content;
		}
		return $request['snapshot']['fields']['post_content'];
	}

	private function __construct() {}
}
