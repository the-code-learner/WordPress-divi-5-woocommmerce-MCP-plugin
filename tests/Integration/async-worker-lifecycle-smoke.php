<?php
/**
 * Two-process, inert detached-worker regression fixture (no WordPress site).
 * Only fixed local /bin/sleep, a private random marker and ephemeral stubs.
 */
declare(strict_types=1);

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuAsyncWorkerPreflight;

$state = getenv('MCP_ASYNC_TEST_STATE');
if (!is_string($state) || !is_dir($state) || is_link($state)) {
    fwrite(STDERR, "invalid state root\n");
    exit(2);
}

function test_transient_path(string $key): string {
    $base = getenv('MCP_ASYNC_TEST_STATE');
    return $base . DIRECTORY_SEPARATOR . hash('sha256', $key);
}

function current_user_can(string $capability): bool {
    return $capability === 'manage_options';
}

function get_current_user_id(): int {
    return 17;
}

function get_transient(string $key) {
    $path = test_transient_path($key);
    if (!is_file($path)) {
        return false;
    }
    $raw = @file_get_contents($path);
    return is_string($raw) ? json_decode($raw, true) : false;
}

function set_transient(string $key, $value, int $ttl): bool {
    return file_put_contents(test_transient_path($key), json_encode($value), LOCK_EX) !== false;
}

function delete_transient(string $key): bool {
    return !is_file(test_transient_path($key)) || unlink(test_transient_path($key));
}

require_once dirname(__DIR__, 2) . '/src/Divi/QemuAsyncWorkerPreflight.php';

$op = $argv[1] ?? '';
if ($op === 'start') {
    $r = QemuAsyncWorkerPreflight::start();
    if (empty($r['success']) || $r['state'] !== 'pending' ||
        !preg_match('/^[a-f0-9]{32}$/D', $r['job_id'] ?? '') || !empty($r['screenshot_created'])) {
        fwrite(STDERR, "ASYNC_START_FAILED\n");
        exit(1);
    }
    echo $r['job_id'] . "\n";
    exit(0);
}
if ($op === 'status') {
    $r = QemuAsyncWorkerPreflight::status($argv[2] ?? '');
    if ($r['state'] === 'completed' && !empty($r['success'])) {
        echo "completed\n";
        exit(0);
    }
    if ($r['state'] === 'pending' && !empty($r['success'])) {
        echo "pending\n";
        exit(0);
    }
    fwrite(STDERR, "ASYNC_STATUS_FAILED\n");
    exit(1);
}
fwrite(STDERR, "invalid fixture operation\n");
exit(2);
