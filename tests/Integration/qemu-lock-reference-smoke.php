<?php
/** Linux /proc evidence smoke on a disposable lock; never touches a real job. */
declare(strict_types=1);
require_once dirname(__DIR__,2) . '/src/Divi/QemuCaptureLockProbe.php';
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuCaptureLockProbe;
$path = tempnam(sys_get_temp_dir(),'mcp-lock-probe-');
$f = fopen($path,'c+b');
try {
    if (!flock($f,LOCK_EX|LOCK_NB)) { throw new RuntimeException('fixture lock'); }
    $result = QemuCaptureLockProbe::inspect($path,'/nonexistent-pinned-runtime');
    if ($result['php_reference_count'] < 1 || $result['confirmed_flock_count'] < 1
        || $result['qemu_capture_reference_count'] !== 0) {
        throw new RuntimeException('exact PHP lock reference not found: '.json_encode($result));
    }
    // A reference without a lock must not be reported as a confirmed FLOCK.
    flock($f,LOCK_UN);
    $result = QemuCaptureLockProbe::inspect($path,'/nonexistent-pinned-runtime');
    if ($result['php_reference_count'] < 1 || $result['confirmed_flock_count'] !== 0) {
        throw new RuntimeException('unlocked reference incorrectly confirmed');
    }
    echo "QEMU_LOCK_REFERENCE_READ_ONLY_PASS\n";
} finally {
    fclose($f);
    unlink($path);
}
