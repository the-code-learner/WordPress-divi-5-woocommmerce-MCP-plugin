/**
 * Cloudflare Worker: privacy-limited MCP Bridge telemetry event ingest.
 *
 * Separate from the existing /v1/heartbeat and /v1/error service.
 * Requires one D1 binding named DB. Does not log, reflect or persist
 * installation IDs, request contents, IPs, user agents, URLs or tokens.
 */

const EVENTS = new Set([
  "plugin_first_seen", "plugin_updated", "plugin_activated",
  "plugin_deactivated", "component_changed", "operation_failed",
  "operation_succeeded", "plugin_crash", "telemetry_test", "capture_diagnostic", "runtime_diagnostic"
]);
const COMPONENTS = new Set(["wordpress", "divi", "woocommerce"]);
const OPERATIONS = new Set([
  "divi", "woocommerce", "wordpress", "filesystem", "plugin_update", "read", "other"
]);
const FAILURE_CATEGORIES = new Set([
  "authorization", "validation", "conflict", "not_found", "updater",
  "runtime", "php_fatal"
]);
const FIELDS = new Set([
  "event_id", "event_type", "install_id", "plugin_version", "wp_version",
  "php_version", "divi_detected", "woocommerce_detected", "from_version",
  "to_version", "component", "operation", "failure_category", "count", "diagnostic"
]);
const MAX_BODY_BYTES = 4096;
const MAX_REQUESTS_PER_DAY = 120;
const MAX_GLOBAL_REQUESTS_PER_DAY = 20000;

function response(status, error = "") {
  const body = error ? { accepted: false, error } : { accepted: true };
  return new Response(JSON.stringify(body), {
    status,
    headers: {
      "Content-Type": "application/json; charset=utf-8",
      "Cache-Control": "no-store",
      "X-Content-Type-Options": "nosniff"
    }
  });
}

function version(value) {
  return typeof value === "string" &&
    value.length > 0 && value.length <= 48 &&
    /^[0-9][A-Za-z0-9.+_-]{0,47}$/.test(value);
}

const DIAGNOSTIC_ENUMS = {
  "source": [
    "internal",
    "external"
  ],
  "preset": [
    "custom",
    "mobile_screen",
    "laptop_screen",
    "mobile_full_page",
    "laptop_full_page"
  ],
  "outcome": [
    "completed",
    "failed"
  ],
  "error": [
    "none",
    "other",
    "forbidden",
    "capture_worker_failed",
    "capture_worker_fatal",
    "capture_worker_stalled",
    "capture_schedule_failed",
    "capture_result_invalid",
    "capture_result_write_failed",
    "qemu_capture_overlay_invalid",
    "qemu_capture_unavailable",
    "qemu_capture_anchor_not_found",
    "qemu_capture_anchor_unavailable",
    "qemu_capture_unsupported",
    "qemu_capture_origin_invalid",
    "qemu_capture_relay_failed",
    "qemu_capture_process_failed",
    "qemu_capture_early_boot_stalled",
    "qemu_capture_document_not_ready",
    "qemu_capture_timeout",
    "qemu_capture_guest_failed",
    "qemu_capture_png_invalid",
    "qemu_capture_document_unavailable"
  ],
  "mem": [
    "unknown",
    "lt16m",
    "16to64m",
    "64to256m",
    "ge256m"
  ],
  "shm": [
    "unknown",
    "lt16m",
    "16to64m",
    "64to256m",
    "ge256m"
  ],
  "path": [
    "unknown",
    "beginframe",
    "surface",
    "view",
    "screencast"
  ]
};
const DIAGNOSTIC_CAPS = {
  "js": 1,
  "elapsed_ms": 300000,
  "width": 4096,
  "height": 30000,
  "png_bytes": 26214400,
  "requests": 129,
  "blocked": 129,
  "upstream_failures": 129,
  "bytes_served": 25165824,
  "root_http": 599,
  "root_fetch_ms": 135000,
  "request_first_ms": 135000,
  "request_last_ms": 135000,
  "serial_frames_sent": 129,
  "serial_pending_bytes": 2105348,
  "boot_kernel_console": 1,
  "boot_early_init": 1,
  "boot_root_mounted": 1,
  "boot_init_entered": 1,
  "boot_proc_ok": 1,
  "boot_sys_ok": 1,
  "boot_dev_ok": 1,
  "boot_retry": 1,
  "guest_boot": 1,
  "browser_started": 1,
  "overlay_applied": 1,
  "guest_shm_64m": 1,
  "png_begin": 1,
  "png_end": 1,
  "page_commit": 1,
  "page_dom": 1,
  "page_load": 1,
  "page_paint": 1,
  "page_contentful_paint": 1,
  "net_ack": 1,
  "net_requests": 4096,
  "net_other_origin": 4096,
  "net_finished": 4096,
  "net_failed": 4096,
  "net_http_error": 4096,
  "net_script_failed": 4096,
  "net_image_failed": 4096,
  "net_font_failed": 4096,
  "net_media_failed": 4096,
  "net_xhr_failed": 4096,
  "net_canceled": 4096,
  "up_redirect": 128,
  "up_http_403": 128,
  "up_http_404": 128,
  "up_http_429": 128,
  "up_http_5xx": 128,
  "up_http_other": 128,
  "up_dns": 128,
  "up_private": 128,
  "up_timeout": 128,
  "up_tls": 128,
  "up_size": 128,
  "up_transport": 128,
  "up_cross_origin": 128,
  "up_first_http": 599,
  "up_last_http": 599,
  "up_first_index": 128,
  "up_last_index": 128,
  "host_elapsed_ms": 300000
};
function captureDiagnostic(raw) {
  if (!raw || typeof raw !== "object" || Array.isArray(raw) ||
      !["version","source","preset","outcome","error","js","elapsed_ms"].every(k => Object.hasOwn(raw,k)) ||
      typeof raw.version !== "string" ||
      !/^\d{1,4}\.\d{1,4}\.\d{1,4}(?:-beta\.\d{1,6})?$/.test(raw.version)) return null;
  const clean = { version: raw.version };
  for (const [k, values] of Object.entries(DIAGNOSTIC_ENUMS)) {
    if (!Object.hasOwn(raw,k)) continue;
    if (!values.includes(raw[k])) return null;
    clean[k] = raw[k];
  }
  for (const [k, max] of Object.entries(DIAGNOSTIC_CAPS)) {
    if (!Object.hasOwn(raw,k)) continue;
    if (!Number.isInteger(raw[k]) || raw[k] < 0 || raw[k] > max) return null;
    clean[k] = raw[k];
  }
  if (Object.keys(raw).length !== Object.keys(clean).length ||
      (clean.outcome === "completed") !== (clean.error === "none")) return null;
  return clean;
}

