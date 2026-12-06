CREATE TABLE IF NOT EXISTS migration_log (
    id TEXT PRIMARY KEY,
    run_id TEXT NOT NULL,
    entry_type TEXT NOT NULL CHECK(entry_type IN ('package','step')),
    version INTEGER NOT NULL,
    title TEXT NOT NULL,
    description TEXT NOT NULL,
    fingerprint TEXT NOT NULL,
    started_at TEXT NOT NULL,
    finished_at TEXT,
    duration_ms INTEGER,
    status TEXT NOT NULL,
    changes TEXT NOT NULL CHECK(json_valid(changes)),
    error TEXT NOT NULL DEFAULT '',
    backup TEXT NOT NULL DEFAULT '',
    source TEXT NOT NULL,
    read_at TEXT,
    mail_status TEXT NOT NULL DEFAULT 'pending',
    mail_error TEXT NOT NULL DEFAULT '',
    details TEXT NOT NULL CHECK(json_valid(details))
);
CREATE TABLE IF NOT EXISTS migration_state (
    id INTEGER PRIMARY KEY CHECK(id=1),
    fingerprint TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT '',
    active_run TEXT NOT NULL DEFAULT '',
    legacy_imported INTEGER NOT NULL DEFAULT 0
);
INSERT OR IGNORE INTO migration_state(id) VALUES(1);
