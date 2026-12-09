<?php
/**
 * Security capability helpers.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Security;

final class Capabilities {
	public static function can_read(): bool {
		return DelegatedPermissions::can( 'read' );
	}

	public static function can_edit_posts(): bool {
		return DelegatedPermissions::can( 'edit_posts' );
	}

	public static function can_publish_posts(): bool {
		return DelegatedPermissions::can( 'publish_posts' );
	}

	private function __construct() {
	}
}
