<?php
// phpcs:disable -- Fixed machine fields shared with the Cloudflare contract; no raw values are forwarded.
/**
 * Privacy-bounded terminal screenshot telemetry.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Telemetry;

use CodeLearner\Divi5WooCommerceMCP\Version;

final class CaptureDiagnostic {
    private const ENUMS = array(
		'source' => array( 'internal', 'external' ),
		'preset' => array( 'custom', 'mobile_screen', 'laptop_screen', 'mobile_full_page', 'laptop_full_page' ),
		'outcome' => array( 'completed', 'failed' ),
		'error' => array( 'none', 'other', 'forbidden', 'capture_worker_failed', 'capture_worker_fatal', 'capture_worker_stalled', 'capture_schedule_failed', 'capture_result_invalid', 'capture_result_write_failed', 'qemu_capture_overlay_invalid', 'qemu_capture_unavailable', 'qemu_capture_anchor_not_found', 'qemu_capture_anchor_unavailable', 'qemu_capture_unsupported', 'qemu_capture_origin_invalid', 'qemu_capture_relay_failed', 'qemu_capture_process_failed', 'qemu_capture_early_boot_stalled', 'qemu_capture_document_not_ready', 'qemu_capture_timeout', 'qemu_capture_guest_failed', 'qemu_capture_png_invalid', 'qemu_capture_document_unavailable' ),
		'mem' => array( 'unknown', 'lt16m', '16to64m', '64to256m', 'ge256m' ),
		'shm' => array( 'unknown', 'lt16m', '16to64m', '64to256m', 'ge256m' ),
		'path' => array( 'unknown', 'beginframe', 'surface', 'view', 'screencast' ),
    );
    private const CAPS = array(
		'js' => 1,
		'elapsed_ms' => 300000,
		'width' => 4096,
		'height' => 30000,
		'png_bytes' => 26214400,
		'requests' => 129,
		'blocked' => 129,
		'upstream_failures' => 129,
		'bytes_served' => 25165824,
		'root_http' => 599,
		'root_fetch_ms' => 135000,
		'request_first_ms' => 135000,
		'request_last_ms' => 135000,
		'serial_frames_sent' => 129,
		'serial_pending_bytes' => 2105348,
		'boot_kernel_console' => 1,
		'boot_early_init' => 1,
		'boot_root_mounted' => 1,
		'boot_init_entered' => 1,
		'boot_proc_ok' => 1,
		'boot_sys_ok' => 1,
		'boot_dev_ok' => 1,
		'boot_retry' => 1,
		'guest_boot' => 1,
		'browser_started' => 1,
		'overlay_applied' => 1,
		'guest_shm_64m' => 1,
		'png_begin' => 1,
		'png_end' => 1,
		'page_commit' => 1,
		'page_dom' => 1,
		'page_load' => 1,
		'page_paint' => 1,
		'page_contentful_paint' => 1,
		'net_ack' => 1,
		'net_requests' => 4096,
		'net_other_origin' => 4096,
		'net_finished' => 4096,
		'net_failed' => 4096,
		'net_http_error' => 4096,
		'net_script_failed' => 4096,
		'net_image_failed' => 4096,
		'net_font_failed' => 4096,
		'net_media_failed' => 4096,
		'net_xhr_failed' => 4096,
		'net_canceled' => 4096,
		'up_redirect' => 128,
		'up_http_403' => 128,
		'up_http_404' => 128,
		'up_http_429' => 128,
		'up_http_5xx' => 128,
		'up_http_other' => 128,
		'up_dns' => 128,
		'up_private' => 128,
		'up_timeout' => 128,
		'up_tls' => 128,
		'up_size' => 128,
		'up_transport' => 128,
		'up_cross_origin' => 128,
		'up_first_http' => 599,
		'up_last_http' => 599,
		'up_first_index' => 128,
		'up_last_index' => 128,
		'host_elapsed_ms' => 300000,
    );

    /** Strict validation at enqueue, queue read and HTTP filtering. */
    public static function normalize($raw): ?array {
        if (!is_array($raw) || !isset($raw['version'],$raw['source'],$raw['preset'],$raw['outcome'],$raw['error'],$raw['js'],$raw['elapsed_ms'])
            || !is_string($raw['version']) || !preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}(?:-beta\.\d{1,6})?$/D',$raw['version'])) { return null; }
        $clean=array('version'=>$raw['version']);
        foreach (self::ENUMS as $key=>$values) {
            if (!array_key_exists($key,$raw)) { continue; }
            if (!is_string($raw[$key]) || !in_array($raw[$key],$values,true)) { return null; }
            $clean[$key]=$raw[$key];
        }
        foreach (self::CAPS as $key=>$max) {
            if (!array_key_exists($key,$raw)) { continue; }
            if (!is_int($raw[$key]) || $raw[$key]<0 || $raw[$key]>$max) { return null; }
            $clean[$key]=$raw[$key];
        }
        if (count($raw)!==count($clean) || ($clean['outcome']==='completed')!==($clean['error']==='none')) { return null; }
        return $clean;
    }

    /** Consume signed local job state; do not copy any arbitrary metadata. */
    public static function from_state(array $s): ?array {
        if (!in_array($s['phase']??null,array('completed','failed'),true)
            || !is_int($s['started']??null) || !is_int($s['finished']??null)) { return null; }
        $request=$s['request']??array();
        $error=$s['phase']==='completed'?'none':($s['error_code']??'other');
        $d=array('version'=>Version::NUMBER,'source'=>$request['source_type']??'internal',
            'preset'=>$request['preset']??'custom','outcome'=>$s['phase'],
            'error'=>in_array($error,self::ENUMS['error'],true)?$error:'other',
            'js'=>(int)!empty($request['javascript']),
            'elapsed_ms'=>min(300000,max(0,($s['finished']-$s['started'])*1000)));
        foreach (array('width'=>'image_width','height'=>'image_height','png_bytes'=>'image_byte_size') as $key=>$field) {
            if (is_int($s[$field]??null) && $s[$field]>=0) { $d[$key]=min(self::CAPS[$key],$s[$field]); }
        }
        foreach (self::CAPS as $key=>$max) {
            if (isset($d[$key])) { continue; }
            $progress_key=$key==='root_http'?'root_upstream_status':$key;
            $value=$s['worker_progress'][$progress_key]??null;
            if (is_int($value) && $value>=0) { $d[$key]=min($max,$value); }
        }
        foreach (array_slice((array)($s['warnings']??array()),0,4) as $warning) {
            if (!is_string($warning) || strlen($warning)>4096 || strpos($warning,'qemu_capture_diagnostic:v10;')!==0) { continue; }
            foreach (explode(';',$warning) as $field) {
                $pair=explode('=',$field,2);
                if (count($pair)!==2) { continue; }
                list($key,$value)=$pair;
                $key=array('guest_mem_post'=>'mem','guest_shm_free_post'=>'shm','capture_path'=>'path',
                    'relay_bytes'=>'bytes_served','relay_blocked'=>'blocked','relay_upstream_failures'=>'upstream_failures',
                    'serial_sent'=>'serial_frames_sent','serial_pending'=>'serial_pending_bytes')[$key]??$key;
                if (isset(self::CAPS[$key]) && !in_array($key,array('js','elapsed_ms','width','height','png_bytes'),true)
                    && preg_match('/^[0-9]{1,9}$/D',$value)) {
                    $d[$key]=min(self::CAPS[$key],(int)$value);
                } elseif (in_array($key,array('mem','shm','path'),true) && in_array($value,self::ENUMS[$key],true)) {
                    $d[$key]=$value;
                }
            }
        }
        return self::normalize($d);
    }

    /** Never delay or change screenshot success when telemetry is unavailable. */
    public static function record(array $state): void {
        try {
            $d=self::from_state($state);
            if ($d!==null) { EventQueue::enqueue('capture_diagnostic',array('diagnostic'=>$d)); }
        } catch (\Throwable $e) { /* Best effort only. */ }
    }
}
