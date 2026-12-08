<?php
/**
 * Audit logging seam.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Audit;

final class Logger {
	/**
	 * Persist a sanitized event locally and preserve the existing hook.
	 * Persisting is best-effort if the table has not been installed yet.
	 *
	 * @param string               $action  Ability/action identifier.
	 * @param array<string, mixed> $context Safe structured context.
	 */
	public static function record( string $action, array $context = array() ): void {
		/**
		 * Fires when the plugin records an MCP audit event.
		 *
		 * Only allowlisted primitive metadata is dispatched; no raw payloads.
		 *
		 * @param string               $action  Ability/action identifier.
		 * @param array<string, mixed> $context Safe structured context.
		 */
		$safe_context = Store::sanitize_context( $context );
		Store::record( $action, $safe_context );
		if ( function_exists( 'do_action' ) ) {
			do_action( 'divi5_wc_mcp_audit_event', $action, $safe_context );
		}
	}

	private function __construct() {
	}
}
