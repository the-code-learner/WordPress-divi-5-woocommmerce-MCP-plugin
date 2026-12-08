<?php
/**
 * Site-bound, explicitly enabled, append-only Base64 image uploads.
 *
 * The only permitted destination is an MCP-managed uploads subdirectory.
 * Uploaded images are PUBLIC media: never send credentials or private data.
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Filesystem;

use CodeLearner\Divi5WooCommerceMCP\Admin\Settings;
use CodeLearner\Divi5WooCommerceMCP\Audit\Logger;
use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;
use CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity;

final class ManagedUpload {
	public const MAX_FILE_BYTES = 4194304;

	public const MAX_CHUNK_BYTES = 65536;

	public const TTL_SECONDS = 900;

	public const CLEANUP_HOOK = 'mcp_bridge_upload_cleanup';

	private const TRANSIENT_PREFIX = 'mcp_bridge_media_upload_';

	private const UPLOAD_FOLDER = 'mcp-bridge-managed';

	private const STAGING_FOLDER = '.staging';

	private const MIME_TYPES = array(
		'png'  => 'image/png',
		'jpg'  => 'image/jpeg',
		'webp' => 'image/webp',
	);

	public static function hooks(): void {
		add_action( self::CLEANUP_HOOK, array( self::class, 'prune' ) );
	}

	/**
	 * Recheck live user privilege, disabled-by-default option and exact site
	 * identity inside every execute callback, not just the Ability layer.
	 *
	 * @param array<string, mixed> $input Exact site precondition.
	 */
	public static function can_upload( array $input = array() ): bool {
		return DelegatedPermissions::can( 'manage_options' ) &&
			DelegatedPermissions::can( 'upload_files' ) &&
			Settings::is_filesystem_uploads_enabled() &&
			SiteIdentity::matches( $input['expected_site_id'] ?? null );
	}

	/**
	 * No user-chosen directories, hidden files or double extensions.
	 *
	 * @param mixed $value Requested public media basename.
	 */
	public static function valid_filename( $value ): bool {
		if ( ! is_string( $value ) ||
			1 !== preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,60}\.(?:png|jpg|webp)$/D', $value ) ) {
			return false;
		}

		return ! SafePaths::sensitive_name( $value );
	}

	/**
	 * Create an unguessable single-user, single-site temporary session.
	 *
	 * @param array<string, mixed> $input Upload request.
	 * @return array<string, mixed>
	 */
	public static function start( array $input ): array {
		if ( ! self::can_upload( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$filename = $input['filename'] ?? null;
		$total    = $input['total_bytes'] ?? null;
		$sha      = $input['expected_sha256'] ?? null;
		if ( ! self::valid_filename( $filename ) || ! is_int( $total ) ||
			$total < 1 || $total > self::MAX_FILE_BYTES || ! self::valid_sha( $sha ) ) {
			return self::failure( 'invalid_upload_preflight' );
		}

		$dirs = self::directories( true );
		if ( null === $dirs ) {
			return self::failure( 'managed_upload_root_unavailable' );
		}

		// Preflight only; the final hard-link operation enforces no-clobber
		// atomically even if a different writer creates this name meanwhile.
		if ( file_exists( $dirs['managed'] . '/' . $filename ) ||
			is_link( $dirs['managed'] . '/' . $filename ) ) {
			return self::failure( 'destination_exists' );
		}

		try {
			$id = bin2hex( random_bytes( 16 ) );
		} catch ( \Throwable $exception ) {
			return self::failure( 'randomness_unavailable' );
		}

		$stage = $dirs['staging'] . '/' . $id . '.part';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Exclusive native creation prevents clobbering; WordPress Filesystem API cannot express O_EXCL.
		$handle = @fopen( $stage, 'x+b' );
		if ( false === $handle ) {
			return self::failure( 'staging_unavailable' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired native exclusive-create handle.
		fclose( $handle );

		$record = array(
			'site_id'      => $input['expected_site_id'],
			'user_id'      => get_current_user_id(),
			'filename'     => $filename,
			'total_bytes'  => $total,
			'expected_sha' => $sha,
			'expires'      => time() + self::TTL_SECONDS,
		);

		if ( ! set_transient( self::TRANSIENT_PREFIX . $id, $record, self::TTL_SECONDS ) ) {
			wp_delete_file( $stage );
			return self::failure( 'session_storage_unavailable' );
		}

		self::schedule_cleanup();

		Logger::record(
			'divi5-woocommerce-mcp/fs-upload-start',
			array(
				'state' => 'pending',
			)
		);
		return array(
			'success'          => true,
			'upload_id'        => $id,
			'expected_site_id' => $input['expected_site_id'],
			'total_bytes'      => $total,
			'next_offset'      => 0,
			'max_chunk_bytes'  => self::MAX_CHUNK_BYTES,
			'expires_at'       => gmdate( 'c', $record['expires'] ),
		);
	}

	/**
	 * Append one canonical Base64 chunk at the exact current byte offset.
	 * fstat/flock establish stream identity while writing; no arbitrary seek.
	 *
	 * @param array<string, mixed> $input Chunk request.
	 * @return array<string, mixed>
	 */
	public static function append( array $input ): array {
		if ( ! self::can_upload( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$id       = $input['upload_id'] ?? null;
		$offset   = $input['offset'] ?? null;
		$encoded  = $input['data_base64'] ?? null;
		$expected = $input['chunk_sha256'] ?? null;
		if ( ! self::valid_id( $id ) || ! is_int( $offset ) || $offset < 0 ||
			$offset > self::MAX_FILE_BYTES || ! is_string( $encoded ) ||
			strlen( $encoded ) > 87384 || ! self::valid_sha( $expected ) ) {
			return self::failure( 'invalid_chunk_preflight' );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Canonical binary MCP transfer, strict decoding plus per-chunk SHA-256.
		$data = base64_decode( $encoded, true );
		if ( ! is_string( $data ) || '' === $data || strlen( $data ) > self::MAX_CHUNK_BYTES ||
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Canonical binary MCP transfer.
			base64_encode( $data ) !== $encoded ||
			! hash_equals( $expected, hash( 'sha256', $data ) ) ) {
			return self::failure( 'invalid_chunk_integrity' );
		}

		$record = self::record( $id, $input['expected_site_id'] );
		$dirs   = self::directories( false );
		if ( null === $record || null === $dirs ) {
			return self::failure( 'upload_session_unavailable' );
		}

		$stage  = $dirs['staging'] . '/' . $id . '.part';
		$handle = self::lock_stage( $stage );
		if ( false === $handle ) {
			return self::failure( 'upload_stage_unavailable_or_busy' );
		}

		// Offset derives from the locked file, not stale client metadata.
		$state = fstat( $handle );
		$size  = is_array( $state ) ? $state['size'] : -1;
		if ( $size !== $offset || $size + strlen( $data ) > $record['total_bytes'] ) {
			self::close_stage( $handle );
			return self::failure( 'upload_offset_mismatch' );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native bounded append on locked per-upload staging descriptor.
		if ( 0 !== @fseek( $handle, 0, SEEK_END ) ) {
			self::close_stage( $handle );
			return self::failure( 'upload_seek_failed' );
		}

		$written     = 0;
		$data_length = strlen( $data );
		while ( $written < $data_length ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Locked binary streaming needs native file-handle writes.
			$part = fwrite( $handle, substr( $data, $written ) );
			if ( false === $part || 0 === $part ) {
				ftruncate( $handle, $size );
				self::close_stage( $handle );
				return self::failure( 'upload_write_failed' );
			}
			$written += $part;
		}

		fflush( $handle );
		self::close_stage( $handle );

		return array(
			'success'         => true,
			'upload_id'       => $id,
			'received_bytes'  => $size + $written,
			'next_offset'     => $size + $written,
			'ready_to_commit' => $size + $written === $record['total_bytes'],
		);
	}

	/**
	 * Validate length, complete SHA-256 and actual image type, then install
	 * by a same-filesystem hard link: atomic no-overwrite on the destination.
	 *
	 * @param array<string, mixed> $input Complete session.
	 * @return array<string, mixed>
	 */
	public static function commit( array $input ): array {
		if ( ! self::can_upload( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$id = $input['upload_id'] ?? null;
		if ( ! self::valid_id( $id ) ) {
			return self::failure( 'invalid_upload_id' );
		}

		$record = self::record( $id, $input['expected_site_id'] );
		$dirs   = self::directories( false );
		if ( null === $record || null === $dirs ) {
			return self::failure( 'upload_session_unavailable' );
		}

		$stage  = $dirs['staging'] . '/' . $id . '.part';
		$handle = self::lock_stage( $stage );
		if ( false === $handle ) {
			return self::failure( 'upload_stage_unavailable_or_busy' );
		}

		$state = fstat( $handle );
		if ( ! is_array( $state ) || $state['size'] !== $record['total_bytes'] ) {
			self::close_stage( $handle );
			return self::failure( 'upload_incomplete' );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Explicit hash_file failure handling on locked staging descriptor.
		$checksum = @hash_file( 'sha256', $stage );
		if ( false === $checksum || ! hash_equals( $record['expected_sha'], $checksum ) ) {
			self::close_stage( $handle );
			return self::failure( 'upload_file_checksum_mismatch' );
		}

		$image     = getimagesize( $stage );
		$extension = strtolower( (string) pathinfo( $record['filename'], PATHINFO_EXTENSION ) );
		if ( ! is_array( $image ) || ! isset( $image['mime'], $image[0], $image[1] ) ||
			! isset( self::MIME_TYPES[ $extension ] ) ||
			self::MIME_TYPES[ $extension ] !== $image['mime'] ||
			$image[0] < 1 || $image[1] < 1 || $image[0] > 6000 ||
			$image[1] > 6000 || $image[0] * $image[1] > 16000000 ) {
			self::close_stage( $handle );
			return self::failure( 'unsupported_or_unsafe_image' );
		}

		$dest = $dirs['managed'] . '/' . $record['filename'];
		if ( file_exists( $dest ) || is_link( $dest ) ) {
			self::close_stage( $handle );
			return self::failure( 'destination_exists' );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native hard link is the atomic create-if-absent primitive; rename() could overwrite another file.
		$installed = @link( $stage, $dest );
		if ( ! $installed ) {
			self::close_stage( $handle );
			return self::failure( 'atomic_install_unavailable_or_destination_exists' );
		}

		// Commit is now visible. Remove the staging name and the single-use
		// token while the exclusive file lock prevents a concurrent append.
		wp_delete_file( $stage );
		delete_transient( self::TRANSIENT_PREFIX . $id );
		self::close_stage( $handle );

		Logger::record(
			'divi5-woocommerce-mcp/fs-upload-commit',
			array(
				'success' => true,
				'state'   => 'completed',
			)
		);
		return array(
			'success'      => true,
			'path'         => self::UPLOAD_FOLDER . '/' . $record['filename'],
			'size'         => $record['total_bytes'],
			'sha256'       => $checksum,
			'mime'         => $image['mime'],
			'public_media' => true,
			'overwritten'  => false,
		);
	}

	/**
	 * Abort is limited to the caller's own uncommitted staging session.
	 *
	 * @param array<string, mixed> $input Session to revoke.
	 * @return array<string, mixed>
	 */
	public static function abort( array $input ): array {
		if ( ! self::can_upload( $input ) ) {
			return self::failure( 'forbidden_or_site_mismatch' );
		}

		$id = $input['upload_id'] ?? null;
		if ( ! self::valid_id( $id ) ) {
			return self::failure( 'invalid_upload_id' );
		}

		$record = self::record( $id, $input['expected_site_id'] );
		$dirs   = self::directories( false );
		if ( null === $record || null === $dirs ) {
			return self::failure( 'upload_session_unavailable' );
		}

		$stage  = $dirs['staging'] . '/' . $id . '.part';
		$handle = self::lock_stage( $stage );
		if ( false === $handle ) {
			return self::failure( 'upload_stage_unavailable_or_busy' );
		}
		wp_delete_file( $stage );
		delete_transient( self::TRANSIENT_PREFIX . $id );
		self::close_stage( $handle );

		return array(
			'success' => true,
			'aborted' => true,
		);
	}

	/**
	 * Cleanup only plugin-generated, expired staging names. No final media.
	 */
	public static function prune(): int {
		$dirs = self::directories( false );
		if ( null === $dirs ) {
			return 0;
		}
		$count = 0;
		try {
			$files = new \FilesystemIterator( $dirs['staging'], \FilesystemIterator::SKIP_DOTS );
			foreach ( $files as $item ) {
				if ( $count >= 100 || ! $item->isFile() || $item->isLink() ||
					1 !== preg_match( '/^[a-f0-9]{32}\.part$/D', $item->getFilename() ) ||
					$item->getMTime() > time() - HOUR_IN_SECONDS ) {
					continue;
				}

				wp_delete_file( $item->getPathname() );
				++$count;
			}
		} catch ( \Throwable $exception ) {
			return $count;
		}

		return $count;
	}

	/**
	 * @param mixed $id Caller-provided random ID.
	 */
	private static function valid_id( $id ): bool {
		return is_string( $id ) && 1 === preg_match( '/^[a-f0-9]{32}$/D', $id );
	}

	/**
	 * @param mixed $sha Untrusted SHA-256.
	 */
	private static function valid_sha( $sha ): bool {
		return is_string( $sha ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $sha );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private static function record( string $id, string $site_id ): ?array {
		$stored = get_transient( self::TRANSIENT_PREFIX . $id );
		if ( ! is_array( $stored ) || ! isset( $stored['site_id'], $stored['user_id'], $stored['filename'], $stored['total_bytes'], $stored['expected_sha'], $stored['expires'] ) ||
			! is_string( $stored['site_id'] ) || ! hash_equals( $stored['site_id'], $site_id ) ||
			get_current_user_id() !== $stored['user_id'] || ! self::valid_filename( $stored['filename'] ) ||
			! is_int( $stored['total_bytes'] ) || $stored['total_bytes'] < 1 || $stored['total_bytes'] > self::MAX_FILE_BYTES ||
			! self::valid_sha( $stored['expected_sha'] ) || ! is_int( $stored['expires'] ) || time() >= $stored['expires'] ) {
			return null;
		}

		return $stored;
	}

	/**
	 * @return array<string, string>|null
	 */
	private static function directories( bool $create ): ?array {
		$root = SafePaths::uploads_root();
		if ( null === $root ) {
			return null;
		}

		$managed = $root . '/' . self::UPLOAD_FOLDER;
		$staging = $managed . '/' . self::STAGING_FOLDER;

		foreach ( array( $managed, $staging ) as $dir ) {
			if ( is_link( $dir ) || ( file_exists( $dir ) && ! is_dir( $dir ) ) ) {
				return null;
			}

			if ( ! is_dir( $dir ) && ( ! $create || ! wp_mkdir_p( $dir ) ) ) {
				return null;
			}
			$resolved = realpath( $dir );
			if ( false === $resolved || ! SafePaths::is_within( $resolved, $root ) ||
				is_link( $dir ) || ! is_dir( $resolved ) ) {
				return null;
			}
		}

		return array(
			'managed' => $managed,
			'staging' => $staging,
		);
	}

	/**
	 * Exclusive lock on a preexisting stage. Never creates a missing path.
	 *
	 * @return resource|false
	 */
	private static function lock_stage( string $stage ) {
		if ( is_link( $stage ) || ! is_file( $stage ) ) {
			return false;
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Non-creating native descriptor required for exclusive staging lock.
		$handle = @fopen( $stage, 'r+b' );
		if ( false === $handle ) {
			return false;
		}

		$opened = fstat( $handle );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Compare opened descriptor identity with current path to reduce replacement races.
		$path_stat = @stat( $stage );
		if ( ! is_array( $opened ) || ! is_array( $path_stat ) ||
			$opened['dev'] !== $path_stat['dev'] || $opened['ino'] !== $path_stat['ino'] ||
			is_link( $stage ) || ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired native staging descriptor close.
			fclose( $handle );
			return false;
		}

		return $handle;
	}

	/**
	 * @param resource $handle Locked file handle.
	 */
	private static function close_stage( $handle ): void {
		flock( $handle, LOCK_UN );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired native staging descriptor close.
		fclose( $handle );
	}

	private static function schedule_cleanup(): void {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CLEANUP_HOOK );
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function failure( string $code ): array {
		// Do not attempt to dispatch audit hooks in a standalone PHPUnit
		// process or when no WordPress user is authenticated.
		if ( function_exists( 'do_action' ) && DelegatedPermissions::can( 'read' ) ) {
			Logger::record(
				'divi5-woocommerce-mcp/fs-upload',
				array(
					'success'    => false,
					'error_code' => $code,
				)
			);
		}
		return array(
			'success'       => false,
			'error_code'    => $code,
			'error_message' => 'The protected MCP media upload was not authorized or failed a safe, bounded transfer validation.',
		);
	}

	private function __construct() {
	}
}
