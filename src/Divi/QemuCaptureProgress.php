<?php
// phpcs:disable -- Internal fixed-enum progress bridge, never an MCP input.
/**
 * Per-request observer for the asynchronous capture worker. No raw console,
 * URL, process ID, file path, HTML, headers or credentials leave the engine.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class QemuCaptureProgress {
    private static $observer = null;
    private static $last_stage = '';
    private static $last_at = 0.0;
    private const STAGES = array('worker_authorization','renderer_enter','runtime_verify',
        'relay_listen','qemu_spawn','qemu_poll','qemu_timeout_kill','qemu_output_limit_kill',
        'qemu_boot_retry','qemu_exited','qemu_close_pipes','qemu_proc_close','relay_close','qemu_closed',
        'failure_probe','png_decode','renderer_returned','result_store','worker_finished');

    public static function observe(?callable $observer): void {
        self::$observer = $observer;
        self::$last_stage = '';
        self::$last_at = 0.0;
    }

    public static function due(string $stage): bool {
        return self::$observer !== null && in_array($stage,self::STAGES,true)
            && ($stage !== self::$last_stage || microtime(true)-self::$last_at >= 5.0);
    }

    public static function report(string $stage, array $counts = array()): void {
        if (!self::due($stage)) { return; }
        self::$last_stage = $stage;
        self::$last_at = microtime(true);
        $safe = array();
        foreach (array('requests'=>128,'blocked'=>129,'upstream_failures'=>129,'bytes_served'=>25165824,'serial_frames_sent'=>128,'serial_pending_bytes'=>2105348,
            'root_upstream_status'=>599,'host_elapsed_ms'=>300000,'overlay_applied'=>1,
            'guest_boot'=>1,'guest_shm_64m'=>1,'png_begin'=>1,'png_end'=>1,
            'boot_kernel_console'=>1,'boot_early_init'=>1,'boot_root_mounted'=>1,
            'boot_virtio_missing'=>1,'boot_mount_failed'=>1,'boot_switch_failed'=>1,
            'boot_cmdline'=>1,'boot_memory'=>1,'boot_rcu'=>1,'boot_clocksource'=>1,'boot_devtmpfs'=>1,'boot_pci'=>1,'boot_initramfs_wait'=>1,'boot_initramfs_unpack'=>1,'boot_initramfs_freed'=>1,'boot_run_init'=>1,'boot_init_entered'=>1,'boot_proc_begin'=>1,'boot_proc_ok'=>1,'boot_proc_failed'=>1,'boot_sys_begin'=>1,'boot_sys_ok'=>1,'boot_sys_failed'=>1,'boot_dev_begin'=>1,'boot_dev_ok'=>1,'boot_dev_failed'=>1,'boot_retry'=>1) as $key=>$max) {
            if (isset($counts[$key]) && is_int($counts[$key])) {
                $safe[$key] = min($max,max(0,$counts[$key]));
            }
        }
        try {
            (self::$observer)($stage,$safe);
        } catch (\Throwable $e) {
            // Diagnostics must never alter rendering or authorization.
        }
    }
}
