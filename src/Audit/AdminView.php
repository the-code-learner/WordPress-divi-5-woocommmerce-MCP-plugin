<?php
/**
 * Local WordPress administrator view of the recent sanitized MCP audit.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Audit;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

final class AdminView {
	/**
	 * Render only within the existing WordPress MCP Bridge admin settings.
	 * The MCP API uses cursor pagination for older entries separately.
	 */
	public static function render(): void {
		if ( ! DelegatedPermissions::can( 'manage_options' ) ) {
			return;
		}

		$site_id = SiteIdentity::id();
		if ( '' === $site_id ) {
			return;
		}

		$events = Store::page( $site_id, PHP_INT_MAX, 20 );
		echo '<hr />';
		echo '<h2>' . esc_html__( 'Recent local MCP security audit', 'mcp-bridge-for-divi-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Only allowlisted metadata is stored on this WordPress site. Entries expire after 30 days. The audit is not tamper-proof against site database administrators.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';

		if ( true !== ( $events['success'] ?? false ) ) {
			echo '<p>' . esc_html__( 'Audit storage is currently unavailable. Check that the plugin audit table has been initialized.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
			return;
		}

		$items = $events['items'];
		if ( array() === $items ) {
			echo '<p>' . esc_html__( 'No audit events have been recorded for this WordPress site.', 'mcp-bridge-for-divi-woocommerce' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'UTC time', 'mcp-bridge-for-divi-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'WordPress user ID', 'mcp-bridge-for-divi-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Action', 'mcp-bridge-for-divi-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Result', 'mcp-bridge-for-divi-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Sanitized metadata', 'mcp-bridge-for-divi-woocommerce' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $items as $item ) {
			$context = wp_json_encode( $item['details'] );
			echo '<tr>';
			echo '<td>' . esc_html( $item['recorded_at'] ) . '</td>';
			echo '<td>' . esc_html( (string) $item['user_id'] ) . '</td>';
			echo '<td><code>' . esc_html( $item['action'] ) . '</code></td>';
			echo '<td>' . esc_html( $item['outcome'] ) . '</td>';
			echo '<td><code>' . esc_html( is_string( $context ) ? $context : '{}' ) . '</code></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private function __construct() {
	}
}
