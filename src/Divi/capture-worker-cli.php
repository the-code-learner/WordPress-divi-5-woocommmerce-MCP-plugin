<?php
/**
 * Fixed CLI-only entry for an already authorized, signed pending capture.
 * No HTTP route, no caller-selected program or WordPress user.
 *
 * @package Divi5WooCommerceMCP
 */
// phpcs:disable -- CLI-only entry; arguments are server-derived by dispatch_local.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 4 || !preg_match('/^[a-f0-9]{32}$/D', $argv[2])) { exit(64); }
$mcp_capture_wp_root = realpath($argv[1]);
if (!is_string($mcp_capture_wp_root) || !is_file($mcp_capture_wp_root . '/wp-load.php')) { exit(65); }
$mcp_capture_job_id = $argv[2];
$mcp_capture_evidence = $argv[3];
$mcp_capture_parent = dirname($mcp_capture_evidence);
if (realpath($mcp_capture_evidence) !== $mcp_capture_evidence ||
    basename($mcp_capture_evidence) !== 'local-' . $mcp_capture_job_id ||
    !preg_match('/^capture-jobs-[a-f0-9]{64}$/D',basename($mcp_capture_parent)) ||
    dirname($mcp_capture_parent) !== dirname($mcp_capture_wp_root) . '/.divi5-mcp-runtime' ||
    !is_dir($mcp_capture_evidence) || is_link($mcp_capture_evidence) ||
    (@fileperms($mcp_capture_evidence)&0077)!==0) { exit(65); }
function mcp_capture_cli_marker(string $dir,string $marker): void {
    if (!in_array($marker,array('php_entered','wp_loaded','worker_returned'),true)) { return; }
    $f=@fopen($dir.'/'.$marker,'xb');
    if ($f) { @fwrite($f,'1'); fclose($f); }
}
mcp_capture_cli_marker($mcp_capture_evidence,'php_entered');
$_SERVER['DOCUMENT_ROOT'] = $mcp_capture_wp_root;
if (getenv('MCP_CAPTURE_REQUEST_HTTPS') === '1') { $_SERVER['HTTPS']='on'; }
$mcp_host=getenv('MCP_CAPTURE_HOME_HOST');
$mcp_port=getenv('MCP_CAPTURE_HOME_PORT');
$mcp_authority=getenv('MCP_CAPTURE_HOME_AUTHORITY');
if (is_string($mcp_host) && strlen($mcp_host)<=253 &&
    preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.-]*$/D',$mcp_host) &&
    is_string($mcp_port) && preg_match('/^[1-9][0-9]{0,4}$/D',$mcp_port) &&
    (int)$mcp_port<=65535 &&
    ($mcp_authority===$mcp_host || $mcp_authority===$mcp_host.':'.$mcp_port)) {
    $_SERVER['HTTP_HOST']=$mcp_authority;
    $_SERVER['SERVER_NAME']=$mcp_host;
    $_SERVER['SERVER_PORT']=$mcp_port;
}
require $mcp_capture_wp_root . '/wp-load.php';
if ( ! defined( 'ABSPATH' ) ) { exit(66); }
if (realpath((string)ABSPATH) !== $mcp_capture_wp_root ||
    !defined('DIVI5_WC_MCP_DIR') || realpath((string)DIVI5_WC_MCP_DIR) !== dirname(__DIR__, 2) ||
    !function_exists('is_multisite') || is_multisite() ||
    !class_exists(\CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotJobs::class)) { exit(66); }
mcp_capture_cli_marker($mcp_capture_evidence,'wp_loaded');
// Evidence path is already canonical and constrained to this WP root.
// Diagnose context mismatch; never override the signed site identity.
if (!hash_equals(substr(basename($mcp_capture_parent),strlen('capture-jobs-')),
    hash('sha256',home_url('/').':'.get_current_blog_id()))) {
    mcp_capture_cli_marker($mcp_capture_evidence,'worker_returned');
    exit(79);
}
$mcp_capture_result = \CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotJobs::run($mcp_capture_job_id, true);
mcp_capture_cli_marker($mcp_capture_evidence,'worker_returned');
exit($mcp_capture_result);