const RUNTIME_PHASES = ["reinstalling","downloading","verifying","extracting","ready","retry_pending"];
const RUNTIME_ERRORS = ["none","other","private_root_unavailable","private_storage_unavailable","unsafe_storage_path","lock_unavailable","installer_exception","site_secret_unavailable","existing_bundle_quarantine_failed","unsafe_staging_path","staging_not_writable","insufficient_disk_space","partial_download_invalid","archive_activation_failed","chunk_cleanup_failed","server_range_unsupported","range_transfer_failed","download_storage_failed","download_append_failed","staged_file_tampered","runtime_directory_failed","runtime_file_install_failed","runtime_permissions_failed","runtime_hash_failed","runtime_manifest_failed","runtime_commit_verification_failed","official_archive_failure","runtime_extraction_failure"];
function runtimeDiagnostic(d) {
  if (!d || typeof d !== "object" || Array.isArray(d) || Object.keys(d).length !== 6 ||
      !["version","phase","error","downloaded_bytes","files_installed","verified"].every(k=>Object.hasOwn(d,k)) ||
      typeof d.version !== "string" || !/^\d{1,4}\.\d{1,4}\.\d{1,4}(?:-beta\.\d{1,6})?$/.test(d.version) ||
      !RUNTIME_PHASES.includes(d.phase) || !RUNTIME_ERRORS.includes(d.error) ||
      !Number.isInteger(d.downloaded_bytes) || d.downloaded_bytes<0 || d.downloaded_bytes>175172105 ||
      !Number.isInteger(d.files_installed) || d.files_installed<0 || d.files_installed>256 ||
      ![0,1].includes(d.verified) || (d.phase==="ready")!==(d.verified===1) ||
      (d.phase==="retry_pending")===(d.error==="none")) return null;
  return {version:d.version,phase:d.phase,error:d.error,downloaded_bytes:d.downloaded_bytes,files_installed:d.files_installed,verified:d.verified};
}

