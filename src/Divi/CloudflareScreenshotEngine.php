<?php
/**
 * Optional real-browser Cloudflare Browser Rendering screenshot backend.
 *
 * Define DIVI5_WC_MCP_CF_ACCOUNT_ID and DIVI5_WC_MCP_CF_API_TOKEN in wp-config.php.
 * The API token needs only the Cloudflare Browser Rendering edit permission.
 * Neither credential is returned by MCP, stored in options or sent in telemetry.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

use CodeLearner\Divi5WooCommerceMCP\Admin\BrowserSettings;

final class CloudflareScreenshotEngine implements ScreenshotEngineInterface {
	/** @var string */
	private $account_id;

	/** @var string */
	private $api_token;

	/** @var callable */
	private $transport;

	/**
	 * @param string|null   $account_id Account ID; null loads the server constant.
	 * @param string|null   $api_token  API token; null loads the server constant.
	 * @param callable|null $transport  Injectable HTTP client for isolated tests.
	 */
	public function __construct( ?string $account_id = null, ?string $api_token = null, ?callable $transport = null ) {
		$saved            = null === $account_id || null === $api_token ? BrowserSettings::credentials() : null;
		$this->account_id = null !== $account_id ? $account_id : ( defined( 'DIVI5_WC_MCP_CF_ACCOUNT_ID' ) ? (string) constant( 'DIVI5_WC_MCP_CF_ACCOUNT_ID' ) : ( $saved['account_id'] ?? '' ) );
		$this->api_token  = null !== $api_token ? $api_token : ( defined( 'DIVI5_WC_MCP_CF_API_TOKEN' ) ? (string) constant( 'DIVI5_WC_MCP_CF_API_TOKEN' ) : ( $saved['api_token'] ?? '' ) );
		$this->transport  = $transport ?? static function ( string $url, array $args ) {
			return wp_remote_post( $url, $args );
		};
	}

	/**
	 * Preserve the host's own compatible renderer, if registered.
	 *
	 * @param mixed                $current Existing renderer from the filter.
	 * @param array<string, mixed> $context Post context.
	 * @return ScreenshotEngineInterface|null
	 */
	public static function register( $current, array $context = array() ): ?ScreenshotEngineInterface {
		if ( $current instanceof ScreenshotEngineInterface ) {
			return $current;
		}
		$engine = new self();
		return $engine->is_available() ? $engine : null;
	}

	public function id(): string {
		return 'cloudflare-browser-rendering';
	}

	public function is_available(): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}$/iD', $this->account_id ) && strlen( trim( $this->api_token ) ) >= 20;
	}

	/**
	 * @param array<string, mixed> $request Validated screenshot request.
	 * @return array<string, mixed>
	 */
	public function render( array $request ): array {
		if ( ! $this->is_available() ) {
			return self::failure( 'render_engine_unavailable', 'Cloudflare Browser Rendering is not configured in wp-config.php.' );
		}

		$url = isset( $request['url'] ) && is_string( $request['url'] ) ? $request['url'] : '';
		if ( ! self::is_same_site_https_url( $url ) ) {
			return self::failure( 'invalid_internal_page_url', 'The screenshot URL must be an HTTPS URL from the configured WordPress site.' );
		}

		$width  = isset( $request['width'] ) ? (int) $request['width'] : 0;
		$height = isset( $request['height'] ) && null !== $request['height'] ? (int) $request['height'] : 900;
		$format = isset( $request['format'] ) ? (string) $request['format'] : 'png';
		if ( $width < 240 || $width > 4096 || $height < 100 || $height > 8192 || ! in_array( $format, array( 'png', 'jpeg' ), true ) ) {
			return self::failure( 'invalid_renderer_request', 'Screenshot viewport or format is invalid.' );
		}

		$screenshot = array(
			'type'     => $format,
			'encoding' => 'binary',
			'fullPage' => ! empty( $request['full_page'] ),
		);
		if ( 'jpeg' === $format && isset( $request['quality'] ) && null !== $request['quality'] ) {
			$screenshot['quality'] = max( 1, min( 100, (int) $request['quality'] ) );
		}

		$payload = array(
			'url'               => $url,
			'viewport'          => array(
				'width'             => $width,
				'height'            => $height,
				'deviceScaleFactor' => 1,
			),
			'screenshotOptions' => $screenshot,
			'gotoOptions'       => array(
				'waitUntil' => 'networkidle2',
				'timeout'   => 20000,
			),
			'waitForTimeout'    => 350,
		);

		$body = wp_json_encode( $payload );
		if ( ! is_string( $body ) ) {
			return self::failure( 'renderer_request_invalid', 'Could not encode the browser rendering request.' );
		}

		$endpoint = 'https://api.cloudflare.com/client/v4/accounts/' . $this->account_id . '/browser-rendering/screenshot?cacheTTL=0';
		$limit    = isset( $request['max_bytes'] ) ? (int) $request['max_bytes'] : 26214400;
		$args     = array(
			'timeout'             => 30,
			'redirection'         => 0,
			'limit_response_size' => $limit + 1,
			'headers'             => array(
				'Authorization' => 'Bearer ' . $this->api_token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'image/png, image/jpeg',
			),
			'body'                => $body,
		);

		try {
			$response = call_user_func( $this->transport, $endpoint, $args );
		} catch ( \Throwable $throwable ) {
			return self::failure( 'render_failed', 'The browser rendering service could not be contacted.' );
		}

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return self::failure( 'render_failed', 'The browser rendering request failed at the HTTP transport.' );
		}
		if ( ! is_array( $response ) ) {
			return self::failure( 'render_failed', 'The browser rendering service returned an invalid response.' );
		}

		$status = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : (int) ( $response['response']['code'] ?? 0 );
		if ( 200 !== $status ) {
			$code = 429 === $status ? 'render_provider_rate_limited' : ( in_array( $status, array( 401, 403 ), true ) ? 'render_provider_unauthorized' : 'render_provider_error' );
			return self::failure( $code, 'Cloudflare Browser Rendering returned HTTP ' . $status . '. Check provider permissions, limits and service status.' );
		}

		$image = function_exists( 'wp_remote_retrieve_body' ) ? wp_remote_retrieve_body( $response ) : ( $response['body'] ?? '' );
		if ( ! is_string( $image ) || '' === $image || strlen( $image ) > $limit ) {
			return self::failure( 'render_output_invalid', 'The browser rendering service returned missing or oversized image bytes.' );
		}

		return array(
			'success'       => true,
			'image_data'    => $image,
			'render_method' => $this->id(),
		);
	}

	private static function is_same_site_https_url( string $url ): bool {
		if ( ! function_exists( 'home_url' ) || ! function_exists( 'wp_parse_url' ) ) {
			return false;
		}
		$target = wp_parse_url( $url );
		$home   = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $target ) || ! is_array( $home ) ) {
			return false;
		}
		return 'https' === ( $target['scheme'] ?? '' )
			&& 'https' === ( $home['scheme'] ?? '' )
			&& isset( $target['host'], $home['host'] )
			&& strtolower( (string) $target['host'] ) === strtolower( (string) $home['host'] )
			&& (int) ( $target['port'] ?? 443 ) === (int) ( $home['port'] ?? 443 )
			&& ! isset( $target['user'] )
			&& ! isset( $target['pass'] )
			&& ! isset( $target['fragment'] );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code, string $message ): array {
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => $message,
		);
	}
}
