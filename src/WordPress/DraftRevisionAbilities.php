<?php
/**
 * Site-bound, draft-only WordPress revision discovery and restoration.
 *
 * Only existing native WordPress revisions of editable draft posts/pages
 * can be inspected or restored. This code never publishes, deletes, trashes,
 * changes authors or writes metadata, and does not restore autosaves.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\WordPress;

use CodeLearner\Divi5WooCommerceMCP\Audit\Logger;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

final class DraftRevisionAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	private const MAX_CONTENT_BYTES = 262144;

	private const MAX_TITLE_BYTES = 512;

	private const MAX_LIST_LIMIT = 50;

	private const MAX_OFFSET = 1000;

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		self::register(
			'wp-list-draft-revisions',
			__( 'List native revisions of a WordPress draft', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'List bounded native revisions belonging to one editable unpublished post or page. No content is modified.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'list_revisions' ),
			array( self::class, 'can_read' ),
			self::list_schema(),
			true
		);

		self::register(
			'wp-read-draft-revision',
			__( 'Read a native revision of a WordPress draft', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Read a single native revision after verifying current WordPress edit_post permission, exact site ID and revision parent.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'read_revision' ),
			array( self::class, 'can_read_revision' ),
			self::revision_schema( false ),
			true
		);

		self::register(
			'wp-preview-draft-restore',
			__( 'Preview restoration of a WordPress draft revision', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Check whether a revision differs from the editable draft, without changing WordPress or claiming a database lock.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'preview_restore' ),
			array( self::class, 'can_read_revision' ),
			self::revision_schema( false ),
			true
		);

		self::register(
			'wp-restore-draft-revision',
			__( 'Restore a WordPress draft from an existing revision', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Replace only a still-unpublished draft title/body using an existing non-autosave native revision, with current/revision ETags and live edit permission. Never publishes or changes metadata.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'restore_revision' ),
			array( self::class, 'can_read_revision' ),
			self::revision_schema( true ),
			false
		);
	}

	/**
	 * @param array<string, mixed> $schema   Schema.
	 */
	private static function register(
		string $suffix,
		string $label,
		string $description,
		callable $execute,
		callable $permission,
		array $schema,
		bool $is_readonly
	): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/' . $suffix,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'execute_callback'    => $execute,
				'permission_callback' => $permission,
				'input_schema'        => $schema,
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'required'             => array( 'success' ),
					'properties'           => array(
						'success' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'mcp'          => array(
						'public' => true,
						'type'   => 'tool',
					),
					'annotations'  => array(
						'readonly'    => $is_readonly,
						'destructive' => ! $is_readonly,
						'idempotent'  => $is_readonly,
					),
				),
			)
		);
	}

	/**
	 * Read a draft only with live object-level permission and exact site.
	 *
	 * @param array<string, mixed> $input Draft ID and site ID.
	 */
	public static function can_read( array $input = array() ): bool {
		return DraftAbilities::can_read( $input );
	}

	/**
	 * Direct permission callback also checks native revision parentage.
	 *
	 * @param array<string, mixed> $input Draft and revision IDs.
	 */
	public static function can_read_revision( array $input = array() ): bool {
		if ( ! self::can_read( $input ) ) {
			return false;
		}

		$revision_id = $input['revision_id'] ?? null;
		$post_id     = $input['post_id'] ?? null;
		return is_int( $revision_id ) && $revision_id > 0 && is_int( $post_id ) && $post_id > 0 &&
			null !== self::load_revision( $post_id, $revision_id );
	}

	/**
	 * @param array<string, mixed> $input Site, draft and pagination.
	 * @return array<string, mixed>
	 */
	public static function list_revisions( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$offset = $input['offset'] ?? 0;
		$limit  = $input['limit'] ?? 25;
		if ( ! is_int( $offset ) || $offset < 0 || $offset > self::MAX_OFFSET ||
			! is_int( $limit ) || $limit < 1 || $limit > self::MAX_LIST_LIMIT ) {
			return self::failure( 'invalid_pagination' );
		}

		$post_id = $input['post_id'];
		// Native revision API, which honors revision support and parentage.
		$revisions = wp_get_post_revisions(
			$post_id,
			array(
				'orderby'        => 'date',
				'order'          => 'DESC',
				'posts_per_page' => self::MAX_OFFSET + self::MAX_LIST_LIMIT + 1,
			)
		);

		if ( ! is_array( $revisions ) ) {
			return self::failure( 'revision_inventory_unavailable' );
		}

		$items = array();
		foreach ( $revisions as $revision ) {
			if ( ! ( $revision instanceof \WP_Post ) ||
				null === self::load_revision( $post_id, (int) $revision->ID ) ) {
				continue;
			}

			$items[] = array(
				'revision_id'  => (int) $revision->ID,
				'post_id'      => $post_id,
				'modified_gmt' => (string) $revision->post_modified_gmt,
				'created_gmt'  => (string) $revision->post_date_gmt,
				'etag'         => self::revision_etag( $revision ),
				'readable'     => self::within_limits( $revision ),
			);

			if ( count( $items ) > self::MAX_OFFSET + self::MAX_LIST_LIMIT ) {
				return self::failure( 'revision_inventory_too_large' );
			}
		}

		$total  = count( $items );
		$subset = array_slice( $items, $offset, $limit );
		return array(
			'success'     => true,
			'site_id'     => SiteIdentity::id(),
			'post_id'     => $post_id,
			'items'       => $subset,
			'total'       => $total,
			'offset'      => $offset,
			'next_offset' => $offset + $limit < $total ? $offset + $limit : null,
		);
	}

	/**
	 * @param array<string, mixed> $input Revision target.
	 * @return array<string, mixed>
	 */
	public static function read_revision( array $input ): array {
		if ( ! self::can_read_revision( $input ) ) {
			return self::failure( 'forbidden_or_revision_mismatch' );
		}

		$revision = self::load_revision( $input['post_id'], $input['revision_id'] );
		if ( null === $revision || ! self::within_limits( $revision ) ) {
			return self::failure( 'revision_unavailable_or_too_large' );
		}

		return self::revision_result( $revision );
	}

	/**
	 * @param array<string, mixed> $input Revision target.
	 * @return array<string, mixed>
	 */
	public static function preview_restore( array $input ): array {
		if ( ! self::can_read_revision( $input ) ) {
			return self::failure( 'forbidden_or_revision_mismatch' );
		}

		$revision = self::load_revision( $input['post_id'], $input['revision_id'] );
		if ( null === $revision || ! self::within_limits( $revision ) ) {
			return self::failure( 'revision_unavailable_or_too_large' );
		}

		$draft = DraftAbilities::read_draft( $input );
		if ( true !== ( $draft['success'] ?? false ) ) {
			return self::failure( 'draft_unavailable' );
		}

		return array(
			'success'                 => true,
			'site_id'                 => SiteIdentity::id(),
			'post_id'                 => $input['post_id'],
			'revision_id'             => $input['revision_id'],
			'current_etag'            => $draft['etag'],
			'expected_revision_etag'  => self::revision_etag( $revision ),
			'title_would_change'      => $draft['title'] !== $revision->post_title,
			'content_would_change'    => $draft['content'] !== $revision->post_content,
			'revision_content_bytes'  => strlen( (string) $revision->post_content ),
			'current_content_bytes'   => strlen( (string) $draft['content'] ),
			'will_remain_unpublished' => true,
		);
	}

	/**
	 * @param array<string, mixed> $input Revision target and two ETags.
	 * @return array<string, mixed>
	 */
	public static function restore_revision( array $input ): array {
		if ( ! self::can_read_revision( $input ) ) {
			return self::failure( 'forbidden_or_revision_mismatch' );
		}

		$current_etag  = $input['expected_etag'] ?? null;
		$revision_etag = $input['expected_revision_etag'] ?? null;
		if ( ! self::valid_etag( $current_etag ) || ! self::valid_etag( $revision_etag ) ) {
			return self::failure( 'missing_or_invalid_preflight_etag' );
		}

		$revision = self::load_revision( $input['post_id'], $input['revision_id'] );
		if ( null === $revision || ! self::within_limits( $revision ) ||
			! hash_equals( self::revision_etag( $revision ), $revision_etag ) ) {
			return self::failure( 'revision_changed_or_too_large' );
		}

		$draft = DraftAbilities::read_draft( $input );
		if ( true !== ( $draft['success'] ?? false ) ||
			! hash_equals( (string) ( $draft['etag'] ?? '' ), $current_etag ) ) {
			Logger::record(
				'divi5-woocommerce-mcp/wp-restore-draft-revision',
				array(
					'success'    => false,
					'error_code' => 'revision_conflict',
				)
			);
			return self::failure( 'draft_changed_or_permission_revoked' );
		}

		// Best-effort second preflight immediately before the native WP
		// write. A WordPress wp_update_post call is NOT an atomic CAS lock.
		$fresh_draft    = DraftAbilities::read_draft( $input );
		$fresh_revision = self::load_revision( $input['post_id'], $input['revision_id'] );
		if ( true !== ( $fresh_draft['success'] ?? false ) ||
			! hash_equals( (string) ( $fresh_draft['etag'] ?? '' ), $current_etag ) ||
			null === $fresh_revision || ! self::within_limits( $fresh_revision ) ||
			! hash_equals( self::revision_etag( $fresh_revision ), $revision_etag ) ||
			! self::can_read_revision( $input ) ) {
			return self::failure( 'draft_or_revision_changed' );
		}

		$updated = wp_update_post(
			wp_slash(
				array(
					'ID'           => $input['post_id'],
					'post_title'   => sanitize_text_field( $fresh_revision->post_title ),
					'post_content' => $fresh_revision->post_content,
					'post_status'  => 'draft',
				)
			),
			true
		);

		if ( is_wp_error( $updated ) || (int) $updated !== $input['post_id'] ) {
			Logger::record(
				'divi5-woocommerce-mcp/wp-restore-draft-revision',
				array(
					'success'    => false,
					'error_code' => 'revision_restore_failed',
				)
			);
			return self::failure( 'revision_restore_failed' );
		}

		$result = DraftAbilities::read_draft( $input );
		if ( true !== ( $result['success'] ?? false ) || 'draft' !== $result['post_status'] ) {
			return self::failure( 'unexpected_post_state' );
		}

		Logger::record(
			'divi5-woocommerce-mcp/wp-restore-draft-revision',
			array(
				'success' => true,
				'state'   => 'completed',
			)
		);
		$result['restored_revision_id'] = $input['revision_id'];
		return $result;
	}

	/**
	 * Reject foreign revisions, autosaves and deleted/unknown references.
	 */
	private static function load_revision( int $post_id, int $revision_id ): ?\WP_Post {
		if ( $post_id < 1 || $revision_id < 1 ) {
			return null;
		}

		$revision = wp_get_post_revision( $revision_id );
		if ( ! ( $revision instanceof \WP_Post ) || (int) $revision->post_parent !== $post_id ||
			'revision' !== $revision->post_type || 'inherit' !== $revision->post_status ||
			wp_is_post_autosave( $revision_id ) ) {
			return null;
		}

		return $revision;
	}

	private static function within_limits( \WP_Post $revision ): bool {
		return strlen( (string) $revision->post_title ) <= self::MAX_TITLE_BYTES &&
			strlen( (string) $revision->post_content ) <= self::MAX_CONTENT_BYTES;
	}

	/**
	 * Fingerprint a revision's identity and relevant immutable-ish contents,
	 * bound to the exact WordPress site and parent post.
	 */
	private static function revision_etag( \WP_Post $revision ): string {
		return hash(
			'sha256',
			SiteIdentity::id() . "\0" . (string) $revision->ID . "\0" .
			(string) $revision->post_parent . "\0" .
			$revision->post_title . "\0" . $revision->post_content . "\0" .
			$revision->post_status . "\0" . $revision->post_modified_gmt
		);
	}

	/**
	 * @param mixed $value ETag.
	 */
	private static function valid_etag( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function revision_result( \WP_Post $revision ): array {
		return array(
			'success'      => true,
			'site_id'      => SiteIdentity::id(),
			'post_id'      => (int) $revision->post_parent,
			'revision_id'  => (int) $revision->ID,
			'title'        => (string) $revision->post_title,
			'content'      => (string) $revision->post_content,
			'modified_gmt' => (string) $revision->post_modified_gmt,
			'etag'         => self::revision_etag( $revision ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function list_schema(): array {
		$schema = self::revision_schema( false );
		unset( $schema['properties']['revision_id'] );
		$schema['required']             = array( 'expected_site_id', 'post_id' );
		$schema['properties']['offset'] = array(
			'type'    => 'integer',
			'minimum' => 0,
			'maximum' => self::MAX_OFFSET,
			'default' => 0,
		);
		$schema['properties']['limit']  = array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => self::MAX_LIST_LIMIT,
			'default' => 25,
		);
		return $schema;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function revision_schema( bool $is_restore ): array {
		$properties = array(
			'expected_site_id' => array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			),
			'post_id'          => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'revision_id'      => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);

		$required = array( 'expected_site_id', 'post_id', 'revision_id' );
		if ( $is_restore ) {
			$properties['expected_etag']          = array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			);
			$properties['expected_revision_etag'] = array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			);
			$required[]                            = 'expected_etag';
			$required[]                            = 'expected_revision_etag';
		}

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => $required,
			'properties'           => $properties,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'The revision is not accessible, is stale, or cannot be restored within the permitted unpublished WordPress draft scope.',
		);
	}

	private function __construct() {
	}
}
