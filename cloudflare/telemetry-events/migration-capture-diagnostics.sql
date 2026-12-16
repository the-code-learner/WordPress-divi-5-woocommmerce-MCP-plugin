-- Additive one-time migration; inspect PRAGMA table_info before applying.
ALTER TABLE telemetry_events ADD COLUMN diagnostic_json TEXT;
