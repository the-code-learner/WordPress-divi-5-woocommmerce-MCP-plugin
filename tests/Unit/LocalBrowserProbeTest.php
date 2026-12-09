<?php
/**
 * Local browser preflight probe tests.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\LocalBrowserProbe;
use PHPUnit\Framework\TestCase;

final class LocalBrowserProbeTest extends TestCase {
	public function test_probe_has_no_user_controlled_arguments(): void {
		$probe = new \ReflectionMethod( LocalBrowserProbe::class, 'run' );
		self::assertTrue( $probe->isPublic() );
		self::assertTrue( $probe->isStatic() );
		self::assertSame( 0, $probe->getNumberOfParameters() );
	}

	public function test_privacy_safe_stage_response_never_discloses_stderr_or_paths(): void {
		$formatter = new \\ReflectionMethod( LocalBrowserProbe::class, 'public_result' );
		$formatter->setAccessible( true );
		$failure = $formatter->invoke(
			null,
			array(
				'success'        => false,
				'error_code'     => 'local_browser_sigtrap',
				'stderr_present' => true,
				'private_stderr' => 'https://example.test/?secret=never-expose /home/private/wp-config.php',
			)
		);
		self::assertSame(
			array(
				'status'         => 'failed',
				'error_code'     => 'local_browser_sigtrap',
				'stderr_present' => true,
			),
			$failure
		);
		self::assertArrayNotHasKey( 'private_stderr', $failure );
		self::assertArrayNotHasKey( 'url', $failure );
		self::assertArrayNotHasKey( 'path', $failure );

		$skipped = $formatter->invoke(
			null,
			array(
				'success'    => false,
				'error_code' => 'probe_not_run',
			)
		);
		self::assertSame( 'not_run', $skipped['status'] );
	}

	public function test_probe_reports_missing_browser_without_exposing_private_details(): void {
		$result = LocalBrowserProbe::run();
		// In the unit-test checkout there is no binary release asset yet.
		// Running this test on a machine with a real bundled release is also
		// valid, so do not insist that local Chromium is absent.
		self::assertArrayHasKey( 'success', $result );
		self::assertTrue( $result['local_only'] );
		self::assertArrayHasKey( 'error_code', $result );
		self::assertIsArray( $result['version_probe'] ?? array() );
		if ( ! $result['success'] ) {
			self::assertIsString( $result['error_code'] );
			self::assertStringNotContainsString( 'https://', (string) $result['error_code'] );
			self::assertStringNotContainsString( '/home/', (string) $result['error_code'] );
		}
		self::assertArrayNotHasKey( 'stdout', $result );
		self::assertArrayNotHasKey( 'stderr', $result );
		self::assertArrayNotHasKey( 'url', $result );
		self::assertArrayNotHasKey( 'binary', $result );
	}
}
