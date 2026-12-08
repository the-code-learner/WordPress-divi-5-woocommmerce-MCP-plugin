# M0 local MCP audit: persistence, access policy and retention

**Status: development branch stacked on PR #54 (approval workflow) and PR #52
(site fingerprint). Not a release or live-site deployment.**

## What is actually recorded

The existing \`Audit\Logger::record($action, $context)\` seam now attempts
to persist a **locally stored, sanitized** event whenever its own WordPress
database table has been initialized. The existing
\`divi5_wc_mcp_audit_event\` hook continues to fire, but receives only the
sanitized allowlisted metadata.

A record stores:

- Server-side UTC timestamp, site fingerprint and **actual** current
  WordPress user ID (never trusts a caller-supplied user/site ID).
- A strictly validated action identifier and its derived outcome.
- An allowlisted JSON object: status \`state\` (pending/approved/consumed/
  completed/failed/denied/expired), boolean success/update flags,
  well-formed version strings and short strictly validated error/source/
  release-channel codes.

**Never stored:** OAuth access/refresh tokens, credentials, raw MCP requests
or responses, post/page/customer content, arbitrary URLs, source snippets,
unbounded error strings, names/emails/IPs, arbitrary context keys or
structured nested payloads. The scrubber drops all other fields rather than
trying to redact secrets after persistence. Audit events only exist for
code paths that call \`Logger::record\`; this first slice does not yet
instrument every Divi, WooCommerce or filesystem operation.

## Per-site database table and lifecycle

A per-blog WordPress table \`{$wpdb->prefix}mcp_bridge_audit\` stores events.
Activation creates its schema using \`dbDelta\`. An administrator visit
attempts a one-time migration if the schema version is missing; public MCP
calls never create tables and missing tables are **not** silently described
as healthy.

A WordPress cron task removes up to 5,000 rows older than **30 days** on
each daily run. WP-Cron is opportunistic: on a low-traffic site expiration
may run late; the configured retention is not a guaranteed wall-clock purge.
High-volume audit sites can require multiple runs to clear a backlog.
Database backups, replicas and host logs are outside this plugin's
retention control. There is no network telemetry/export in this feature.

The audit is **not tamper-evident** against WordPress database or hosting
administrators. A compromise of WordPress with DB write permissions can
alter or delete these records; this is a local operational trace, not an
independent forensic evidence store.

## How to read

- The WordPress administrator page **Settings > MCP Bridge** displays
  the 20 most recent sanitized records for the current site.
- The new read-only MCP Ability \`divi5-woocommerce-mcp/audit-list\` takes
  a required exact \`expected_site_id\`, optional \`before_id\` cursor and
  optional \`limit\` (1–100, default 25).
- The execute callback and underlying \`Store::page\` both validate the
  current authenticated WordPress user's \`manage_options\` capability
  and exact site fingerprint. A subscriber, wrong site or malformed
  pagination fails closed, even when bypassing the Ability wrapper.
- Cursor pagination queries rows ordered newest-first and returns a
  \`next_before_id\` only if more events exist.

Site fingerprints and numeric WordPress user IDs are operational metadata
and must not be interpreted as authentication credentials.

## Tests and scope boundaries

Unit tests prove strict allowlisting and rejection of nested sensitive
metadata, token-like values, malformed version/status strings and
unauthorized direct calls.

Disposable real WordPress acceptance installs the schema, records and
reads events via MCP, checks spoof resistance, confirms excluded secret
strings cannot be found, verifies cursor pagination, role downgrade
denials, wrong-site errors and physical 30-day pruning. The smoke suite
runs on both installed WordPress and the upgraded 7.2 disposable site.

Still needed for complete M0: OAuth per-client scopes, live client
attestation, mandatory approval of all legacy destructive operations,
coverage for every mutating Divi/WooCommerce/WordPress/filesystem Ability,
persistent audit health reporting/alerts, configurable enterprise
retention, cryptographic integrity/external attestation and real browser
approval interaction tests.

No production site has been modified by this implementation.
