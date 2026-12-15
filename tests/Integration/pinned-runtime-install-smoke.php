<?php
/**
 * Test the real production bounded installer against the exact published
 * runtime, with only WordPress option/cron functions stubbed in a disposable
 * CLI environment. No network, no real site, no changes to the archive.
 */
declare(strict_types=1);

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeAutoInstaller as Installer;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore as Store;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeSidecarArchive as Archive;

require_once dirname(__DIR__,2) . '/src/Divi/QemuRuntimeAutoInstaller.php';

function wp_salt(string $scheme): string { return str_repeat('ci-runtime-only-secret', 4); }
function get_option(string $name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function update_option(string $name, $value, $autoload = null): bool { $GLOBALS['options'][$name] = $value; return true; }
function wp_next_scheduled(string $hook) { return false; }
function wp_schedule_single_event(int $timestamp, string $hook, array $args = array()): bool { return true; }
function wp_safe_remote_get(...$args) { throw new RuntimeException('unexpected network in pinned archive test'); }

if ($argc !== 3 || !is_file($argv[1]) || is_link($argv[1]) || file_exists($argv[2])) {
    throw new RuntimeException('usage: pinned-runtime-install-smoke.php ARCHIVE NEW_SCRATCH_DIRECTORY');
}
$archive = realpath($argv[1]);
$inventory = Archive::inspect_pinned($archive);
if (empty($inventory['success']) || count($inventory['runtime_files']) !== 61) {
    throw new RuntimeException('invalid pinned runtime');
}
mkdir($argv[2], 0700, true);
$scratch = realpath($argv[2]);
mkdir($scratch . '/wordpress', 0700);
define('ABSPATH', $scratch . '/wordpress/');
$root = Store::private_bundle_root(ABSPATH);
$base = dirname(dirname($root));
mkdir($base, 0700);
if (!copy($archive, $base . '/chromium159-runtime-v1.zip')) {
    throw new RuntimeException('cannot stage disposable runtime archive');
}
$GLOBALS['options'] = array();
$start = microtime(true);
$last = 0;
$batch = 0;
$ready = false;
for ($tick = 1; $tick <= 150; ++$tick) {
    clearstatcache();
    Installer::tick();
    $state = get_option('divi5_wc_mcp_runtime_install_state', array());
    $count = (int) ($state['files_installed'] ?? 0);
    $phase = $state['phase'] ?? '';
    if ($phase === 'retry_pending' || $count < $last || $count > 61) {
        throw new RuntimeException('installer failed: ' . ($state['error_code'] ?? 'invalid progress'));
    }
    $batch = max($batch, $count - $last);
    $last = $count;
    if ($phase === 'ready') {
        $ready = true;
        break;
    }
}
if (!$ready || $last !== 61 || $batch <= 1 || $batch > 8) {
    throw new RuntimeException('bounded multi-member installation did not complete');
}
$status = Installer::status();
if (Store::source() !== 'persistent_verified' || !$status['installed_verified']
    || $status['files_installed'] !== 61 || file_exists($base . '/chromium159-runtime-v1.zip')) {
    throw new RuntimeException('verified runtime activation failed');
}
// Simulate old beta.143 status followed by the normal ready re-verification.
update_option('divi5_wc_mcp_runtime_install_state', array('phase'=>'ready','files_installed'=>11));
Installer::tick();
$status = Installer::status();
if ($status['files_installed'] !== 61 || !$status['installed_verified'] || $status['phase'] !== 'ready'
    || $status['last_progress_at'] < 1) {
    throw new RuntimeException('ready status regression');
}
if (hash_file('sha256', $archive) !== Store::pinned_archive_sha256()) {
    throw new RuntimeException('original archive changed');
}
printf("REAL_PINNED_RUNTIME_INSTALL_PASS files=%d ticks=%d max_completed_per_tick=%d elapsed_ms=%d\n",
    $status['files_installed'], $tick, $batch, (int) ((microtime(true)-$start)*1000));
