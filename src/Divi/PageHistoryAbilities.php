<?php
/**
 * WordPress Abilities for full-snapshot Divi version history.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;

final class PageHistoryAbilities {
	private const PREFIX      = 'divi5-woocommerce-mcp/';
	private const REF_PATTERN = '^(snap|wp):[1-9][0-9]*$';

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		self::register( 'divi-history-list', 'List a page version timeline', 'Lists whole-page snapshot commits and existing WordPress revisions, without modifying the page.', 'listing', false, false );
		self::register( 'divi-history-get', 'Inspect a page snapshot', 'Reads an authorized complete Divi page snapshot. Optionally includes full native Divi content.', 'get', true, false );
		self::register( 'divi-history-diff', 'Compare two page versions', 'Reports a bounded structural comparison of two complete Divi page snapshots.', 'diff', true, false );
		self::register( 'divi-history-preview', 'Preview a previous page version', 'Provides a short-lived authenticated on-site WordPress frontend preview URL of the selected complete snapshot.', 'preview', true, false );
		self::register( 'divi-history-image-preview', 'Render a saved Divi version as a CSS-subset PNG', 'Returns Base64 PNG bytes from the authorized saved native content using local PHP/GD. It is not a browser screenshot.', 'image_preview', true, false );
		self::register( 'divi-history-restore', 'Restore a page as a new snapshot', 'Copies a complete earlier page snapshot into an editable draft after both current hashes match; preserves old versions. Inspect divi-history-list, get and diff first; refresh current hashes and verify after restore. See divi-workflow-guide.', 'restore', true, true );
	}

	private static function register( string $name, string $label, string $description, string $method, bool $need_ref, bool $write ): void {
		$properties = array(
			'post_id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		$required   = array( 'post_id' );
		if ( $need_ref ) {
			$properties['revision_ref'] = array(
				'type'    => 'string',
				'pattern' => self::REF_PATTERN,
			);
			$required[]                 = 'revision_ref';
		}
		if ( 'divi-history-list' === $name ) {
			$properties['limit']     = array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 50,
				'default' => 25,
			);
			$properties['before_id'] = array(
				'type'    => 'integer',
				'minimum' => 1,
			);
		} elseif ( 'divi-history-get' === $name ) {
			$properties['include_content'] = array(
				'type'    => 'boolean',
				'default' => false,
			);
		} elseif ( 'divi-history-diff' === $name ) {
			$properties['compare_to_ref'] = array(
				'type'    => 'string',
				'pattern' => self::REF_PATTERN,
			);
		} elseif ( 'divi-history-image-preview' === $name ) {
			$properties['width']  = array(
				'type'    => 'integer',
				'minimum' => 240,
				'maximum' => 1600,
				'default' => 390,
			);
			$properties['height'] = array(
				'type'    => 'integer',
				'minimum' => 320,
				'maximum' => 1200,
				'default' => 800,
			);
			$properties['engine'] = array(
				'type'    => 'string',
				'enum'    => array( 'php', 'go' ),
				'default' => 'php',
			);
		} elseif ( $write ) {
			$properties['expected_document_token'] = array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			);
			$properties['expected_fields_sha']     = array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			);
			$required[]                            = 'expected_document_token';
			$required[]                            = 'expected_fields_sha';
		}
		wp_register_ability(
			self::PREFIX . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => 'divi5-woocommerce-mcp',
				'execute_callback'    => array( self::class, $method ),
				'permission_callback' => array( self::class, 'can_read' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => $required,
					'properties'           => $properties,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'properties'           => array( 'success' => array( 'type' => 'boolean' ) ),
				),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => false,
					'mcp'          => array(
						'public' => true,
						'type'   => 'tool',
					),
					'annotations'  => array(
						'readonly'    => ! $write,
						'destructive' => $write,
						'idempotent'  => ! $write,
					),
				),
			)
		);
	}

	public static function can_read( array $input = array() ): bool {
		return DelegatedPermissions::can_edit_post( $input );
	}

	private static function denied( array $input ): array {
		return DelegatedPermissions::forbidden( (int) ( $input['post_id'] ?? 0 ) );
	}

	public static function listing( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::denied( $input );
		}
		$id      = (int) $input['post_id'];
		$history = PageHistory::listing_page( $id, (int) ( $input['limit'] ?? 25 ), (int) ( $input['before_id'] ?? 0 ) );
		return array(
			'success'            => true,
			'post_id'            => $id,
			'versions'           => $history['versions'],
			'has_more'           => $history['has_more'],
			'next_before_id'     => $history['next_before_id'],
			'current_token'      => PageHistory::current_token( $id ),
			'current_fields_sha' => PageHistory::current_fingerprint( $id ),
			'storage_model'      => 'linear_complete_snapshots',
		);
	}

	public static function get( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::denied( $input );
		}
		$snapshot = PageHistory::snapshot( (int) $input['post_id'], (string) $input['revision_ref'] );
		if ( null === $snapshot ) {
			return array(
				'success'    => false,
				'error_code' => 'snapshot_not_found',
			);
		}
		$fields = $snapshot['fields'];
		$result = array(
			'success'       => true,
			'post_id'       => (int) $input['post_id'],
			'version'       => array_diff_key( $snapshot, array( 'fields' => true ) ),
			'content_bytes' => strlen( $fields['post_content'] ),
			'title'         => $fields['post_title'],
		);
		if ( true === ( $input['include_content'] ?? false ) ) {
			$result['fields'] = $fields;
		}
		return $result;
	}

	public static function diff( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::denied( $input );
		}
		$id     = (int) $input['post_id'];
		$source = PageHistory::snapshot( $id, (string) $input['revision_ref'] );
		$target = isset( $input['compare_to_ref'] ) ?
			PageHistory::snapshot( $id, (string) $input['compare_to_ref'] ) :
			PageHistory::current_fields( $id );
		if ( null === $source || null === $target ) {
			return array(
				'success'    => false,
				'error_code' => 'snapshot_not_found',
			);
		}
		$before = $source['fields'];
		$after  = isset( $target['fields'] ) ? $target['fields'] : $target;
		if ( strlen( $before['post_content'] ) > 8388608 || strlen( $after['post_content'] ) > 8388608 ) {
			return array(
				'success'    => false,
				'error_code' => 'history_diff_too_large',
			);
		}
		$old_blocks = function_exists( 'parse_blocks' ) ? parse_blocks( $before['post_content'] ) : array();
		$new_blocks = function_exists( 'parse_blocks' ) ? parse_blocks( $after['post_content'] ) : array();
		return array(
			'success'               => true,
			'post_id'               => $id,
			'source'                => (string) $input['revision_ref'],
			'target'                => (string) ( $input['compare_to_ref'] ?? 'HEAD' ),
			'changed'               => $before !== $after,
			'title_changed'         => $before['post_title'] !== $after['post_title'],
			'excerpt_changed'       => $before['post_excerpt'] !== $after['post_excerpt'],
			'content_changed'       => $before['post_content'] !== $after['post_content'],
			'before_content_sha256' => hash( 'sha256', $before['post_content'] ),
			'after_content_sha256'  => hash( 'sha256', $after['post_content'] ),
			'before_content_bytes'  => strlen( $before['post_content'] ),
			'after_content_bytes'   => strlen( $after['post_content'] ),
			'before_modules'        => self::count_blocks( $old_blocks ),
			'after_modules'         => self::count_blocks( $new_blocks ),
			'note'                  => 'Full native Divi snapshots are preserved; the summary is not a browser screenshot.',
		);
	}

	private static function count_blocks( array $blocks ): array {
		$counts    = array();
		$pending   = array(
			array(
				'nodes' => $blocks,
				'depth' => 0,
			),
		);
		$seen      = 0;
		$truncated = false;
		while ( ! empty( $pending ) ) {
			$frame = array_pop( $pending );
			foreach ( $frame['nodes'] as $node ) {
				if ( ! is_array( $node ) ) {
					continue;
				}
				if ( ++$seen > 5000 ) {
					$truncated = true;
					break 2;
				}
				$name = (string) ( $node['blockName'] ?? '' );
				if ( '' !== $name ) {
					$counts[ $name ] = (int) ( $counts[ $name ] ?? 0 ) + 1;
				}
				if ( ! empty( $node['innerBlocks'] ) && is_array( $node['innerBlocks'] ) ) {
					if ( $frame['depth'] >= 32 ) {
						$truncated = true;
					} else {
						$pending[] = array(
							'nodes' => $node['innerBlocks'],
							'depth' => $frame['depth'] + 1,
						);
					}
				}
			}
		}
		ksort( $counts );
		$counts = array_slice( $counts, 0, 100, true );
		if ( $truncated ) {
			$counts['__truncated'] = 1;
		}
		return $counts;
	}

	public static function preview( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::denied( $input );
		}
		$id  = (int) $input['post_id'];
		$url = PageHistory::preview_url( $id, (string) $input['revision_ref'] );
		if ( null === $url ) {
			return array(
				'success'    => false,
				'error_code' => 'preview_unavailable',
			);
		}
		return array(
			'success'                => true,
			'post_id'                => $id,
			'revision_ref'           => (string) $input['revision_ref'],
			'preview_url'            => $url,
			'preview_kind'           => 'authenticated_frontend_for_human',
			'agent_pixels_available' => false,
			'note'                   => 'An authenticated preview URL is not an image rendered for an MCP agent.',
		);
	}

	/** Return a real PNG of historical content, labelled as CSS-subset only. */
	public static function image_preview( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::denied( $input );
		}
		$id     = (int) $input['post_id'];
		$ref    = (string) $input['revision_ref'];
		$engine = (string) ( $input['engine'] ?? 'php' );
		if ( ! in_array( $engine, array( 'php', 'go' ), true ) ) {
			return array(
				'success'                => false,
				'error_code'             => 'unsupported_history_image_engine',
				'agent_pixels_available' => false,
			);
		}
		$snapshot = PageHistory::snapshot( $id, $ref );
		if ( null === $snapshot ) {
			return array(
				'success'                => false,
				'error_code'             => 'snapshot_not_found',
				'agent_pixels_available' => false,
			);
		}
		$renderer = 'go' === $engine ? GoCssRenderer::class : PhpCssRenderer::class;
		$result   = $renderer::render_snapshot_mcp(
			$id,
			$snapshot['fields']['post_content'],
			(int) ( $input['width'] ?? 390 ),
			(int) ( $input['height'] ?? 800 )
		);

		$result['image_engine']           = $engine;
		$result['revision_ref']           = $ref;
		$result['snapshot_fields_sha256'] = $snapshot['hash'];
		$result['image_source']           = 'saved_native_divi_snapshot';
		$result['is_browser_screenshot']  = false;
		$result['agent_pixels_available'] = true === ( $result['success'] ?? false );
		return $result;
	}

	public static function restore( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::denied( $input );
		}
		return PageHistory::restore(
			(int) $input['post_id'],
			(string) $input['revision_ref'],
			(string) $input['expected_document_token'],
			(string) $input['expected_fields_sha']
		);
	}

	private function __construct() {}
}
