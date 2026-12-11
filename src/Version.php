<?php
/**
 * Plugin version.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP;

final class Version {
	public const NUMBER = '1.4.0-beta.109';

	/**
	 * Identify what is actually installed, independently of whether
	 * the administrator chose the stable or latest update channel.
	 */
	public static function release_type( string $version = self::NUMBER ): string {
		return 1 === preg_match( '/-beta\.[1-9][0-9]*$/D', $version ) ? 'beta' : 'stable';
	}

	public static function beta_number( string $version = self::NUMBER ): ?int {
		return 1 === preg_match( '/-beta\.([1-9][0-9]*)$/D', $version, $matches ) ? (int) $matches[1] : null;
	}

	private function __construct() {
	}
}
