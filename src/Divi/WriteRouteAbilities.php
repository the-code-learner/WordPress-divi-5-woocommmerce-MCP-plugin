<?php
/**
 * Conservative authoring route discovery for active Divi module schemas.
 *
 * A module setting can appear in the runtime parameter graph without being
 * safely writable by the semantic mutation engine. This read-only advisor
 * distinguishes possible routes without granting write permission.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

final class WriteRouteAbilities {
	private const CATEGORY = 'divi5-woocommerce-mcp';

	private const MAX_LIMIT = 100;

	private const MAX_OFFSET = 1000;

	public static function hooks(): void {
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_abilities(): void {
		wp_register_ability(
			'divi5-woocommerce-mcp/divi-module-write-routes',
			array(
				'label'               => __( 'Discover safe validation routes for Divi module settings', 'mcp-bridge-for-divi-woocommerce' ),
				'description'         => __( 'Compare the live Divi module parameter graph with the semantic authoring graph and identify candidates for semantic or native document validation. This is read-only advice, never permission to write.', 'mcp-bridge-for-divi-woocommerce' ),
				'category'            => self::CATEGORY,
				'execute_callback'    => array( self::class, 'describe_routes' ),
				'permission_callback' => array( self::class, 'can_read' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'expected_site_id', 'module_name' ),
					'properties'           => array(
						'expected_site_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
						'module_name'      => array(
							'type'      => 'string',
							'pattern'   => '^[a-z0-9-]+/[a-z0-9-]+$',
							'maxLength' => 128,
						),
						'offset'           => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => self::MAX_OFFSET,
							'default' => 0,
						),
						'limit'            => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => self::MAX_LIMIT,
							'default' => 50,
						),
					),
				),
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
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * Every permission and direct execute callback checks live WordPress user
	 * and exact site. The site fingerprint is not itself an authorization.
	 *
	 * @param array<string, mixed> $input Required site identity.
	 */
	public static function can_read( array $input = array() ): bool {
		return DelegatedPermissions::can( 'edit_posts' ) &&
			SiteIdentity::matches( $input['expected_site_id'] ?? null );
	}

	/**
	 * @param array<string, mixed> $input Module and site ID.
	 * @return array<string, mixed>
	 */
	public static function describe_routes( array $input ): array {
		if ( ! self::can_read( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$name   = $input['module_name'] ?? null;
		$offset = $input['offset'] ?? 0;
		$limit  = $input['limit'] ?? 50;
		if ( ! is_string( $name ) || strlen( $name ) > 128 ||
			1 !== preg_match( '/^[a-z0-9-]+\/[a-z0-9-]+$/D', $name ) ||
			! is_int( $offset ) || $offset < 0 || $offset > self::MAX_OFFSET ||
			! is_int( $limit ) || $limit < 1 || $limit > self::MAX_LIMIT ) {
			return self::failure( 'invalid_module_or_pagination' );
		}

		$descriptor = RuntimeModuleRegistry::describe( $name );
		if ( true !== ( $descriptor['success'] ?? false ) ) {
			return self::failure( 'module_not_registered' );
		}

		$advice                  = self::classify( $descriptor, $offset, $limit );
		$advice['success']       = true;
		$advice['site_id']       = SiteIdentity::id();
		$advice['module_name']   = $name;
		$advice['error_code']    = null;
		$advice['error_message'] = null;
		return $advice;
	}

	/**
	 * Pure read-only route classifier for test fixtures and live descriptors.
	 * Neither the semantic parameter graph nor a native path is a guarantee
	 * that a document-specific write will be permitted.
	 *
	 * @param array<string, mixed> $descriptor Runtime module descriptor.
	 * @return array<string, mixed>
	 */
	public static function classify( array $descriptor, int $offset = 0, int $limit = 50 ): array {
		if ( $offset < 0 || $offset > self::MAX_OFFSET ||
			$limit < 1 || $limit > self::MAX_LIMIT ) {
			return array(
				'success'    => false,
				'error_code' => 'invalid_pagination',
			);
		}

		$semantic_authoring = array();
		$parameters         = isset( $descriptor['parameters'] ) && is_array( $descriptor['parameters'] ) ? $descriptor['parameters'] : array();
		foreach ( $parameters as $parameter ) {
			if ( is_array( $parameter ) && isset( $parameter['semantic_path'] ) &&
				is_string( $parameter['semantic_path'] ) && '' !== $parameter['semantic_path'] ) {
				$semantic_authoring[ $parameter['semantic_path'] ] = true;
			}
		}

		$graph = isset( $descriptor['parameter_graph'] ) && is_array( $descriptor['parameter_graph'] ) ?
			$descriptor['parameter_graph'] : array();

		$routes = array();
		foreach ( $graph as $parameter ) {
			if ( ! is_array( $parameter ) || ! isset( $parameter['semantic_path'] ) ||
				! is_string( $parameter['semantic_path'] ) ||
				'' === $parameter['semantic_path'] || strlen( $parameter['semantic_path'] ) > 255 ) {
				continue;
			}

			$semantic_path = $parameter['semantic_path'];
			$semantic      = isset( $semantic_authoring[ $semantic_path ] );

			$native_path = isset( $parameter['native_path'] ) && is_string( $parameter['native_path'] ) &&
				1 === preg_match( '/^[a-zA-Z0-9_.-]{1,255}$/D', $parameter['native_path'] ) ?
				$parameter['native_path'] : null;

			$route = 'unknown_no_validated_route';
			if ( $semantic ) {
				$route = 'semantic_validation_candidate';
			} elseif ( null !== $native_path ) {
				$route = 'native_validation_candidate';
			}

			$routes[] = array(
				'semantic_path'             => $semantic_path,
				'runtime_type'              => isset( $parameter['type'] ) && is_string( $parameter['type'] ) ? $parameter['type'] : 'unknown',
				'semantic_authoring_listed' => $semantic,
				'native_path_hint'          => $native_path,
				'native_provenance'         => isset( $parameter['native_provenance'] ) && is_string( $parameter['native_provenance'] ) ? $parameter['native_provenance'] : 'unknown',
				'route'                     => $route,
				'validated_for_this_post'   => false,
			);
		}

		$total = count( $routes );
		return array(
			'success'                    => true,
			'items'                      => array_slice( $routes, $offset, $limit ),
			'total'                      => $total,
			'offset'                     => $offset,
			'limit'                      => $limit,
			'next_offset'               => $offset + $limit < $total ? $offset + $limit : null,
			'performed_write'            => false,
			'next_step_semantic'          => 'Get a document snapshot, then call divi-document-validate; mutate only if that exact batch validates.',
			'next_step_native'            => 'Use exact document-native attributes from divi-document-get(include_native=true) and call divi-document-native-validate before any mutate.',
			'no_verified_route_behavior'  => 'Fail closed: do not infer native structures or guess unsupported settings.',
			'discovery_is_authorization'  => false,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'A valid live user, exact WordPress site and registered Divi module are required for read-only write-route discovery.',
		);
	}

	private function __construct() {
	}
}
