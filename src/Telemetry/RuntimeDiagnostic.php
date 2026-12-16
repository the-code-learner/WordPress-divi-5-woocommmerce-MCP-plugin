<?php
// phpcs:disable -- Fixed machine fields shared with the Cloudflare contract.
/**
 * Privacy-bounded runtime installation transition telemetry.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Telemetry;

use CodeLearner\Divi5WooCommerceMCP\Version;

final class RuntimeDiagnostic {
    private const PHASES = array('reinstalling','downloading','verifying','extracting','ready','retry_pending');
    private const ERRORS = array('none','other','private_root_unavailable','private_storage_unavailable','unsafe_storage_path','lock_unavailable','installer_exception','site_secret_unavailable','existing_bundle_quarantine_failed','unsafe_staging_path','staging_not_writable','insufficient_disk_space','partial_download_invalid','archive_activation_failed','chunk_cleanup_failed','server_range_unsupported','range_transfer_failed','download_storage_failed','download_append_failed','staged_file_tampered','runtime_directory_failed','runtime_file_install_failed','runtime_permissions_failed','runtime_hash_failed','runtime_manifest_failed','runtime_commit_verification_failed','official_archive_failure','runtime_extraction_failure');

    public static function normalize($d): ?array {
        if (!is_array($d) || count($d)!==6
            || !isset($d['version'],$d['phase'],$d['error'],$d['downloaded_bytes'],$d['files_installed'],$d['verified'])
            || !is_string($d['version']) || !preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}(?:-beta\.\d{1,6})?$/D',$d['version'])
            || !in_array($d['phase'],self::PHASES,true) || !in_array($d['error'],self::ERRORS,true)
            || !is_int($d['downloaded_bytes']) || $d['downloaded_bytes']<0 || $d['downloaded_bytes']>175172105
            || !is_int($d['files_installed']) || $d['files_installed']<0 || $d['files_installed']>256
            || !in_array($d['verified'],array(0,1),true)
            || ($d['phase']==='ready')!==($d['verified']===1)
            || ($d['phase']==='retry_pending')===($d['error']==='none')) { return null; }
        return array('version'=>$d['version'],'phase'=>$d['phase'],'error'=>$d['error'],
            'downloaded_bytes'=>$d['downloaded_bytes'],'files_installed'=>$d['files_installed'],'verified'=>$d['verified']);
    }

    /** Report phase/error transitions, not every downloaded chunk or file. */
    public static function record(array $previous,array $state): void {
        try {
            $phase=$state['phase']??null;
            $error=$phase==='retry_pending'?($state['error_code']??'other'):'none';
            if ($phase===($previous['phase']??null) && ($state['error_code']??null)===($previous['error_code']??null)) { return; }
            if (!in_array($error,self::ERRORS,true)) {
                $error=is_string($error)&&strpos($error,'official_')===0?'official_archive_failure':
                    (is_string($error)&&strpos($error,'runtime_')===0?'runtime_extraction_failure':'other');
            }
            $d=self::normalize(array('version'=>Version::NUMBER,'phase'=>$phase,'error'=>$error,
                'downloaded_bytes'=>min(175172105,max(0,(int)($state['downloaded_bytes']??0))),
                'files_installed'=>min(256,max(0,(int)($state['files_installed']??0))),
                'verified'=>(int)($phase==='ready')));
            if ($d!==null) { EventQueue::enqueue('runtime_diagnostic',array('diagnostic'=>$d)); }
        } catch (\Throwable $e) { /* Best effort only. */ }
    }
}
