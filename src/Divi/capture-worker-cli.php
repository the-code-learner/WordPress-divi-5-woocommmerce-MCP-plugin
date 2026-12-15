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
if ($argc !== 3 || !preg_match('/^[a-f0-9]{32}$/D', $argv[2])) { exit(64); }
$mcp_capture_wp_root = realpath($argv[1]);
if (!is_string($mcp_capture_wp_root) || !is_file($mcp_capture_wp_root . '/wp-load.php')) { exit(65); }
$mcp_capture_job_id = $argv[2];
$_SERVER['DOCUMENT_ROOT'] = $mcp_capture_wp_root;
require $mcp_capture_wp_root . '/wp-load.php';
if ( ! defined( 'ABSPATH' ) ) { exit(66); }
if (realpath((string)ABSPATH) !== $mcp_capture_wp_root ||
    !defined('DIVI5_WC_MCP_DIR') || realpath((string)DIVI5_WC_MCP_DIR) !== dirname(__DIR__, 2) ||
    !function_exists('is_multisite') || is_multisite() ||
    !class_exists(\CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotJobs::class)) { exit(66); }
\CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotJobs::run($mcp_capture_job_id, true);
