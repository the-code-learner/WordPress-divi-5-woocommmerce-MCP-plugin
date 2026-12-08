<?php
/**
 * Site-bound, capability-checked WordPress post/page draft workflows.
 *
 * No publishing, deletion, trash, media upload, metadata writes or custom
 * post type operations are exposed by this initial M3 slice.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\WordPress;

use CodeLearner\Divi5WooCommerceMCP\Audit\Logger;
use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

final class DraftAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	private const MAX_CONTENT_BYTES = 262144;

	private const MAX_TITLE_BYTES = 512;

	private const MAX_PAGE_SIZE = 50;

	private const MAX_OFFSET = 10000;

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		self::register_ability(
			'wp-list-drafts',
			__( 'List WordPress post and page drafts', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Read bounded metadata for drafts editable by the current WordPress user on the exact site. Does not read customer orders or custom post types.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'list_drafts' ),
			array( self::class, 'can_list' ),
			self::draft_list_schema(),
			true
		);

		self::register_ability(
			'wp-read-draft',
			__( 'Read an editable WordPress post or page draft', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Read the title/content of one draft after checking both the current site and the current user’s edit_post permission.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'read_draft' ),
			array( self::class, 'can_read' ),
			self::draft_id_schema(),
			true
		);

		self::register_ability(
			'wp-create-draft',
			__( 'Create a WordPress post or page draft', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Create only an unpublished draft owned by the current authorized WordPress user. Never publish or write custom post metadata.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'create_draft' ),
			array( self::class, 'can_create' ),
			self::draft_content_schema( false ),
			false
		);

		self::register_ability(
			'wp-update-draft',
			__( 'Replace a WordPress post or page draft', 'mcp-bridge-for-divi-woocommerce' ),
			__( 'Replace only an editable draft after verifying its site, object permission and last-read content fingerprint. This is a preflight conflict guard, not an atomic database lock.', 'mcp-bridge-for-divi-woocommerce' ),
			array( self::class, 'update_draft' ),
			array( self::class, 'can_update' ),
			self::draft_content_schema( true ),
			false
		);
	}

	/**
	 * @param array<string, mixed> $schema Required input schema.
	 */
	private static function register_ability(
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
						'destructive' => false,
						'idempotent'  => $is_readonly,
					),
				),
			)
		);
	}

	/**
	 * @param array<string, mixed> $input List query.
	 */
	public static function can_list( array $input = array() ): bool {
		$type = $input['post_type'] ?? null;
		return is_string( $type ) && self::valid_type( $type ) &&
			self::can_type( $type ) && self::valid_site( $input );
	}

	/**
	 * @param array<string, mixed> $input Target draft.
	 */
	public static function can_read( array $input = array() ): bool {
		return self::can_edit_target( $input );
	}

	/**
	 * @param array<string, mixed> $input Creation options.
	 */
	public static function can_create( array $input = array() ): bool {
		return self::can_list( $input );
	}

	/**
	 * @param array<string, mixed> $input Target draft.
	 */
	public static function can_update( array $input = array() ): bool {
		return self::can_edit_target( $input );
	}

	/**
	 * @param array<string, mixed> $input List arguments.
	 * @return array<string, mixed>
	 */
	public static function list_drafts( array $input ): array {
		if ( ! self::can_list( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$offset = $input['offset'] ?? 0;
		$limit  = $input['limit'] ?? 25;
		if ( ! is_int( $offset ) || $offset < 0 || $offset > self::MAX_OFFSET ||
			! is_int( $limit ) || $limit < 1 || $limit > self::MAX_PAGE_SIZE ) {
			return self::failure( 'invalid_pagination' );
		}

		$type    = $input['post_type'];
		$can_all = DelegatedPermissions::can( 'page' === $type ? 'edit_others_pages' : 'edit_others_posts' );
		$args    = array(
			'post_type'           => $type,
			'post_status'         => 'draft',
			'posts_per_page'      => $limit + 1,
			'offset'              => $offset,
			'fields'              => 'ids',
			'orderby'             => 'modified',
			'order'               => 'DESC',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		);

		if ( ! $can_all ) {
			$args['author'] = get_current_user_id();
		}

		$query = new \WP_Query( $args );
		$ids   = is_array( $query->posts ) ? $query->posts : array();
		$more  = count( $ids ) > $limit;
		$items = array();

		foreach ( array_slice( $ids, 0, $limit ) as $id ) {
			if ( ! is_int( $id ) || ! DelegatedPermissions::can( 'edit_post', $id ) ) {
				continue;
			}

			$post = get_post( $id );
			if ( ! ( $post instanceof \WP_Post ) || $post->post_type !== $type || 'draft' !== $post->post_status ) {
				continue;
			}

			$items[] = array(
				'post_id'      => $post->ID,
				'post_type'    => $post->post_type,
				'post_status'  => $post->post_status,
				'title'        => (string) $post->post_title,
				'author_id'    => (int) $post->post_author,
				'modified_gmt' => (string) $post->post_modified_gmt,
				'etag'         => self::etag( $post ),
			);
		}

		return array(
			'success'     => true,
			'site_id'     => SiteIdentity::id(),
			'items'       => $items,
			'offset'      => $offset,
			'limit'       => $limit,
			'next_offset' => $more ? $offset + $limit : null,
		);
	}

	/**
	 * @param array<string, mixed> $input Target draft.
	 * @return array<string, mixed>
	 */
	public static function read_draft( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$post = get_post( $input['post_id'] );
		if ( ! ( $post instanceof \WP_Post ) || ! self::is_draft( $post ) ) {
			return self::failure( 'not_an_editable_draft' );
		}

		if ( strlen( (string) $post->post_content ) > self::MAX_CONTENT_BYTES ) {
			return self::failure( 'draft_content_too_large' );
		}

		return self::draft_result( $post );
	}

	/**
	 * @param array<string, mixed> $input New draft values.
	 * @return array<string, mixed>
	 */
	public static function create_draft( array $input ): array {
		if ( ! self::can_create( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		if ( ! self::valid_content( $input ) ) {
			return self::failure( 'invalid_draft_content' );
		}

		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $input['post_type'],
					'post_status'  => 'draft',
					'post_title'   => sanitize_text_field( $input['title'] ),
					'post_content' => $input['content'],
					'post_author'  => get_current_user_id(),
				)
			),
			true
		);

		if ( is_wp_error( $new_id ) || ! is_int( $new_id ) || $new_id < 1 ) {
			Logger::record(
				'divi5-woocommerce-mcp/wp-create-draft',
				array(
					'success'    => false,
					'error_code' => 'create_failed',
				)
			);
			return self::failure( 'draft_create_failed' );
		}

		$post = get_post( $new_id );
		if ( ! ( $post instanceof \WP_Post ) || ! self::is_draft( $post ) ) {
			Logger::record(
				'divi5-woocommerce-mcp/wp-create-draft',
				array(
					'success'    => false,
					'error_code' => 'unexpected_post_state',
				)
			);
			return self::failure( 'unexpected_post_state' );
		}

		Logger::record(

			'divi5-woocommerce-mcp/wp-create-draft',

			array(

				'success' => true,

				'state'   => 'completed',

			)

		);
		return self::draft_result( $post );
	}

	/**
	 * @param array<string, mixed> $input Full replacement values.
	 * @return array<string, mixed>
	 */
	public static function update_draft( array $input ): array {
		if ( ! self::can_update( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$id   = $input['post_id'];
		$post = get_post( $id );
		if ( ! ( $post instanceof \WP_Post ) || ! self::is_draft( $post ) ) {
			return self::failure( 'not_an_editable_draft' );
		}

		if ( ! self::valid_content( $input ) || ! isset( $input['expected_etag'] ) ||
			! is_string( $input['expected_etag'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $input['expected_etag'] ) ||
			! hash_equals( self::etag( $post ), $input['expected_etag'] ) ) {
			return self::failure( 'invalid_content_or_conflict' );
		}

		// Best-effort second preflight immediately before the WP update. This
		// is not a DB transaction and must not be presented as atomic.
		$fresh = get_post( $id );
		if ( ! ( $fresh instanceof \WP_Post ) || ! self::is_draft( $fresh ) ||
			! hash_equals( self::etag( $fresh ), $input['expected_etag'] ) ||
			! DelegatedPermissions::can( 'edit_post', $id ) ) {
			return self::failure( 'draft_changed_or_permission_revoked' );
		}

		$updated = wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_title'   => sanitize_text_field( $input['title'] ),
					'post_content' => $input['content'],
					'post_status'  => 'draft',
				)
			),
			true
		);

		if ( is_wp_error( $updated ) || (int) $updated !== $id ) {
			Logger::record(
				'divi5-woocommerce-mcp/wp-update-draft',
				array(
					'success'    => false,
					'error_code' => 'update_failed',
				)
			);
			return self::failure( 'draft_update_failed' );
		}

		$result = get_post( $id );
		if ( ! ( $result instanceof \WP_Post ) || ! self::is_draft( $result ) ) {
			return self::failure( 'unexpected_post_state' );
		}

		Logger::record(

			'divi5-woocommerce-mcp/wp-update-draft',

			array(

				'success' => true,

				'state'   => 'completed',

			)

		);
		return self::draft_result( $result );
	}

	/**
	 * @param array<string, mixed> $input Exact site/post target.
	 */
	private static function can_edit_target( array $input ): bool {
		$id = $input['post_id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! self::valid_site( $input ) ||
			! DelegatedPermissions::can( 'edit_post', $id ) ) {
			return false;
		}

		$post = get_post( $id );
		return $post instanceof \WP_Post && self::is_draft( $post );
	}

	private static function valid_site( array $input ): bool {
		return SiteIdentity::matches( $input['expected_site_id'] ?? null );
	}

	private static function valid_type( string $type ): bool {
		return 'post' === $type || 'page' === $type;
	}

	private static function can_type( string $type ): bool {
		return DelegatedPermissions::can( 'page' === $type ? 'edit_pages' : 'edit_posts' );
	}

	private static function is_draft( \WP_Post $post ): bool {
		return self::valid_type( $post->post_type ) && 'draft' === $post->post_status;
	}

	/**
	 * @param array<string, mixed> $input Candidate title/content.
	 */
	private static function valid_content( array $input ): bool {
		return isset( $input['title'], $input['content'] ) &&
			is_string( $input['title'] ) && '' !== trim( $input['title'] ) &&
			strlen( $input['title'] ) <= self::MAX_TITLE_BYTES &&
			is_string( $input['content'] ) && strlen( $input['content'] ) <= self::MAX_CONTENT_BYTES;
	}

	/**
	 * Fingerprint of the last read contents, not a transactional CAS lock.
	 */
	private static function etag( \WP_Post $post ): string {
		return hash(
			'sha256',
			SiteIdentity::id() . "\0" . (string) $post->ID . "\0" .
			$post->post_title . "\0" . $post->post_content . "\0" .
			$post->post_status . "\0" . $post->post_modified_gmt
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function draft_result( \WP_Post $post ): array {
		return array(
			'success'      => true,
			'site_id'      => SiteIdentity::id(),
			'post_id'      => $post->ID,
			'post_type'    => $post->post_type,
			'post_status'  => $post->post_status,
			'title'        => $post->post_title,
			'content'      => $post->post_content,
			'modified_gmt' => $post->post_modified_gmt,
			'etag'         => self::etag( $post ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function input_schema( array $properties, array $required ): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array_merge( array( 'expected_site_id' ), $required ),
			'properties'           => array_merge(
				array(
					'expected_site_id' => array(
						'type'    => 'string',
						'pattern' => '^[a-f0-9]{64}$',
					),
				),
				$properties
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function draft_list_schema(): array {
		return self::input_schema(
			array(
				'post_type' => array(
					'type' => 'string',
					'enum' => array( 'post', 'page' ),
				),
				'offset'    => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => self::MAX_OFFSET,
					'default' => 0,
				),
				'limit'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => self::MAX_PAGE_SIZE,
					'default' => 25,
				),
			),
			array( 'post_type' )
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function draft_id_schema(): array {
		return self::input_schema(
			array(
				'post_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
			array( 'post_id' )
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function draft_content_schema( bool $is_update ): array {
		$properties = array(
			'title'   => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => self::MAX_TITLE_BYTES,
			),
			'content' => array(
				'type'      => 'string',
				'maxLength' => self::MAX_CONTENT_BYTES,
			),
		);

		if ( $is_update ) {
			$properties['post_id']       = array(
				'type'    => 'integer',
				'minimum' => 1,
			);
			$properties['expected_etag'] = array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			);
			$required                    = array( 'post_id', 'expected_etag', 'title', 'content' );
		} else {
			$properties['post_type'] = array(
				'type' => 'string',
				'enum' => array( 'post', 'page' ),
			);
			$required                 = array( 'post_type', 'title', 'content' );
		}

		return self::input_schema( $properties, $required );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'The WordPress draft request is not permitted, changed, or outside this restricted draft-only workflow.',
		);
	}

	private function __construct() {
	}
}
