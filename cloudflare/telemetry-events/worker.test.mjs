import test from "node:test";
import assert from "node:assert/strict";
import { webcrypto } from "node:crypto";
import { ingest, CONTRACT } from "./worker.mjs";

if (!globalThis.crypto) globalThis.crypto = webcrypto;

class FakeD1 {
  constructor() {
    this.events = new Map();
    this.quotas = new Map();
    this.created = [];
  }
  prepare(sql) {
    const db = this;
    return {
      bind(...params) {
        return {
          async first() {
            if (sql.includes("FROM telemetry_events WHERE event_id")) {
              return db.events.has(params[0]) ? { event_id: params[0] } : null;
            }
            throw new Error("Unexpected D1 SELECT");
          },
          async run() {
            if (sql.includes("INSERT INTO telemetry_event_rate_limits")) {
              const [hash, day, max] = params;
              const old = db.quotas.get(hash);
              if (old && old.day === day && old.count >= max) {
                return { success: true, meta: { changes: 0 } };
              }
              db.quotas.set(hash, { day, count: old && old.day === day ? old.count + 1 : 1 });
              return { success: true, meta: { changes: 1 } };
            }
            if (sql.includes("INSERT OR IGNORE INTO telemetry_events")) {
              if (!db.events.has(params[0])) {
                db.events.set(params[0], {
                  event_id: params[0], install_hash: params[1],
                  event_type: params[2], event_count: sql.includes("diagnostic_json") ? params[8] : params[13],
                  operation: params[11], failure_category: params[12],
                  diagnostic_json: sql.includes("diagnostic_json") ? params[9] : null
                });
                db.created.push([...params]);
              }
              return { success: true, meta: { changes: 1 } };
            }
            if (sql.startsWith("DELETE FROM")) {
              return { success: true, meta: { changes: 0 } };
            }
            throw new Error("Unexpected D1 INSERT");
          }
        };
      },
      async run() {
        if (sql.startsWith("DELETE FROM")) {
          return { success: true, meta: { changes: 0 } };
        }
        throw new Error("Unexpected D1 statement");
      }
    };
  }
}

function event() {
  return {
    event_id: "a".repeat(32),
    install_id: "b".repeat(32),
    event_type: "operation_failed",
    plugin_version: "1.4.0-beta.2",
    wp_version: "7.2",
    php_version: "8.3",
    divi_detected: true,
    woocommerce_detected: false,
    operation: "wordpress",
    failure_category: "validation",
    count: 3
  };
}

function request(body, options = {}) {
  const { method = "POST", contentType = "application/json" } = options;
  return new Request("https://divi-mcp-telemetry-events.example/v1/event", {
    method,
    headers: { "content-type": contentType },
    body: method === "POST" ? (typeof body === "string" ? body : JSON.stringify(body)) : undefined
  });
}

test("accepted records contain only bounded categories and hashed installation identity", async () => {
  const db = new FakeD1();
  const data = event();
  const response = await ingest(request(data), { DB: db });
  assert.equal(response.status, 200);
  assert.deepEqual(await response.json(), { accepted: true });
  assert.equal(db.events.size, 1);
  const stored = [...db.events.values()][0];
  assert.match(stored.install_hash, /^[a-f0-9]{64}$/);
  assert.notEqual(stored.install_hash, data.install_id);
  assert.equal(stored.event_count, 3);
  assert.equal(stored.operation, "wordpress");
  assert.equal(stored.failure_category, "validation");
  assert.equal(JSON.stringify(stored).includes(data.install_id), false);
});

test("idempotent retry does not increase counters", async () => {
  const db = new FakeD1();
  assert.equal((await ingest(request(event()), { DB: db })).status, 200);
  assert.equal((await ingest(request(event()), { DB: db })).status, 200);
  assert.equal(db.events.size, 1);
  assert.deepEqual([...db.quotas.values()].map(x => x.count), [1, 1]);
});