function validate(data) {
  if (data === null || typeof data !== "object" || Array.isArray(data)) {
    return null;
  }
  if (Object.keys(data).some(key => !FIELDS.has(key))) {
    return null;
  }
  if (typeof data.event_id !== "string" ||
      !/^[a-f0-9]{32}$/.test(data.event_id) ||
      typeof data.install_id !== "string" ||
      !/^[a-f0-9]{32}$/.test(data.install_id) ||
      !EVENTS.has(data.event_type)) {
    return null;
  }
  if (![data.plugin_version, data.wp_version, data.php_version].every(version) ||
      typeof data.divi_detected !== "boolean" ||
      typeof data.woocommerce_detected !== "boolean" ||
      !Number.isInteger(data.count) || data.count < 1 || data.count > 500) {
    return null;
  }
  for (const key of ["from_version", "to_version"]) {
    if (data[key] !== undefined && !version(data[key])) return null;
  }
  if (data.component !== undefined && !COMPONENTS.has(data.component)) return null;
  if (data.operation !== undefined && !OPERATIONS.has(data.operation)) return null;
  if (data.failure_category !== undefined &&
      !FAILURE_CATEGORIES.has(data.failure_category)) return null;

  if (data.event_type === "plugin_updated" &&
      (!data.from_version || !data.to_version ||
       data.from_version === data.to_version)) return null;
  if (data.event_type === "component_changed" &&
      (!data.component || !data.to_version)) return null;
  if (["operation_failed", "operation_succeeded"].includes(data.event_type) &&
      !data.operation) return null;
  if (data.event_type === "operation_failed" && !data.failure_category) return null;

  const diagnosticType = ["capture_diagnostic","runtime_diagnostic"].includes(data.event_type);
  const diagnostic = data.event_type === "capture_diagnostic" ? captureDiagnostic(data.diagnostic) :
    (data.event_type === "runtime_diagnostic" ? runtimeDiagnostic(data.diagnostic) : null);
  if (diagnosticType ? !diagnostic : Object.hasOwn(data,"diagnostic")) return null;

  return {
    diagnostic,
    id: data.event_id,
    installId: data.install_id,
    type: data.event_type,
    pluginVersion: data.plugin_version,
    wpVersion: data.wp_version,
    phpVersion: data.php_version,
    diviDetected: data.divi_detected ? 1 : 0,
    woocommerceDetected: data.woocommerce_detected ? 1 : 0,
    component: data.component ?? null,
    fromVersion: data.from_version ?? null,
    toVersion: data.to_version ?? null,
    operation: data.operation ?? null,
    failureCategory: data.failure_category ?? null,
    eventCount: data.count
  };
}

async function hashInstallId(installId) {
  const bytes = new TextEncoder().encode(installId);
  const digest = new Uint8Array(await crypto.subtle.digest("SHA-256", bytes));
  return [...digest].map(n => n.toString(16).padStart(2, "0")).join("");
}

