-- Additive, isolated event tables in the existing divi-mcp-telemetry D1.
-- Existing heartbeat/error/installations tables remain untouched.
CREATE TABLE IF NOT EXISTS telemetry_events (
  event_id TEXT PRIMARY KEY,
  install_hash TEXT NOT NULL,
  event_type TEXT NOT NULL,
  plugin_version TEXT NOT NULL,
  wp_version TEXT NOT NULL,
  php_version TEXT NOT NULL,
  divi_detected INTEGER NOT NULL,
  woocommerce_detected INTEGER NOT NULL,
  component TEXT,
  from_version TEXT,
  to_version TEXT,
  operation TEXT,
  failure_category TEXT,
  event_count INTEGER NOT NULL DEFAULT 1,
  received_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_telemetry_events_received
  ON telemetry_events(received_at);

CREATE INDEX IF NOT EXISTS idx_telemetry_events_type_version
  ON telemetry_events(event_type, plugin_version, received_at);

CREATE TABLE IF NOT EXISTS telemetry_event_rate_limits (
  install_hash TEXT PRIMARY KEY,
  day_bucket INTEGER NOT NULL,
  request_count INTEGER NOT NULL
);