test("untrusted fields, payload content, URLs, credentials, IDs and arbitrary error text are denied", async () => {
  const bad = [
    { site_url: "https://private.example" },
    { user_id: 1 },
    { product_id: 91 },
    { token: "secret" },
    { message: "private Woo customer data" },
    { operation: "delete_order" },
    { failure_category: "customer private info" },
    { from_version: "https://site.test" },
    { plugin_version: "1.0;DROP TABLE" },
    { count: 9999 },
    { install_id: "not-an-install-id" },
    { event_id: "invalid" },
    { divi_detected: "true" }
  ];
  for (const extra of bad) {
    const db = new FakeD1();
    const res = await ingest(request({ ...event(), ...extra }), { DB: db });
    assert.equal(res.status, 400, JSON.stringify(extra));
    assert.equal(db.events.size, 0);
  }
  assert.equal(CONTRACT.validate({ ...event(), error_code: "user specified" }), null);
});

test("event-specific required combinations are validated", () => {
  const sample = event();
  assert.equal(CONTRACT.validate({ ...sample, event_type: "plugin_updated" }), null);
  assert.equal(CONTRACT.validate({
    ...sample, event_type: "plugin_updated", from_version: "1.4.0", to_version: "1.4.0"
  }), null);
  assert.ok(CONTRACT.validate({
    ...sample, event_type: "plugin_updated", from_version: "1.4.0", to_version: "1.4.0-beta.2"
  }));
  assert.equal(CONTRACT.validate({ ...sample, event_type: "component_changed" }), null);
  assert.equal(CONTRACT.validate({ ...sample, event_type: "operation_succeeded", operation: "invalid" }), null);
});

test("HTTP path, method, media type and request size are bounded", async () => {
  const db = new FakeD1();
  assert.equal((await ingest(request(event(), { method: "GET" }), { DB: db })).status, 405);
  assert.equal((await ingest(request(event(), { contentType: "text/plain" }), { DB: db })).status, 415);
  assert.equal((await ingest(request("x".repeat(CONTRACT.MAX_BODY_BYTES + 1)), { DB: db })).status, 413);
  assert.equal((await ingest(new Request("https://example.test/other", { method: "POST" }), { DB: db })).status, 404);
  assert.equal((await ingest(request("{not json"), { DB: db })).status, 400);
});

test("daily per-installation ceiling rejects novel events but permits idempotent retry", async () => {
  const db = new FakeD1();
  for (let i = 0; i < CONTRACT.MAX_REQUESTS_PER_DAY; i++) {
    const e = { ...event(), event_id: i.toString(16).padStart(32, "0") };
    assert.equal((await ingest(request(e), { DB: db })).status, 200);
  }
  assert.equal(db.events.size, CONTRACT.MAX_REQUESTS_PER_DAY);
  const beyond = { ...event(), event_id: "f".repeat(32) };
  assert.equal((await ingest(request(beyond), { DB: db })).status, 429);
  assert.equal(db.events.size, CONTRACT.MAX_REQUESTS_PER_DAY);
  const first = { ...event(), event_id: "0".repeat(32) };
  assert.equal((await ingest(request(first), { DB: db })).status, 200);
});

test("global daily cap prevents generating unlimited fresh installation IDs", async () => {
  const db = new FakeD1();
  db.quotas.set("global_daily", {
    day: Math.floor(Date.now() / 86400000),
    count: CONTRACT.MAX_GLOBAL_REQUESTS_PER_DAY
  });
  const result = await ingest(request(event()), { DB: db });
  assert.equal(result.status, 429);
  assert.deepEqual(await result.json(), {
    accepted: false,
    error: "global_rate_limited"
  });
  assert.equal(db.events.size, 0);
});

test("missing D1 binding and unexpected database failures do not expose internals", async () => {
  assert.equal((await ingest(request(event()), {})).status, 503);
  const db = {
    prepare() {
      throw new Error("private database connection info");
    }
  };
  const res = await ingest(request(event()), { DB: db });
  assert.equal(res.status, 503);
  assert.equal((await res.text()).includes("private database"), false);
});

