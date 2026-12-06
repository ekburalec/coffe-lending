<?php
declare(strict_types=1);

function appliedMigrationVersions(?PDO $pdo = null): array
{
    $pdo ??= database();
    if (!$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='schema_version'")->fetchColumn()) return [];
    return array_map('intval', $pdo->query('SELECT version FROM schema_version ORDER BY version')->fetchAll(PDO::FETCH_COLUMN));
}

function recordMigrationVersion(int $version, ?PDO $pdo = null): void
{
    $query = ($pdo ?? database())->prepare('INSERT INTO schema_version (version) VALUES (?)');
    $query->execute([$version]);
}

function initializeMigrationJournal(PDO $pdo): void
{
    $pdo->exec(file_get_contents(APP_ROOT . '/config/migrations-schema.sql'));
}

function appendMigrationEvent(array $event, ?PDO $pdo = null, string $kind = 'package'): void
{
    $pdo ??= database();
    $migration = $event['migrations'][array_key_last($event['migrations'])] ?? [];
    $query = $pdo->prepare('INSERT INTO migration_log(id,run_id,entry_type,version,title,description,fingerprint,started_at,finished_at,duration_ms,status,changes,error,backup,source,details)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET finished_at=excluded.finished_at,duration_ms=excluded.duration_ms,status=excluded.status,changes=excluded.changes,error=excluded.error,backup=excluded.backup,details=excluded.details');
    $json = fn (mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $query->execute([$event['id'], $event['run_id'] ?? $event['id'], $kind, $migration['version'] ?? 0, $migration['title'] ?? 'Обновление БД', $migration['description'] ?? '', $event['fingerprint'] ?? '', $event['started_at'], $event['finished_at'] ?? null, $event['duration_ms'] ?? null, $event['status'], $json($event['changes'] ?? []), $event['error'] ?? '', $event['backup'] ?? '', $event['source'], $json($event)]);
}

function migrationHistory(int $page = 1, int $limit = 25, ?PDO $pdo = null): array
{
    $pdo ??= database();
    if (!migrationTableExists($pdo, 'migration_log')) return [];
    $query = $pdo->prepare("SELECT * FROM migration_log WHERE entry_type='package' ORDER BY started_at DESC,rowid DESC LIMIT ? OFFSET ?");
    $query->bindValue(1, $limit, PDO::PARAM_INT);
    $query->bindValue(2, (max(1, $page) - 1) * $limit, PDO::PARAM_INT);
    $query->execute();
    return array_map('migrationEventFromRow', $query->fetchAll());
}

function migrationEventFromRow(array $row): array
{
    return array_merge(json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR), ['read_at' => $row['read_at'], 'mail_status' => $row['mail_status'], 'mail_error' => $row['mail_error']]);
}

function migrationEventById(PDO $pdo, string $id): ?array
{
    if (!migrationTableExists($pdo, 'migration_log')) return null;
    $query = $pdo->prepare('SELECT * FROM migration_log WHERE id=?'); $query->execute([$id]);
    $row = $query->fetch();
    return $row ? migrationEventFromRow($row) : null;
}

function migrationState(PDO $pdo): array
{
    if (!migrationTableExists($pdo, 'migration_state')) return [];
    return $pdo->query('SELECT * FROM migration_state WHERE id=1')->fetch() ?: [];
}

function unfinishedMigrationEvent(PDO $pdo, string $fingerprint): ?array
{
    $query = $pdo->prepare("SELECT * FROM migration_log WHERE entry_type='package' AND fingerprint=? AND status='started' LIMIT 1");
    $query->execute([$fingerprint]);
    $row = $query->fetch();
    return $row ? migrationEventFromRow($row) : null;
}

function pendingMigrationNotification(PDO $pdo): ?array
{
    if (!migrationTableExists($pdo, 'migration_log')) return null;
    $row = $pdo->query("SELECT * FROM migration_log WHERE entry_type='package' AND mail_status='pending' AND status IN ('success','failed') ORDER BY rowid LIMIT 1")->fetch();
    return $row ? migrationEventFromRow($row) : null;
}

function updateMigrationState(PDO $pdo, string $fingerprint, string $status, string $run): void
{
    $query = $pdo->prepare('UPDATE migration_state SET fingerprint=?,status=?,active_run=? WHERE id=1');
    $query->execute([$fingerprint, $status, $run]);
}

function readMigrationEvents(PDO $pdo, string $id): void
{
    $query = $pdo->prepare("UPDATE migration_log SET read_at=? WHERE (id=? OR run_id=?) AND read_at IS NULL");
    $query->execute([date(DATE_ATOM), $id, $id]);
}

function unreadMigrationEvent(PDO $pdo): ?array
{
    if (!migrationTableExists($pdo, 'migration_log')) return null;
    $row = $pdo->query("SELECT * FROM migration_log WHERE entry_type='package' AND read_at IS NULL AND status<>'started' ORDER BY started_at DESC,rowid DESC LIMIT 1")->fetch();
    return $row ? migrationEventFromRow($row) : null;
}

function setMigrationMailStatus(PDO $pdo, string $id, string $status, string $error = ''): void
{
    $query = $pdo->prepare('UPDATE migration_log SET mail_status=?,mail_error=? WHERE id=?');
    $query->execute([$status, $error, $id]);
}

/** Только чтение фактически существующей истории прежней редакции. */
function legacyMigrationHistory(): array
{
    $path = appConfig('data_dir') . '/migration-history.jsonl';
    if (!is_file($path)) return [];
    $handle = fopen($path, 'r');
    if (!$handle) throw new RuntimeException('Не удалось открыть журнал обновлений.');
    $history = [];
    try {
        while (($line = fgets($handle)) !== false) {
            $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $history[$event['id']] = $event;
        }
    } finally {
        fclose($handle);
    }
    return array_reverse(array_values($history));
}

function importLegacyMigrationHistory(PDO $pdo): void
{
    if ((int) (migrationState($pdo)['legacy_imported'] ?? 0)) return;
    foreach (array_reverse(legacyMigrationHistory()) as $event) {
        if (!migrationEventById($pdo, $event['id'])) {
            appendMigrationEvent($event, $pdo);
            setMigrationMailStatus($pdo, $event['id'], 'legacy');
        }
    }
    $pdo->exec('UPDATE migration_state SET legacy_imported=1 WHERE id=1');
}
