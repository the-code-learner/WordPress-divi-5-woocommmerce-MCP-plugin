<?php
// phpcs:disable -- Experimental QEMU probe; formatting tracked during the acceptance gate.
/**
 * Fixed, offline QEMU/Chromium acceptance probe on the actual WordPress host.
 *
 * The guest is generated and pinned by official GitHub CI, NOT at runtime.
 * It renders synthetic inert HTML; it does not fetch WordPress or external URLs.
 * This is a gate before implementing authenticated real-page relaying.
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

// CLI/QEMU acceptance probes may require this class without Composer.
require_once __DIR__ . '/QemuRuntimeStore.php';
require_once __DIR__ . '/QemuCaptureOverlay.php';

final class QemuBrowserProbe {
    /**
     * Read-only package status. Never launch QEMU or claim that a real Divi
     * screenshot renderer exists before the authorized relay is implemented.
     *
     * @return array<string, mixed>
     */
    public static function package_status(): array {
        $base = QemuRuntimeStore::package_root();
        $required = array(
            'qemu/run-qemu', 'qemu/bin/qemu-system-x86_64',
            'qemu/lib/ld-linux-x86-64.so.2', 'qemu/manifest.json',
            'qemu/modules/accel-tcg-x86_64.so', 'qemu/firmware/bios-microvm.bin',
            'guest-vmlinuz', 'guest-small.cpio.gz', 'guest-root.qcow2',
            'host-capabilities', 'host-loopback-relay',
        );
        $ready = '' !== $base && PHP_OS_FAMILY === 'Linux'
            && in_array( php_uname( 'm' ), array( 'x86_64', 'amd64' ), true );
        foreach ( $required as $file ) {
            if ( ! $ready || ! is_file( $base . $file ) || is_link( $base . $file ) ) {
                $ready = false;
                break;
            }
        }
        $persistent = QemuRuntimeStore::source() === 'persistent_verified';
        $overlay_ready = $persistent && QemuCaptureOverlay::resolve() !== null;
        $capture_ready = $ready && (!$persistent || $overlay_ready);
        return array(
            'backend' => 'qemu-microvm-chromium159',
            'local_only' => true,
            'qemu_package_present' => $ready,
            'runtime_source' => QemuRuntimeStore::source(),
            'native_chromium_bundled' => false,
            'fixture_probe_supported' => $ready,
            'capture_overlay_verified' => $overlay_ready,
            'capture_profile' => $overlay_ready ? QemuCaptureOverlay::PROFILE : ($persistent ? null : 'bundled'),
            'real_page_screenshots_supported' => $capture_ready,
            'real_page_capture_modes' => $capture_ready ? array('png_viewport', 'png_full_page') : array(),
            'reason' => !$ready ? 'qemu_package_unavailable' : ($capture_ready ? 'same_origin_restricted_relay_bounded_png' : 'capture_overlay_invalid'),
        );
    }

    /**
     * Short, fixed, privacy-safe host preflight. Each -S launch intentionally
     * pauses the virtual CPU, so a watchdog termination means QEMU managed to
     * create the requested machine, NOT that Linux/Chromium booted.
     *
     * @return array<string, mixed>
     */
    public static function preflight(): array {
        $base = QemuRuntimeStore::package_root();
        $launcher = $base . 'qemu/run-qemu';
        $disk = $base . 'guest-root.qcow2';
        $kernel = $base . 'guest-vmlinuz';
        $initrd = $base . 'guest-small.cpio.gz';
        $helper = $base . 'host-capabilities';
        $binary = $base . 'qemu/bin/qemu-system-x86_64';
        $loader = $base . 'qemu/lib/ld-linux-x86-64.so.2';
        $firmware = $base . 'qemu/firmware/bios-microvm.bin';
        $result = array(
            'success' => false,
            'backend' => 'qemu-microvm-chromium159',
            'fixture_only' => true,
            'network_enabled' => false,
            'probe_type' => 'paused_microvm_startup',
            'host_address_space_limit' => self::address_space_bucket(),
            'temporary_directory_writable' => is_dir(sys_get_temp_dir()) && is_writable(sys_get_temp_dir()),
            'stages' => array(),
        );
        if (PHP_OS_FAMILY !== 'Linux' || !in_array(php_uname('m'), array('x86_64', 'amd64'), true)) {
            $result['error_code'] = 'qemu_platform_unsupported';
            return $result;
        }
        if (!function_exists('proc_open') || !function_exists('proc_get_status') || !function_exists('proc_terminate')) {
            $result['error_code'] = 'qemu_process_functions_unavailable';
            return $result;
        }
        foreach (array($launcher, $binary, $loader, $firmware, $helper, $disk, $kernel, $initrd) as $path) {
            if (!is_file($path) || is_link($path)) {
                $result['error_code'] = 'qemu_package_missing';
                return $result;
            }
        }
        // WordPress ZIP extraction can strip executable bits from all three
        // QEMU loader components, not only the top-level run-qemu launcher.
        foreach (array($launcher, $binary, $loader, $helper) as $path) {
            if (!is_executable($path) && is_writable($path)) {
                @chmod($path, 0755);
                clearstatcache(true, $path);
            }
            if (!is_executable($path)) {
                $result['error_code'] = 'qemu_execution_permission_denied';
                return $result;
            }
        }
        $env = array('PATH'=>'/usr/bin:/bin', 'HOME'=>'/tmp', 'LANG'=>'C', 'TMPDIR'=>sys_get_temp_dir());
        $result['host_syscall_probe'] = self::probe_host_capabilities($helper, $env);
        $version = self::spawn(array($launcher, '--version'), 8, $env);
        $result['version_probe'] = $version['exit_code'] === 0 && strpos($version['output'], 'QEMU emulator version') !== false ? 'passed' : 'failed';
        if ('passed' !== $result['version_probe']) {
            $result['error_code'] = 'qemu_version_failed';
            return $result;
        }
        // None-machine isolates QEMU startup from x86 vCPU/TCG setup.
        // TCG16 + 64MiB then isolates optional CPU/guest memory overhead
        // before reproducing the exact 128/896MiB production configuration.
        $stages = array(
            array('name'=>'machine_none_paused', 'type'=>'none', 'ram'=>'0', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'', 'tb'=>16),
            // QEMU's built-in trace backend, separate from normal acceptance.
            // -S pauses all guest CPUs, so these log only host startup paths.
            array('name'=>'machine_none_verbose_trace', 'type'=>'none', 'ram'=>'0', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'', 'tb'=>16, 'trace'=>true),
            // Isolate TCG module loading independently of creating any vCPU.
            array('name'=>'machine_none_explicit_tcg', 'type'=>'none', 'ram'=>'0', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'', 'tb'=>16, 'force_accel'=>true),
            // Contrast the original explicit TCG / qemu64 setup against the
            // upstream defaults without disk access or host networking.
            array('name'=>'microvm_64_default_accel', 'type'=>'microvm', 'ram'=>'64M', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'qemu64', 'tb'=>16, 'default_accel'=>true),
            array('name'=>'microvm_64_default_cpu', 'type'=>'microvm', 'ram'=>'64M', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'qemu64', 'tb'=>16, 'default_cpu'=>true),
            array('name'=>'microvm_64_tcg16_no_disk', 'type'=>'microvm', 'ram'=>'64M', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'qemu64', 'tb'=>16),
            array('name'=>'microvm_64_verbose_trace', 'type'=>'microvm', 'ram'=>'64M', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'qemu64', 'tb'=>16, 'trace'=>true),
            // QEMU 6.2 supports split-wx=on: test a W^X-safe TCG buffer
            // independently, never change the normal guest acceptance path.
            array('name'=>'microvm_64_tcg16_splitwx_no_disk', 'type'=>'microvm', 'ram'=>'64M', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'qemu64', 'tb'=>16, 'splitwx'=>true),
            array('name'=>'microvm_128_no_disk', 'type'=>'microvm', 'ram'=>'128M', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'max', 'tb'=>128),
            array('name'=>'microvm_896_no_disk', 'type'=>'microvm', 'ram'=>'896M', 'disk'=>'none', 'snapshot'=>false, 'cpu'=>'max', 'tb'=>128),
            array('name'=>'microvm_896_readonly_disk', 'type'=>'microvm', 'ram'=>'896M', 'disk'=>'readonly', 'snapshot'=>false, 'cpu'=>'max', 'tb'=>128),
            array('name'=>'microvm_896_snapshot_disk', 'type'=>'microvm', 'ram'=>'896M', 'disk'=>'writeback', 'snapshot'=>true, 'cpu'=>'max', 'tb'=>128),
        );
        foreach ($stages as $stage) {
            $args = array(
                $launcher, '-machine', $stage['type'] === 'none' ? 'none' : 'microvm',
                '-nodefaults', '-nic', 'none', '-display', 'none',
                '-monitor', 'none', '-S',
            );
            if ($stage['type'] === 'microvm') {
                if (empty($stage['default_accel'])) {
                    array_push($args, '-accel', 'tcg,thread=single,tb-size=' . $stage['tb'] .
                        (!empty($stage['splitwx']) ? ',split-wx=on' : ''));
                }
                if (empty($stage['default_cpu'])) {
                    array_push($args, '-cpu', $stage['cpu']);
                }
                array_push($args, '-smp', '1', '-m', $stage['ram'],
                    '-kernel', $kernel, '-initrd', $initrd,
                    '-append', 'console=ttyS0,115200 rdinit=/init loglevel=6 panic=5');
            } elseif (!empty($stage['force_accel'])) {
                array_push($args, '-accel', 'tcg,thread=single,tb-size=16');
            }
            if ($stage['snapshot']) {
                $args[] = '-snapshot';
            }
            if ($stage['disk'] !== 'none') {
                $drive = 'if=none,id=rootdisk,format=qcow2,cache=writeback,file=' . $disk;
                if ($stage['disk'] === 'readonly') {
                    $drive .= ',read-only=on';
                }
                array_push($args, '-drive', $drive, '-device', 'virtio-blk-device,drive=rootdisk');
            }
            // The upstream QEMU 6.2 trace "log" backend records enabled
            // tracepoints to stderr. Keep verbose probes independent from the
            // unchanged baseline and never expose its raw arguments/messages.
            $trace = !empty($stage['trace']);
            if ($trace) {
                // -trace enable=* on a paused runner floods the bounded
                // capture with high-frequency synchronization records and
                // loses the interesting early startup history. Focus on
                // initialization-related public tracepoint families.
                // Keep native trace logging on stderr only, never on disk.
                array_push($args, '-msg', 'timestamp=off');
                foreach (array(
                    'memory_region_*', 'flatview_*', 'address_space_*',
                    'object_*', 'qdev_*', 'machine_*', 'cpu_*',
                    'tcg_*', 'tb_*', 'rcu_*',
                ) as $pattern) {
                    array_push($args, '-trace', 'enable=' . $pattern);
                }
            }
            $probe_env = $trace ? array_merge($env, array('G_MESSAGES_DEBUG'=>'all')) : $env;
            $probe = self::spawn($args, 3, $probe_env);
            $result['stages'][] = array(
                'name'=>$stage['name'],
                'status'=>$probe['timed_out'] ? 'machine_started' : 'exited',
                'error_class'=>self::classify_runtime_output($probe['output']),
                'early_error_signature'=>self::classify_startup_error_signature($probe['output']),
                'error_indicators'=>self::classify_runtime_indicators($probe['output']),
                'assertion_context'=>self::classify_assertion_context($probe['output']),
                'exit_code'=>self::safe_exit_code($probe['exit_code']),
                'termination_signal'=>$probe['termination_signal'],
                'startup_log'=>self::classify_startup_trace($probe['output'], $probe['output_truncated']),
                'elapsed_ms'=>$probe['elapsed_ms'],
                'verbose_trace_requested'=>$trace,
            );
            // Keep every stage even after a failure: comparing the no-CPU
            // model against different virtual CPU/memory settings is the
            // entire purpose of this safe, bounded host diagnostic.
        }
        $last = end($result['stages']);
        $result['success'] = is_array($last) &&
            $last['name'] === 'microvm_896_snapshot_disk' &&
            $last['status'] === 'machine_started';
        $result['error_code'] = $result['success'] ? null : 'qemu_preflight_failed';
        return $result;
    }

    /**
     * Execute one static OS capability sample and parse an allowlisted
     * key=value vocabulary. The raw child output never leaves PHP.
     */
    private static function probe_host_capabilities(string $path, array $env): array {
        $probe = self::spawn(array($path), 6, $env);
        return self::parse_host_capabilities(
            $probe['output'], $probe['exit_code'] === 0, $probe['termination_signal']
        );
    }

    /** Parse only enumerated fixed statuses; never expose helper stdout/stderr. */
    private static function parse_host_capabilities(string $output, bool $available, ?string $signal): array {
        $result = array(
            'available'=>$available,
            'termination_signal'=>$signal,
        );
        $fields = array(
            'pthread'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'eventfd'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'epoll'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'timerfd'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'mmap16m'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'mmap_rx4k'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'mprotect_rx4k'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'mprotect_rwx4k'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'memfd_rx4k'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'membarrier'=>'ok|eagain|eperm|enomem|enosys|fd_limit|other',
            'membarrier_global'=>'supported|not_supported',
            'membarrier_private'=>'supported|not_supported',
            'seccomp'=>'disabled|strict|filtered|unknown',
            'nproc'=>'unlimited|under32|32to127|128to1023|1024plus|unknown',
        );
        foreach ($fields as $key=>$choices) {
            $pattern = '/^' . preg_quote($key, '/') . '=(' . $choices . ')\\r?$/m';
            $result[$key] = preg_match($pattern, $output, $m) ? $m[1] : 'unknown';
        }
        return $result;
    }

    /** Fixed safe indicators for errors not matched by a precise enum. */
    private static function classify_runtime_indicators(string $output): array {
        return array(
            'thread'=>1===preg_match('/(?:thread|pthread|clone3?)/i', $output),
            'glib'=>1===preg_match('/(?:GLib|GThread|GError|Bail out)/i', $output),
            'assertion'=>1===preg_match('/(?:assertion|assert failed|g_assert)/i', $output),
            'event_loop'=>1===preg_match('/(?:epoll|eventfd|timerfd|event_loop)/i', $output),
            'memory'=>1===preg_match('/(?:mmap|ENOMEM|out of memory|allocation)/i', $output),
            'seccomp'=>1===preg_match('/(?:seccomp|not permitted|permission denied)/i', $output),
            'tcg'=>1===preg_match('/(?:TCG|accel|vCPU)/i', $output),
            'membarrier'=>1===preg_match('/membarrier|smp_mb_global/i', $output),
            'rcu'=>1===preg_match('/rcu_init|rcu_/i', $output),
            'mutex_uninitialized'=>1===preg_match('/mutex->initialized|qemu_mutex_lock_impl/i', $output),
            'early_monitor'=>1===preg_match('/monitor_cur|monitor_init_globals/i', $output),
        );
    }

    /**
     * Classify early abort context without returning an untrusted message.
     * Only fixed identifiers are emitted; neither a source path, assertion
     * expression, token, site URL nor arbitrary stderr fragment is returned.
     */
    private static function classify_assertion_context(string $output): array {
        $domain = 'unknown';
        $domains = array(
            'glib_error'=>'/(?:GLib-GIO-ERROR|GLib-GObject-ERROR|GLib-ERROR)/i',
            'glib_critical'=>'/(?:GLib-GIO-CRITICAL|GLib-GObject-CRITICAL|GLib-CRITICAL)/i',
            'glib_warning'=>'/(?:GLib-GIO-WARNING|GLib-GObject-WARNING|GLib-WARNING)/i',
            'glib_bail_out'=>'/Bail out!/i',
            'qemu_assertion'=>'/(?:qemu-system-x86_64|qemu:).*?(?:assertion|assert failed|g_assert)/is',
        );
        foreach ($domains as $name=>$pattern) {
            if (1===preg_match($pattern, $output)) {
                $domain = $name;
                break;
            }
        }
        // These are public, literal source basenames from GLib/QEMU. The
        // original path and line number are never returned or persisted.
        $component = 'unknown';
        $sources = array(
            'qemu_thread'=>'/qemu-thread-posix\\.c/i',
            'qemu_membarrier'=>'/sys_membarrier\\.c/i',
            'qemu_rcu'=>'/(?:\\/|^)rcu\\.c(?:\\:|\\b)/i',
            'qemu_tcg'=>'/(?:tcg-region|tcg)\\.c/i',
            'qemu_oslib'=>'/oslib-posix\\.c/i',
            'qemu_main_loop'=>'/main-loop\\.c/i',
            'glib_thread'=>'/gthread-posix\\.c/i',
            'glib_main'=>'/gmain\\.c/i',
            'glib_messages'=>'/gmessages\\.c/i',
            'glib_memory'=>'/gmem\\.c/i',
            'glib_object'=>'/gobject\\.c/i',
        );
        foreach ($sources as $name=>$pattern) {
            if (1===preg_match($pattern, $output)) {
                $component = $name;
                break;
            }
        }
        // GLib's "Bail out!" format is used for QEMU g_assert failures,
        // not exclusively for defects inside GLib itself. Recognize only a
        // small set of public source-tree names from bounded error headers.
        // Never return the captured source pathname or assertion expression.
        $source_tree = 'unknown';
        $tree_pattern = '/(?:^|[\r\n])\s*(?:\*\*\s*)?(?:(?:GLib(?:-GIO|-GObject)?-)?(?:ERROR|CRITICAL))(?:\s*\*+)?\s*:\s*'
            . '[^\r\n:]{0,192}?(?:\/)?'
            . '(util|softmmu|system|hw|qom|io|block|accel|tcg|target|chardev|monitor|net|migration|crypto|qapi|glib|slirp)\//i';
        if (1===preg_match($tree_pattern, $output, $tree_match)) {
            $source_tree = strtolower($tree_match[1]);
        }
        // These literal categories distinguish an impossible-state abort
        // from an ordinary failed invariant without exposing its predicate.
        $assertion_kind = 'unknown';
        if (1===preg_match('/code should not be reached/i', $output)) {
            $assertion_kind = 'unreachable';
        } elseif (1===preg_match('/assertion failed|assert failed/i', $output)) {
            $assertion_kind = 'failed_invariant';
        } elseif (1===preg_match('/GLib-(?:ERROR|GIO-ERROR|GObject-ERROR)/i', $output)) {
            $assertion_kind = 'glib_fatal';
        }
        /*
         * An upstream QEMU 6.2 g_assert diagnostic contains a public
         * source-file header (for example ERROR:../accel/...). Return
         * only allowlisted source identities, never a path, line number
         * or original assertion expression.
         */
        $accel_file = 'unknown';
        $accel_files = array(
            'accel_common'=>'accel/accel-common\.c',
            'accel_softmmu'=>'accel/accel-softmmu\.c',
            'tcg_all'=>'accel/tcg/tcg-all\.c',
            'tcg_accel_ops'=>'accel/tcg/tcg-accel-ops\.c',
            'tcg_accel_ops_rr'=>'accel/tcg/tcg-accel-ops-rr\.c',
            'tcg_accel_ops_mttcg'=>'accel/tcg/tcg-accel-ops-mttcg\.c',
            'tcg_translate_all'=>'accel/tcg/translate-all\.c',
        );
        foreach ($accel_files as $name=>$file_pattern) {
            if (1===preg_match('~(?:^|[\r\n])[^\r\n]{0,32}\bERROR:[^\r\n:]{0,192}' .
                $file_pattern . ':[0-9]{1,7}:~i', $output)) {
                $accel_file = $name;
                break;
            }
        }
        // Only classify a small number of public, literal QEMU g_assert
        // predicates when the matching file identity is also recognized.
        $accel_invariant = 'unknown';
        if ('accel_softmmu' === $accel_file) {
            if (1===preg_match('/assertion failed:\s*\(?\s*ops\s*!=\s*NULL\s*\)?/i', $output)) {
                $accel_invariant = 'ops_class_missing';
            } elseif (1===preg_match('/assertion failed:\s*\(?\s*ac_name\s*!=\s*NULL\s*\)?/i', $output)) {
                $accel_invariant = 'accel_class_name_missing';
            }
        } elseif ('accel_common' === $accel_file &&
            1===preg_match('/assertion failed:\s*\(?\s*ac_name\s*!=\s*NULL\s*\)?/i', $output)) {
            $accel_invariant = 'accel_class_name_missing';
        } elseif ('tcg_accel_ops' === $accel_file &&
            1===preg_match('/assertion failed:\s*\(?\s*qemu_mutex_iothread_locked\(\)\s*\)?/i', $output)) {
            $accel_invariant = 'iothread_lock_missing';
        } elseif ('tcg_accel_ops_rr' === $accel_file &&
            1===preg_match('/assertion failed:\s*\(?\s*tcg_enabled\(\)\s*\)?/i', $output)) {
            $accel_invariant = 'tcg_state_missing';
        }
        if ('unknown' === $component && 'unknown' !== $accel_file) {
            $component = $accel_file;
        }
        return array('domain'=>$domain, 'source_component'=>$component,
            'source_tree'=>$source_tree, 'assertion_kind'=>$assertion_kind,
            'accel_file'=>$accel_file, 'accel_invariant'=>$accel_invariant);
    }

    /**
     * Bounded QEMU native trace transcript. The QEMU 6.2 log backend emits
     * "pid@seconds.microseconds:trace_event_name <untrusted arguments>".
     * Discard timestamps, arguments, pid, paths and arbitrary event names:
     * return only public, hardcoded event families in their observed order.
     * The last known trace family helps locate where QEMU stopped.
     */
    private static function classify_startup_trace(string $output, bool $truncated=false): array {
        $families = array(
            'memory'=>'/^(?:memory_region_|memory_global_|flatview_|address_space_|physmem_|ram_)/',
            'accel_tcg'=>'/^(?:tcg_|tb_|cpu_exec_|exec_tb_|translate_)/',
            'machine_cpu'=>'/^(?:machine_|qemu_init_|cpu_|qdev_|guest_cpu_)/',
            'thread_sync'=>'/^(?:thread_|qemu_mutex_|qemu_cond_|rcu_|membarrier_)/',
            'main_loop'=>'/^(?:main_loop_|aio_|event_notifier_|qemu_poll_)/',
            'block_io'=>'/^(?:bdrv_|block_|qcow2_)/',
            'device'=>'/^(?:virtio_|pci_|isa_|sysbus_)/',
            'qom'=>'/^(?:object_|type_|qom_)/',
            'network'=>'/^(?:net_|vhost_|socket_)/',
        );
        $events = array();
        $seen = 0;
        // QEMU may emit the tid@timestamp:event syntax from the docs,
        // or a plain event-name prefix when -msg timestamp=off is active.
        if (preg_match_all('/(?:^|[\r\n])\s*(?:[0-9]{1,12}@[0-9]{1,18}(?:\.[0-9]{1,9})?:)?([a-z][a-z0-9_]{2,63})\b/i',
            $output, $matches)) {
            foreach ($matches[1] as $name) {
                $group = 'other';
                foreach ($families as $label=>$pattern) {
                    if (1===preg_match($pattern, strtolower($name))) {
                        $group = $label;
                        break;
                    }
                }
                if ('other' === $group) {
                    continue;
                }
                ++$seen;
                // One category per distinct transition. Never return event
                // names, their parameters, guest strings, or numeric pointers.
                if (empty($events) || end($events) !== $group) {
                    $events[] = $group;
                    if (count($events) > 24) {
                        array_shift($events);
                    }
                }
                if ($seen >= 4096) {
                    break;
                }
            }
        }
        $markers = array();
        if ($seen > 0) {
            $markers[] = 'qemu_trace_events';
        }
        if (1===preg_match('/(?:GLib-(?:ERROR|CRITICAL)|Bail out!)/i', $output)) {
            $markers[] = 'glib_fatal_or_abort';
        }
        if (1===preg_match('/assertion failed|assert failed|code should not be reached/i', $output)) {
            $markers[] = 'assertion_reported';
        }
        return array(
            'source'=>'qemu_trace_log',
            'trace_records_captured'=>min($seen, 4096),
            'last_trace_family'=>empty($events) ? 'none' : end($events),
            'trace_family_transitions'=>$events,
            'observed_markers'=>$markers,
            'output_truncated'=>$truncated,
            'trace_option_error'=>1===preg_match('/(?:unknown trace event|trace backend|trace option.*invalid)/i', $output),
        );
    }


    /**
     * Classify one early QEMU diagnostic by literal, allowlisted vocabulary.
     * Never emit a source line, dynamic filename, path, argument, URL or the
     * underlying stderr; these may contain private installation locations.
     */
    private static function classify_startup_error_signature(string $output): array {
        $record = '';
        $count = 0;
        foreach (preg_split('/\\r?\\n/', $output) as $line) {
            if (preg_match('/(?:^|\\s)(?:qemu-system-x86_64:|qemu:|error:|failed:)/i', $line)) {
                $record = substr($line, 0, 512);
                ++$count;
            }
        }
        $component = 'unknown';
        $components = array(
            'bios_firmware'=>'/(?:could not load PC BIOS|can.t open BIOS image|bios-microvm\\.bin|qboot\\.rom|BIOS image not found)/i',
            'module_loader'=>'/(?:\\bmodules?\\b|shared object|undefined symbol|\\bdlopen\\b|dynamic library)/i',
            'accelerator'=>'/(?:\\btcg\\b|\\baccel(?:erator)?\\b|translation buffer)/i',
            'cpu'=>'/(?:\\bcpu\\b|vCPU|processor model)/i',
            'guest_memory'=>'/(?:guest memory|\\bram\\b|memory region|memory backend|address space|\\bmmap\\b)/i',
            'kernel'=>'/(?:\\bkernel\\b|\\binitrd\\b|initramfs|vmlinuz)/i',
            'device'=>'/(?:\\bdevice\\b|\\bqdev\\b|virtio|\\bsysbus\\b)/i',
            'disk'=>'/(?:\\bdisk\\b|qcow2|blockdev|\\bdrive\\b|image format|snapshot)/i',
            'machine'=>'/(?:\\bmicrovm\\b|machine type|machine init|\\bmachine\\b)/i',
            'host_thread'=>'/(?:\\bthread\\b|pthread|clone3?)/i',
            'stdio'=>'/(?:\\bstdio\\b|\\bserial\\b|character backend|chardev)/i',
        );
        foreach ($components as $key=>$pattern) {
            if ('' !== $record && 1 === preg_match($pattern, $record)) {
                $component = $key;
                break;
            }
        }
        $action = 'unknown';
        $actions = array(
            'failed'=>'/\\b(?:failed|failure|error)\\b/i',
            'could_not'=>'/\\bcould not\\b/i',
            'unable'=>'/\\bunable\\b/i',
            'cannot'=>'/\\b(?:cannot|can.t)\\b/i',
            'invalid'=>'/\\b(?:invalid|unrecognized|bad parameter)\\b/i',
            'unsupported'=>'/\\b(?:unsupported|not supported)\\b/i',
            'missing'=>'/\\b(?:missing|not found|no such file|not available)\\b/i',
            'denied'=>'/\\b(?:denied|not permitted|forbidden)\\b/i',
        );
        foreach ($actions as $key=>$pattern) {
            if ('' !== $record && 1 === preg_match($pattern, $record)) {
                $action = $key;
                break;
            }
        }
        $format = 'none';
        if ('' !== $record) {
            $format = 1===preg_match('/(?:qemu-system-x86_64:|qemu:)/i', $record)
                ? 'qemu_prefixed' : 'error_prefixed';
        } elseif ('' !== $output) {
            $format = 'other_output';
        }
        return array(
            'format'=>$format,
            'component'=>$component,
            'action'=>$action,
            'error_records'=>min(32, $count),
        );
    }

    /** Return a fixed enum, never raw QEMU stdout/stderr. */
    public static function classify_runtime_output(string $output): string {
        if (preg_match('/(?:qemu_thread_create|pthread_create|g_thread_new|clone3?|Resource temporarily unavailable)/i', $output)) {
            return 'host_thread_creation_unavailable';
        }
        if (preg_match('/(?:GLib-ERROR|GLib-CRITICAL|Bail out!|assertion.*failed|g_assert|qemu_mutex|qemu_cond)/i', $output)) {
            return 'glib_or_qemu_assertion';
        }
        if (preg_match('/(?:eventfd|timerfd|epoll_create|event_notifier_init)/i', $output)) {
            return 'host_event_loop_syscall_failure';
        }
        if (preg_match('/(?:Cannot allocate memory|Out of memory|failed to allocate|failed to reserve|mmap failed|ENOMEM)/i', $output)) {
            return 'address_space_or_memory';
        }
        if (preg_match('/(?:No space left on device|Disk quota exceeded)/i', $output)) {
            return 'temporary_storage_exhausted';
        }
        if (preg_match('/(?:Could not create temporary|Failed to create temporary|snapshot.*(?:failed|error))/i', $output)) {
            return 'snapshot_temporary_file_failure';
        }
        if (preg_match('/(?:Permission denied|Operation not permitted|seccomp)/i', $output)) {
            return 'host_permission_or_seccomp';
        }
        if (preg_match('/(?:requires.*kernel|kernel.*required|no kernel|missing kernel|no firmware|firmware.*missing)/i', $output)) {
            return 'microvm_kernel_required';
        }
        if (preg_match('/(?:Read-only file system|could not open disk|Could not open.*qcow2|Failed to get.*write lock)/i', $output)) {
            return 'disk_access_failure';
        }
        if (preg_match('/(?:unsupported|unrecognized option|invalid option|Invalid parameter)/i', $output)) {
            return 'qemu_option_unsupported';
        }
        if (preg_match('/(?:failed to load kernel|Could not load kernel|Error loading kernel)/i', $output)) {
            return 'kernel_load_failure';
        }
        if (preg_match('/(?:Segmentation fault|SIGSEGV)/i', $output)) {
            return 'qemu_sigsegv';
        }
        if (preg_match('/(?:Trace\/breakpoint trap|SIGTRAP)/i', $output)) {
            return 'qemu_sigtrap';
        }
        if (preg_match('/(?:qemu-system-x86_64:|qemu:|error:|failed:)/i', $output)) {
            return 'qemu_other_error';
        }
        return $output === '' ? 'no_output' : 'unclassified_output';
    }

    private static function safe_signal($signal): ?string {
        $known = array(4=>'sigill', 5=>'sigtrap', 6=>'sigabrt',
            9=>'sigkill', 11=>'sigsegv', 15=>'sigterm', 31=>'sigsys');
        return is_int($signal) && isset($known[$signal]) ? $known[$signal] : null;
    }

    private static function safe_exit_code($code): ?int {
        return is_int($code) && $code >= 0 && $code <= 255 ? $code : null;
    }

    /** Bucket /proc/self/limits without revealing raw process details. */
    private static function address_space_bucket(): string {
        $file = '/proc/self/limits';
        if (!is_readable($file)) {
            return 'unknown';
        }
        $limits = @file_get_contents($file, false, null, 0, 16384);
        if (!is_string($limits) || !preg_match('/^Max address space\s+(\S+)/m', $limits, $m)) {
            return 'unknown';
        }
        if ($m[1] === 'unlimited') {
            return 'unlimited';
        }
        if (!ctype_digit($m[1])) {
            return 'unknown';
        }
        $bytes = (float) $m[1];
        if ($bytes < 1073741824) {
            return 'under_1_gib';
        }
        if ($bytes < 2147483648) {
            return '1_to_2_gib';
        }
        if ($bytes < 4294967296) {
            return '2_to_4_gib';
        }
        return '4_gib_or_more';
    }

    /**
     * Run the virtual CPU for short, isolated Linux boot windows on the real
     * host. Unlike preflight() these launches are NOT paused with -S.
     *
     * No WordPress requests, guest networking, extra binaries, or Chromium
     * rebuilds. The guest has only the existing packaged kernel/initrd/disk.
     * Return fixed markers; never relay native console or guest contents.
     */
    public static function boot_isolation(): array {
        $base = QemuRuntimeStore::package_root();
        $paths = array(
            'launcher' => $base . 'qemu/run-qemu',
            'binary' => $base . 'qemu/bin/qemu-system-x86_64',
            'loader' => $base . 'qemu/lib/ld-linux-x86-64.so.2',
            'kernel' => $base . 'guest-vmlinuz',
            'initrd' => $base . 'guest-small.cpio.gz',
            'disk' => $base . 'guest-root.qcow2',
        );
        $result = array(
            'success' => false,
            'backend' => 'qemu-microvm-chromium159',
            'fixture_only' => true,
            'network_enabled' => false,
            'probe_type' => 'active_linux_boot_isolation',
            'acceleration' => 'software_tcg_no_kvm',
            'kvm_device' => is_writable('/dev/kvm') ? 'accessible' :
                (file_exists('/dev/kvm') ? 'present_restricted' : 'absent'),
            'cpu_quota' => self::cpu_quota_bucket(),
            'host_address_space_limit' => self::address_space_bucket(),
            'stages' => array(),
        );
        if (PHP_OS_FAMILY !== 'Linux' || !in_array(php_uname('m'), array('x86_64', 'amd64'), true)) {
            $result['error_code'] = 'qemu_platform_unsupported';
            return $result;
        }
        if (!function_exists('proc_open') || !function_exists('proc_get_status') ||
            !function_exists('proc_terminate')) {
            $result['error_code'] = 'qemu_process_functions_unavailable';
            return $result;
        }
        foreach ($paths as $path) {
            if (!is_file($path) || is_link($path)) {
                $result['error_code'] = 'qemu_package_missing';
                return $result;
            }
        }
        foreach (array('launcher', 'binary', 'loader') as $key) {
            $path = $paths[$key];
            if (!is_executable($path) && is_writable($path)) {
                @chmod($path, 0755);
                clearstatcache(true, $path);
            }
            if (!is_executable($path)) {
                $result['error_code'] = 'qemu_execution_permission_denied';
                return $result;
            }
        }
        // Three controlled windows: minimal kernel without disk; real disk
        // with production CPU; same disk with a simpler emulated CPU.
        // Each is killed after a fixed short interval: no browser workload
        // is required to establish the Linux/init milestones.
        $stages = array(
            array('name'=>'kernel_64m_nodisk_qemu64', 'memory'=>'64M',
                'cpu'=>'qemu64', 'disk'=>false, 'seconds'=>9),
            array('name'=>'disk_896m_cpu_max', 'memory'=>'896M',
                'cpu'=>'max', 'disk'=>true, 'seconds'=>19),
            array('name'=>'disk_896m_cpu_qemu64', 'memory'=>'896M',
                'cpu'=>'qemu64', 'disk'=>true, 'seconds'=>19),
        );
        $env = array('PATH'=>'/usr/bin:/bin', 'HOME'=>'/tmp',
            'LANG'=>'C', 'TMPDIR'=>sys_get_temp_dir());
        foreach ($stages as $stage) {
            $args = array(
                $paths['launcher'], '-machine', 'microvm',
                '-accel', 'tcg,thread=single,tb-size=128',
                '-cpu', $stage['cpu'], '-smp', '1', '-m', $stage['memory'],
                '-nodefaults', '-nic', 'none', '-display', 'none',
                '-serial', 'stdio', '-monitor', 'none', '-no-reboot',
            );
            if ($stage['disk']) {
                array_push($args, '-snapshot',
                    '-drive', 'if=none,id=rootdisk,format=qcow2,cache=writeback,file=' . $paths['disk'],
                    '-device', 'virtio-blk-device,drive=rootdisk');
            }
            array_push($args,
                '-kernel', $paths['kernel'], '-initrd', $paths['initrd'],
                '-append', 'console=ttyS0,115200 rdinit=/init loglevel=6 panic=5');
            $sample = self::spawn($args, $stage['seconds'], $env);
            $out = $sample['output'];
            $kernel = strpos($out, 'Linux version ') !== false;
            $early = strpos($out, 'GUEST_EARLY_INIT_STARTED') !== false;
            $mounted = strpos($out, 'GUEST_EXT4_ROOT_MOUNTED') !== false;
            $guest = strpos($out, 'GUEST_CHROME_BOOTED') !== false;
            $phase = $guest ? 'guest_init' : ($mounted ? 'root_mounted' :
                ($early ? 'early_init' : ($kernel ? 'kernel_console' : 'before_kernel_console')));
            $result['stages'][] = array(
                'name' => $stage['name'],
                'seconds_budget' => $stage['seconds'],
                'elapsed_ms' => $sample['elapsed_ms'],
                'timed_out' => $sample['timed_out'],
                'exit_code' => self::safe_exit_code($sample['exit_code']),
                'termination_signal' => $sample['termination_signal'],
                'phase' => $phase,
                'kernel_console' => $kernel,
                'early_init' => $early,
                'root_mounted' => $mounted,
                'guest_init' => $guest,
                'virtio_disk_not_found' => strpos($out, 'GUEST_VIRTIO_BLOCK_NOT_FOUND') !== false,
                'ext4_mount_failed' => strpos($out, 'GUEST_EXT4_MOUNT_FAILED') !== false,
                'switch_root_failed' => strpos($out, 'GUEST_SWITCH_ROOT_FAILED') !== false,
                'kernel_panic' => strpos($out, 'Kernel panic') !== false,
                'kernel_oom' => strpos($out, 'Out of memory: Killed process') !== false,
                'rcu_stall' => stripos($out, 'rcu_preempt detected stalls') !== false ||
                    stripos($out, 'rcu_sched detected stalls') !== false,
                'native_error_class' => self::classify_runtime_output($out),
                'output_truncated' => $sample['output_truncated'],
            );
        }
        // Success means the bounded experiment ran, NOT that Linux or
        // Chromium passed. Its detailed phase fields are the evidence.
        $result['success'] = true;
        $result['any_kernel_console'] = false;
        $result['any_early_init'] = false;
        $result['any_guest_init'] = false;
        foreach ($result['stages'] as $stage) {
            $result['any_kernel_console'] = $result['any_kernel_console'] || $stage['kernel_console'];
            $result['any_early_init'] = $result['any_early_init'] || $stage['early_init'];
            $result['any_guest_init'] = $result['any_guest_init'] || $stage['guest_init'];
        }
        $result['error_code'] = null;
        return $result;
    }

    /** Return a fixed, privacy-safe cgroup v2 CPU quota bucket. */
    private static function cpu_quota_bucket(): string {
        $file = '/sys/fs/cgroup/cpu.max';
        if (!is_readable($file)) {
            return 'unknown';
        }
        $raw = @file_get_contents($file, false, null, 0, 80);
        if (!is_string($raw) || !preg_match('/^(max|[0-9]+)\\s+([0-9]+)/', trim($raw), $match)) {
            return 'unknown';
        }
        if ($match[1] === 'max') {
            return 'unlimited';
        }
        $quota = (float) $match[1];
        $period = (float) $match[2];
        if ($period <= 0) {
            return 'unknown';
        }
        $cpus = $quota / $period;
        return $cpus < 0.5 ? 'below_half_cpu' :
            ($cpus < 1 ? 'half_to_one_cpu' :
            ($cpus < 2 ? 'one_to_two_cpus' : 'two_or_more_cpus'));
    }

    public static function run(): array {
        $base = QemuRuntimeStore::package_root();
        $paths = array(
            'launcher' => $base . 'qemu/run-qemu',
            'binary' => $base . 'qemu/bin/qemu-system-x86_64',
            'loader' => $base . 'qemu/lib/ld-linux-x86-64.so.2',
            'firmware' => $base . 'qemu/firmware/bios-microvm.bin',
            'manifest' => $base . 'qemu/manifest.json',
            'kernel' => $base . 'guest-vmlinuz',
            'initrd' => $base . 'guest-small.cpio.gz',
            'disk' => $base . 'guest-root.qcow2',
        );
        $result = array(
            'success' => false,
            'local_only' => true,
            'backend' => 'qemu-microvm-chromium159',
            'fixture_only' => true,
            'hostinger_test' => true,
            'browser_modified' => false,
            'network_enabled' => false,
            'version_probe' => 'not_run',
            'guest_probe' => 'not_run',
        );
        if (PHP_OS_FAMILY !== 'Linux' || !in_array(php_uname('m'), array('x86_64', 'amd64'), true)) {
            $result['error_code'] = 'qemu_platform_unsupported';
            return $result;
        }
        if (!function_exists('proc_open') || !function_exists('proc_get_status') || !function_exists('proc_terminate')) {
            $result['error_code'] = 'qemu_process_functions_unavailable';
            return $result;
        }
        foreach ($paths as $key => $path) {
            if (!is_file($path) || is_link($path)) {
                $result['error_code'] = 'qemu_package_missing_' . $key;
                return $result;
            }
        }
        // WordPress updates can drop executable permissions.
        foreach (array('launcher', 'binary', 'loader') as $key) {
            if (!is_executable($paths[$key]) && is_writable($paths[$key])) {
                @chmod($paths[$key], 0755);
            }
            if (!is_executable($paths[$key])) {
                $result['error_code'] = 'qemu_execution_permission_denied';
                return $result;
            }
        }
        if (filesize($paths['disk']) < 10485760 || filesize($paths['disk']) > 750000000) {
            $result['error_code'] = 'qemu_disk_size_invalid';
            return $result;
        }
        $env = array('PATH'=>'/usr/bin:/bin', 'HOME'=>'/tmp', 'LANG'=>'C', 'TMPDIR'=>sys_get_temp_dir());
        $version = self::spawn(array($paths['launcher'], '--version'), 12, $env);
        $result['version_probe'] = $version['exit_code'] === 0 && strpos($version['output'], 'QEMU emulator version') !== false ? 'passed' : 'failed';
        if ('passed' !== $result['version_probe']) {
            $result['error_code'] = $version['timed_out'] ? 'qemu_version_timeout' : 'qemu_version_failed';
            return $result;
        }
        $args = array(
            $paths['launcher'], '-machine', 'microvm', '-accel', 'tcg,thread=single,tb-size=128',
            '-cpu', 'max', '-smp', '1', '-m', '896M', '-nodefaults', '-nic', 'none',
            '-display', 'none', '-serial', 'stdio', '-monitor', 'none', '-no-reboot',
            '-snapshot',
            '-drive', 'if=none,id=rootdisk,format=qcow2,cache=writeback,file=' . $paths['disk'],
            '-device', 'virtio-blk-device,drive=rootdisk',
            '-kernel', $paths['kernel'], '-initrd', $paths['initrd'],
            '-append', 'console=ttyS0,115200 rdinit=/init loglevel=6 panic=5',
        );
        $guest = self::spawn($args, 110, $env);
        $out = $guest['output'];
        $result['guest_probe'] = 'failed';
        $result['guest_booted'] = strpos($out, 'GUEST_CHROME_BOOTED') !== false;
        $result['version_exit_zero'] = strpos($out, 'GUEST_CHROMIUM_VERSION_EXIT=0') !== false;
        $result['raster_exit_zero'] = strpos($out, 'GUEST_CHROMIUM_RASTER_EXIT=0') !== false;
        $result['png_valid'] = strpos($out, 'GUEST_CHROMIUM_VALID_PNG') !== false;
        $result['js_exit_zero'] = strpos($out, 'GUEST_CHROMIUM_JS_EXIT=0') !== false;
        $result['js_dom_updated'] = strpos($out, 'GUEST_CHROMIUM_JS_DOM_PASS') !== false;
        $result['guest_finished'] = strpos($out, 'GUEST_CHROMIUM_TESTS_DONE') !== false;
        $result['qemu_exit_zero'] = $guest['exit_code'] === 0;
        $result['qemu_host_error_class'] = self::classify_runtime_output($out);
        $result['qemu_early_error_signature'] = self::classify_startup_error_signature($out);
        $result['qemu_host_error_indicators'] = self::classify_runtime_indicators($out);
        $result['qemu_host_assertion_context'] = self::classify_assertion_context($out);
        $result['qemu_startup_log'] = self::classify_startup_trace($out, $guest['output_truncated']);
        $result['qemu_elapsed_ms'] = $guest['elapsed_ms'];
        $result['qemu_exit_code'] = self::safe_exit_code($guest['exit_code']);
        $result['qemu_termination_signal'] = $guest['termination_signal'];
        $result['kernel_boot_visible'] = strpos($out, 'Linux version ') !== false;
        $result['early_init_reached'] = strpos($out, 'GUEST_EARLY_INIT_STARTED') !== false;
        $result['ext4_root_mounted'] = strpos($out, 'GUEST_EXT4_ROOT_MOUNTED') !== false;
        $result['success'] = $result['guest_booted'] && $result['version_exit_zero'] &&
            $result['raster_exit_zero'] && $result['png_valid'] && $result['js_exit_zero'] &&
            $result['js_dom_updated'] && $result['guest_finished'] && $result['qemu_exit_zero'];
        $result['guest_probe'] = $result['success'] ? 'passed' : 'failed';
        if (!$result['success']) {
            $result['error_code'] = $guest['timed_out'] ? 'qemu_guest_timeout' : 'qemu_guest_acceptance_failed';
        }
        return $result;
    }

    private static function spawn(array $command, int $timeout, array $env): array {
        $descriptors = array(0=>array('pipe','r'), 1=>array('pipe','w'), 2=>array('pipe','w'));
        $pipes = array();
        $start = microtime(true);
        $process = @proc_open($command, $descriptors, $pipes, null, $env, array('bypass_shell'=>true));
        if (!is_resource($process)) {
            return array('exit_code'=>null, 'output'=>'', 'timed_out'=>false,
                'termination_signal'=>null, 'output_truncated'=>false, 'elapsed_ms'=>0);
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = '';
        $captured_bytes = 0;
        $deadline = microtime(true) + $timeout;
        $timed_out = false;
        $exit = null;
        $signal = null;
        while (true) {
            foreach (array(1,2) as $i) {
                $data = @stream_get_contents($pipes[$i]);
                if (is_string($data) && $data !== '') {
                    $captured_bytes = min(2147483647, $captured_bytes + strlen($data));
                    $output = substr($output . $data, -131072);
                }
            }
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exit = $status['exitcode'];
                $signal = !empty($status['signaled']) && isset($status['termsig']) ? (int)$status['termsig'] : null;
                break;
            }
            if (microtime(true) >= $deadline) {
                $timed_out = true;
                proc_terminate($process, 9);
                break;
            }
            usleep(100000);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        $close = proc_close($process);
        if ($exit === null || $exit < 0) {
            $exit = $close;
        }
        // Never expose QEMU console or stderr to MCP callers.
        return array('exit_code'=>$exit, 'output'=>$output, 'timed_out'=>$timed_out,
            'termination_signal'=>self::safe_signal($signal),
            'output_truncated'=>$captured_bytes > 131072,
            'elapsed_ms'=>min(120000, max(0, (int)round((microtime(true)-$start)*1000))));
    }
}
