# Telemetry v2 — bounded lifecycle events for development

**Historical implementation target: 1.4.0-beta.2; status checked 11 December 2026:** this telemetry design was delivered in the numbered beta series and remains applicable to the installed **1.4.0-beta.108**. The current published beta is not a stable release. Review its settings and consent/disclosure before WordPress.org submission.
No customer, purchase, post, page, order, credential or request payload
is ever intentionally sent. The random per-installation ID is a persistent
**pseudonym**, not a guarantee of absolute anonymity. Cloudflare may process
network-level transport metadata as an infrastructure provider; this Worker
does not store source IP addresses or User-Agent in D1.

## Signals

- **Weekly heartbeat** retained (6.5–7.5 days, WP-Cron dependent).
  First heartbeat remains 1–3 days after telemetry is enabled. The
  sender now records the last **HTTP 2xx acknowledgement** and retries
  otherwise; queued/attempted is never represented as confirmed.
- **First observed installation** and **plugin activation/deactivation**.
- **Plugin version transition** when an earlier snapshot is available
  (e.g. 1.4.0-beta.1 → 1.4.0-beta.2).
- **WordPress Core, Divi and WooCommerce version/presence transitions**,
  limited to those three supported components. No other plugin/theme
  inventory or arbitrary site extension names are included.
- **Aggregated MCP operation outcomes** when an existing MCP Bridge
  audit hook emits a success boolean. Only broad categories (Divi,
  WooCommerce, WordPress, filesystem, plugin-update, read/other) and
  an enumerated failure family reach the queue. Raw action arguments
  and WordPress error codes never leave the site. This is coverage
  of currently *instrumented* actions, not a census of every MCP call.
- **Plugin-owned PHP fatal**: an optional generic `plugin_crash` event
  is added when **both** usage and error reporting are enabled.
  Existing separate, sanitized fatal reporting remains under the error
  reporting switch.
- **Manual test** from WordPress Settings → MCP Bridge. A success banner
  requires HTTP acknowledgement from the event receiver for **that**
  test; sending a request is not sufficient.
- **Admin-only MCP diagnostics and synthetic test**:
  `divi5-woocommerce-mcp/telemetry-diagnostics` and
  `divi5-woocommerce-mcp/telemetry-test` require live WordPress
  `manage_options` as limited by the user's personal MCP permissions,
  plus the exact currently installed `expected_plugin_version`.
  They return only bounded status/confirmation, never installation IDs
  or raw payloads. The test is an explicit outbound write, not
  annotated as read-only. This enables Hostinger end-to-end testing
  without adding arbitrary remote HTTP or code execution.

## Consent and limits

Both existing switches remain independently controllable.
- Turning off **Usage telemetry** cancels the heartbeat and event
  delivery, clears any pending event data and discards local telemetry
  diagnostics. It does **not** disable independently enabled error
  reporting. On new installations the settings currently default ON
  for prerelease GitHub builds; WordPress.org distribution requires
  a separate **explicit opt-in** redesign.
- Turning off **Automatic error reporting** disables both the existing
  detailed fatal endpoint and the new generic crash event.
- The queue contains at most 40 events and sends batches of five,
  coalescing repeated identical event categories within the hour
  (max count 500). Event IDs are randomly generated and retries reuse
  the same ID; the server's primary key deduplicates replayed writes.
- After failed HTTP 2xx confirmation, retry delays grow exponentially
  from five minutes, capped at 24 hours, with maximum seven attempts.
  Events are discarded after 30 days or too many retries.
- The worker accepts at most 2048 bytes per event, a strict enum-only
  schema, 120 new events per random installation per day, and 20,000
  total per day (global throttle). Rate limits are not strong device
  authentication: an unauthenticated public endpoint can still receive
  spoofed but valid-shaped traffic.
- The D1 Worker prunes event rows older than 90 days on each accepted
  new event. The account's Workers Free plan has already reached its
  **five Cron-trigger limit**: idle databases can therefore retain old
  rows beyond 90 days until the next event or an administrative purge.
  The **existing** `installations` and `errors`
  tables are unaffected by this change; their retention must be managed
  separately.

## Delivery architecture

WordPress Telemetry\EventQueue (safe local WordPress options)
→ 2xx-acknowledged HTTPS POST
→ independent Cloudflare Worker
`divi-mcp-telemetry-events.partnerships-536.workers.dev/v1/event`
→ D1 `divi-mcp-telemetry`, new `telemetry_events` and
`telemetry_event_rate_limits` tables.

The legacy Worker `divi-mcp-telemetry` with `/v1/heartbeat` and
`/v1/error` stays in place. There is **no replacement of existing Worker
code**, so the migration can be staged without risking historical data.

