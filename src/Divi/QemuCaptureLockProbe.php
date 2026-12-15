<?php
// phpcs:disable -- Linux-only internal diagnostics; no caller-selected path or PID.
/**
 * Bounded, read-only inspection of references to the exact private capture
 * lock. Process visibility can be restricted by hosting; never infer that
 * an unseen process has exited. No PID, command line or path is returned.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class QemuCaptureLockProbe {
    public static function inspect(string $lock, string $runtime): array {
        $out = array('visibility'=>'unavailable','php_reference_count'=>0,
            'qemu_capture_reference_count'=>0,'other_reference_count'=>0,
            'confirmed_flock_count'=>0);
        if (is_link($lock) || !is_file($lock)) { return $out; }
        $target = @stat($lock);
        $proc = @opendir('/proc');
        if (!is_array($target) || !$proc) { if ($proc) { closedir($proc); } return $out; }
        $out['visibility'] = 'observed';
        $deadline = microtime(true) + 0.25;
        $seen = 0;
        $fds = 0;
        try {
            while (($pid = readdir($proc)) !== false) {
                if (microtime(true) >= $deadline || ++$seen > 4096 || $fds >= 8192) {
                    $out['visibility'] = 'partial';
                    break;
                }
                if (!ctype_digit($pid)) { continue; }
                $dir = '/proc/' . $pid;
                $owner = @stat($dir);
                if (!is_array($owner) || $owner['uid'] !== $target['uid']) { continue; }
                $handle = @opendir($dir . '/fd');
                if (!$handle) { $out['visibility'] = 'partial'; continue; }
                $reference = false;
                $confirmed = false;
                try {
                    while (($fd = readdir($handle)) !== false) {
                        if (microtime(true) >= $deadline || ++$fds > 8192) {
                            $out['visibility'] = 'partial';
                            break;
                        }
                        if (!ctype_digit($fd)) { continue; }
                        $path = $dir . '/fd/' . $fd;
                        clearstatcache(true,$path);
                        $st = @stat($path);
                        if (!is_array($st) || $st['dev'] !== $target['dev'] || $st['ino'] !== $target['ino']) {
                            continue;
                        }
                        $reference = true;
                        $info = @file_get_contents($dir . '/fdinfo/' . $fd,false,null,0,4096);
                        if (is_string($info) && preg_match('/^lock:\s+\d+:\s+FLOCK\s+ADVISORY\s+WRITE\s+/m',$info)) {
                            $confirmed = true;
                        }
                    }
                } finally { closedir($handle); }
                if (!$reference) { continue; }
                $exe = @readlink($dir . '/exe');
                $kind = self::kind($dir,is_string($exe)?$exe:'',$runtime);
                ++$out[$kind . '_reference_count'];
                if ($confirmed) { ++$out['confirmed_flock_count']; }
            }
        } finally { closedir($proc); }
        return $out;
    }

    private static function kind(string $dir, string $exe, string $runtime): string {
        $root = rtrim($runtime,'/');
        if ($root !== '' && in_array($exe,array($root . '/qemu/bin/qemu-system-x86_64',
            $root . '/qemu/lib/ld-linux-x86-64.so.2'),true)) {
            // Read only a matching, fixed runtime executable with a matching
            // lock reference. Never expose the command line or socket path.
            $raw = @file_get_contents($dir . '/cmdline',false,null,0,8192);
            if (is_string($raw)) {
                $args = explode("\0",$raw);
                $drive = 'if=none,id=rootdisk,format=qcow2,cache=writeback,file=' . $root . '/guest-root.qcow2';
                if (in_array($drive,$args,true) && in_array('-snapshot',$args,true)
                    && in_array($root . '/guest-vmlinuz',$args,true)) {
                    foreach ($args as $arg) {
                        if (strpos($arg,' mcp_capture=1 ') !== false) { return 'qemu_capture'; }
                    }
                }
            }
        }
        if (preg_match('/^(?:php(?:-fpm)?(?:[0-9.]+)?|lsphp(?:[0-9.]+)?)$/D',basename($exe))) {
            return 'php';
        }
        return 'other';
    }
}