test("terminal screenshot diagnostics are stored without URLs, IDs or arbitrary strings", async () => {
  const d = { version:"1.4.0-beta.162",source:"external",preset:"laptop_screen",outcome:"failed",
    error:"qemu_capture_document_not_ready",js:1,elapsed_ms:98000,requests:42,net_other_origin:3,page_load:0 };
  const sample = {...event(),event_type:"capture_diagnostic",diagnostic:d};
  delete sample.operation; delete sample.failure_category;
  const db = new FakeD1();
  assert.equal((await ingest(request(sample), {DB:db})).status,200);
  assert.deepEqual(JSON.parse(db.events.get(sample.event_id).diagnostic_json),d);
  assert.equal((await ingest(request(sample), {DB:db})).status,200);
  assert.equal(db.events.size,1);
  for (const extra of [{url:"https://private.test"},{net_requests:4097},{error:"private string"},{js:true},{width:-1},{outcome:"completed"}]) {
    assert.equal(CONTRACT.validate({...sample,diagnostic:{...d,...extra}}),null);
  }
  assert.equal(CONTRACT.validate({...event(),diagnostic:d}),null);
  const max = {...d, ...{"js":1,"elapsed_ms":300000,"width":4096,"height":30000,"png_bytes":26214400,"requests":129,"blocked":129,"upstream_failures":129,"bytes_served":25165824,"root_http":599,"root_fetch_ms":135000,"request_first_ms":135000,"request_last_ms":135000,"serial_frames_sent":129,"serial_pending_bytes":2105348,"boot_kernel_console":1,"boot_early_init":1,"boot_root_mounted":1,"boot_init_entered":1,"boot_proc_ok":1,"boot_sys_ok":1,"boot_dev_ok":1,"boot_retry":1,"guest_boot":1,"browser_started":1,"overlay_applied":1,"guest_shm_64m":1,"png_begin":1,"png_end":1,"page_commit":1,"page_dom":1,"page_load":1,"page_paint":1,"page_contentful_paint":1,"net_ack":1,"net_requests":4096,"net_other_origin":4096,"net_finished":4096,"net_failed":4096,"net_http_error":4096,"net_script_failed":4096,"net_image_failed":4096,"net_font_failed":4096,"net_media_failed":4096,"net_xhr_failed":4096,"net_canceled":4096}, mem:"ge256m",shm:"64to256m",path:"beginframe"};
  Object.assign(max,{"up_redirect":128,"up_http_403":128,"up_http_404":128,"up_http_429":128,"up_http_5xx":128,"up_http_other":128,"up_dns":128,"up_private":128,"up_timeout":128,"up_tls":128,"up_size":128,"up_transport":128,"up_cross_origin":128,"up_first_http":599,"up_last_http":599,"up_first_index":128,"up_last_index":128,"host_elapsed_ms":300000});
  assert.ok(JSON.stringify({...sample,diagnostic:max}).length <= CONTRACT.MAX_BODY_BYTES);
  assert.equal(CONTRACT.validate({...sample,diagnostic:{...d,up_first_http:600}}),null);
  assert.equal(CONTRACT.validate({...sample,diagnostic:{...d,up_dns:"private"}}),null);
  assert.equal(CONTRACT.validate({...sample,diagnostic:{...d,up_cross_origin:129}}),null);
  assert.ok(CONTRACT.validate({...sample,diagnostic:max}));
});

test("runtime transitions use only bounded version, phase and installation counters", async () => {
  const d={version:"1.4.0-beta.162",phase:"ready",error:"none",downloaded_bytes:175172105,files_installed:61,verified:1};
  const sample={...event(),event_type:"runtime_diagnostic",diagnostic:d};
  delete sample.operation; delete sample.failure_category;
  const db=new FakeD1();
  assert.equal((await ingest(request(sample),{DB:db})).status,200);
  assert.deepEqual(JSON.parse(db.events.get(sample.event_id).diagnostic_json),d);
  assert.equal(db.events.get(sample.event_id).event_count,3);
  assert.equal(CONTRACT.validate({...sample,diagnostic:{...d,verified:0}}),null);
  assert.equal(CONTRACT.validate({...sample,diagnostic:{...d,error:"private"}}),null);
  assert.equal(CONTRACT.validate({...sample,diagnostic:{...d,url:"https://private.test"}}),null);
});