export async function ingest(request, env) {
  if (request.method !== "POST") {
    return response(405, "method_not_allowed");
  }
  const url = new URL(request.url);
  if (url.pathname !== "/v1/event") {
    return response(404, "not_found");
  }
  if (!env || !env.DB || typeof env.DB.prepare !== "function") {
    return response(503, "database_unavailable");
  }

  const mediaType = (request.headers.get("content-type") || "").split(";")[0].trim().toLowerCase();
  if (mediaType !== "application/json") {
    return response(415, "content_type");
  }
  const declaredLength = Number(request.headers.get("content-length") || "0");
  if (declaredLength > MAX_BODY_BYTES) {
    return response(413, "payload_too_large");
  }

  let raw;
  try {
    // Limit memory even if the caller omits Content-Length or streams
    // unbounded data. Never concatenate more than 2048 bytes.
    const reader = request.body?.getReader();
    if (!reader) return response(400, "invalid_body");
    const parts = [];
    let length = 0;
    for (;;) {
      const item = await reader.read();
      if (item.done) break;
      length += item.value.byteLength;
      if (length > MAX_BODY_BYTES) {
        await reader.cancel();
        return response(413, "payload_too_large");
      }
      parts.push(item.value);
    }
    const bounded = new Uint8Array(length);
    let offset = 0;
    for (const part of parts) {
      bounded.set(part, offset);
      offset += part.byteLength;
    }
    raw = new TextDecoder("utf-8", { fatal: true }).decode(bounded);
  } catch {
    return response(400, "invalid_body");
  }

  let data;
  try {
    data = validate(JSON.parse(raw));
  } catch {
    return response(400, "invalid_json");
  }
  if (!data) {
    return response(400, "invalid_event");
  }

  try {
    // Random installation IDs are never stored un-hashed in D1.
    const installHash = await hashInstallId(data.installId);
    // Event ID primary key gives idempotent retry acknowledgements.
    const existing = await env.DB.prepare(
      "SELECT event_id FROM telemetry_events WHERE event_id = ?1 LIMIT 1"
    ).bind(data.id).first();
    if (existing) return response(200);

    // Global and per-random-installation atomic rate ceilings protect D1.
    const day = Math.floor(Date.now() / 86400000);
    const quotaSQL =
      "INSERT INTO telemetry_event_rate_limits " +
      "(install_hash, day_bucket, request_count) VALUES (?1, ?2, 1) " +
      "ON CONFLICT(install_hash) DO UPDATE SET " +
      "day_bucket = excluded.day_bucket, " +
      "request_count = CASE " +
      "WHEN telemetry_event_rate_limits.day_bucket = excluded.day_bucket " +
      "THEN telemetry_event_rate_limits.request_count + 1 ELSE 1 END " +
      "WHERE telemetry_event_rate_limits.day_bucket != excluded.day_bucket " +
      "OR telemetry_event_rate_limits.request_count < ?3";
    const globalQuota = await env.DB.prepare(quotaSQL)
      .bind("global_daily", day, MAX_GLOBAL_REQUESTS_PER_DAY).run();
    if (!globalQuota || globalQuota.success !== true || !globalQuota.meta ||
        globalQuota.meta.changes !== 1) {
      return response(429, "global_rate_limited");
    }
    const quota = await env.DB.prepare(quotaSQL)
      .bind(installHash, day, MAX_REQUESTS_PER_DAY).run();
    if (!quota || quota.success !== true || !quota.meta ||
        quota.meta.changes !== 1) {
      return response(429, "rate_limited");
    }

    const written = data.diagnostic ? await env.DB.prepare(
      "INSERT OR IGNORE INTO telemetry_events " +
      "(event_id, install_hash, event_type, plugin_version, wp_version, php_version, " +
      "divi_detected, woocommerce_detected, event_count, diagnostic_json) " +
      "VALUES (?1,?2,?3,?4,?5,?6,?7,?8,?9,?10)"
    ).bind(data.id, installHash, data.type, data.diagnostic.version, data.wpVersion,
      data.phpVersion, data.diviDetected, data.woocommerceDetected, data.eventCount,
      JSON.stringify(data.diagnostic)).run() : await env.DB.prepare(
      "INSERT OR IGNORE INTO telemetry_events " +
      "(event_id, install_hash, event_type, plugin_version, " +
      "wp_version, php_version, divi_detected, woocommerce_detected, " +
      "component, from_version, to_version, operation, " +
      "failure_category, event_count) " +
      "VALUES (?1, ?2, ?3, ?4, ?5, ?6, ?7, ?8, ?9, ?10, ?11, ?12, ?13, ?14)"
    ).bind(
      data.id, installHash, data.type, data.pluginVersion,
      data.wpVersion, data.phpVersion, data.diviDetected,
      data.woocommerceDetected, data.component, data.fromVersion,
      data.toVersion, data.operation, data.failureCategory, data.eventCount
    ).run();
    if (!written || written.success !== true) return response(503, "storage_unavailable");

    // Workers Free accounts have a maximum of five Cron triggers. Prune
    // expired rows opportunistically on every new accepted event rather
    // than requiring a sixth trigger or modifying existing Workers.
    // Dormant databases may retain old rows until the next accepted event.
    try {
      await env.DB.prepare(
        "DELETE FROM telemetry_events WHERE received_at < datetime('now', '-90 days')"
      ).run();
      await env.DB.prepare(
        "DELETE FROM telemetry_event_rate_limits WHERE day_bucket < ?1"
      ).bind(day - 7).run();
    } catch {
      // Retention maintenance is independent of an already accepted event.
    }
    return response(200);
  } catch {
    return response(503, "storage_unavailable");
  }
}

export default {
  async fetch(request, env) {
    return ingest(request, env);
  },
  async scheduled(_controller, env) {
    if (!env || !env.DB) return;
    await env.DB.prepare(
      "DELETE FROM telemetry_events WHERE received_at < datetime('now', '-90 days')"
    ).run();
    await env.DB.prepare(
      "DELETE FROM telemetry_event_rate_limits WHERE day_bucket < ?1"
    ).bind(Math.floor(Date.now() / 86400000) - 7).run();
  }
};

export const CONTRACT = {
  MAX_BODY_BYTES,
  MAX_REQUESTS_PER_DAY,
  MAX_GLOBAL_REQUESTS_PER_DAY,
  validate,
  version
};