Cloudflare stores a one-way SHA-256 hash of the 128-bit random installation
ID; events cannot be joined to a WordPress domain, customer or person
through fields intentionally persisted by the new Worker. The historical
heartbeat Worker uses a distinct **secret-keyed** hash, so current new-event
installation hashes **cannot be directly joined** to old `installations`
rows. Never copy or disclose the historical HASH_KEY to work around this.

## Safe deployment sequence

1. Run PHP lint/PHPCS/PHPUnit and Node `node --test
   cloudflare/telemetry-events/worker.test.mjs`; complete disposable
   WordPress/Divi/WooCommerce before and after WP 7.2.
2. Apply only the **additive** migration from
   `cloudflare/telemetry-events/migration.sql` to the intended D1.
   Keep the existing tables and Worker untouched.
3. Deploy the independent Worker module
   `cloudflare/telemetry-events/worker.mjs` with binding
   `DB` → `divi-mcp-telemetry` D1, enable its workers.dev URL,
   and use built-in **prune-on-new-event** cleanup. A daily Cron Trigger
   is optional only after increasing Worker Cron capacity on the account;
   never disable another Worker's trigger to make room.
4. Send a synthetic `telemetry_test` body, confirm 200, no raw
   install ID persisted, retry idempotency, and a D1 count increase of
   exactly one. Do not send real customer content.
5. Publish only verified GitHub prerelease `v1.4.0-beta.2`
   with official ZIP; then install on authorized Hostinger development
   site and verify telemetry consent, admin diagnostics and delivery.
   Never call a CI-green branch "installed" until the plugin list
   confirms the exact version.

Event schema and D1 indices are stored in the repository so the backend
can be reviewed/tested rather than hidden in a live script.

## Terminal screenshot diagnostics (candidate)

The capture worker queues a bounded `capture_diagnostic` event after saving a terminal result, including failure code, source/preset, elapsed time, numeric boot/relay/paint/network evidence and PNG dimensions when available. It uses existing usage telemetry consent, queue, retries and D1 90-day retention. The version observed at capture time is retained even if delivery occurs after a plugin update. No URL, job ID, post ID, PNG, raw log or user content is sent. A hard-killed worker cannot emit directly, but abandoned signed jobs are reported once on cleanup or replacement after the existing stall/expiry boundary. Runtime installation phase/error transitions use `runtime_diagnostic` with bounded bytes/files/verified fields. No per-chunk events. Other operations retain existing aggregate instrumentation; it is not comprehensive. Apply `migration-capture-diagnostics.sql` once (check column first), then deploy tested Worker before releasing the plugin. Existing event ingestion remains compatible. Public ingestion is rate-limited but not strong device authentication.

### Live backend rollout — 16 December 2026

The additive D1 column was applied and verified against the production database. Cloudflare Worker version `21c1414b-492f-498a-9869-a6cf873fb350` (source commit `f1356def1e5eebf860512986dfe1e8587f54a7c5`) serves 100% of traffic; previous version `16a535b4-8cf6-4623-806a-ed3a488c9993` remains available for rollback. The installed beta.162 sent a real `telemetry_test` event that was acknowledged and observed in D1 at 2026-12-16 11:58:31 UTC. This verifies legacy compatibility, not yet live capture/runtime diagnostic ingestion. The published beta.162 ZIP is immutable; its diagnostic extension is distributed as the next numbered beta, beta.163, so WordPress can detect and install the update.

### Live beta.163 delivery follow-up

Hostinger confirmed the official beta.163 update, persistent verified browser runtime and a real internal PNG. The external Monument job correctly failed readiness with 46 browser requests, two other-origin requests, two loading failures and one HTTP error. Its diagnostic remained queued while `next_event_delivery` was null; a subsequent capture queued another event and scheduled delivery. This is evidence of an orphaned delivery schedule, not proof of a specific concurrent-write cause. On ordinary WordPress init, repair a missing schedule from the persisted queue while respecting existing backoff and consent; record scheduling failure explicitly. Preserve a successful heartbeat acknowledgement until usage telemetry is disabled. Delivery is still dependent on WordPress Cron execution.

### External upstream diagnostic refinement (candidate after beta.164)

The relay now distinguishes upstream 3xx, 403, 404, 429, 5xx and other non-200 responses from DNS failures, private-address rejection, cURL timeouts, TLS errors, response size limits and other transport failures. It records counts, first/last upstream HTTP status (0 means no usable HTTP response), request ordinal and cross-origin failure count; no URLs, domains, query strings, IPs or error text are reported. Host elapsed time is retained when observed. This does not yet identify a particular resource or prove which dependency prevents paint. The Worker contract accepts the new bounded integer fields, with a 4096-byte cap, retaining existing diagnostics. Deploy the validated compatible Worker before installing the new plugin beta. No D1 schema migration is necessary.
