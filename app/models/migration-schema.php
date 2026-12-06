<?php
declare(strict_types=1);

function migrationIdentifier(string $name): string
{
    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name)) throw new InvalidArgumentException('Недопустимое имя объекта БД.');
    return '"' . $name . '"';
}

function migrationTableExists(PDO $pdo, string $table): bool
{
    $query = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=?");
    $query->execute([$table]);
    return $query->fetchColumn() !== false;
}

function migrationColumns(PDO $pdo, string $table): array
{
    if (!migrationTableExists($pdo, $table)) return [];
    $columns = [];
    foreach ($pdo->query('PRAGMA table_xinfo(' . migrationIdentifier($table) . ')') as $column) {
        unset($column['cid']);
        $columns[$column['name']] = $column;
    }
    return $columns;
}

function addMigrationColumn(PDO $pdo, string $table, string $column, string $definition): bool
{
    if (!migrationTableExists($pdo, $table) || isset(migrationColumns($pdo, $table)[$column])) return false;
    $pdo->exec('ALTER TABLE ' . migrationIdentifier($table) . ' ADD COLUMN ' . migrationIdentifier($column) . ' ' . $definition);
    return true;
}

function renameMigrationColumn(PDO $pdo, string $table, string $old, string $new): bool
{
    if (!migrationTableExists($pdo, $table)) return false;
    $columns = migrationColumns($pdo, $table);
    if (!isset($columns[$old]) && isset($columns[$new])) return false;
    if (!isset($columns[$old]) || isset($columns[$new])) throw new RuntimeException('Неоднозначное переименование колонки.');
    $pdo->exec('ALTER TABLE ' . migrationIdentifier($table) . ' RENAME COLUMN ' . migrationIdentifier($old) . ' TO ' . migrationIdentifier($new));
    return true;
}

/** SQL и выражения сопоставления поступают только из доверенного файла миграции. */
function rebuildMigrationTable(PDO $pdo, string $table, string $createSql, array $mapping, array $indexes = []): bool
{
    if (!migrationTableExists($pdo, $table)) return false;
    // PDO SQLite не отражает BEGIN IMMEDIATE в inTransaction(); транзакцией управляет runner.
    if ((int) $pdo->query('PRAGMA foreign_keys')->fetchColumn() !== 0) throw new RuntimeException('Пересборка требует заранее отключённых внешних ключей.');
    if (!str_contains($createSql, '{table}') || !$mapping) throw new InvalidArgumentException('Нужны шаблон таблицы и явное сопоставление колонок.');
    $temporary = 'migration_temp_' . bin2hex(random_bytes(6));
    $pdo->exec(str_replace('{table}', migrationIdentifier($temporary), $createSql));
    $oldColumns = migrationColumns($pdo, $table);
    $newColumns = migrationColumns($pdo, $temporary);
    $definition = $pdo->prepare("SELECT sql FROM sqlite_master WHERE type='table' AND name=?");
    $definition->execute([$table]); $oldSql = (string) $definition->fetchColumn();
    $definition->execute([$temporary]); $newSql = (string) $definition->fetchColumn();
    $definition->closeCursor();
    $body = fn (string $sql): string => trim(substr($sql, strpos($sql, '(')));
    if ($oldColumns === $newColumns && $body($oldSql) === $body($newSql)) {
        $pdo->exec('DROP TABLE ' . migrationIdentifier($temporary));
        return false;
    }
    foreach ($mapping as $column => $expression) {
        if (!isset($newColumns[$column]) || !is_string($expression)) throw new InvalidArgumentException('Некорректное сопоставление колонок.');
    }
    $sequence = 0;
    if (migrationTableExists($pdo, 'sqlite_sequence')) {
        $query = $pdo->prepare('SELECT seq FROM sqlite_sequence WHERE name=?'); $query->execute([$table]);
        $sequence = (int) $query->fetchColumn();
        $query->closeCursor();
    }
    $count = (int) $pdo->query('SELECT COUNT(*) FROM ' . migrationIdentifier($table))->fetchColumn();
    $pdo->exec('INSERT INTO ' . migrationIdentifier($temporary) . ' (' . implode(',', array_map('migrationIdentifier', array_keys($mapping))) . ') SELECT ' . implode(',', $mapping) . ' FROM ' . migrationIdentifier($table));
    if ((int) $pdo->query('SELECT COUNT(*) FROM ' . migrationIdentifier($temporary))->fetchColumn() !== $count) throw new RuntimeException('Потеря строк при пересборке таблицы.');
    $pdo->exec('DROP TABLE ' . migrationIdentifier($table));
    $pdo->exec('ALTER TABLE ' . migrationIdentifier($temporary) . ' RENAME TO ' . migrationIdentifier($table));
    if ($sequence && str_contains(strtoupper($createSql), 'AUTOINCREMENT')) {
        $query = $pdo->prepare('UPDATE sqlite_sequence SET seq=MAX(seq,?) WHERE name=?'); $query->execute([$sequence, $table]);
    }
    foreach ($indexes as $sql) $pdo->exec($sql);
    return true;
}

function migrationSchemaSnapshot(PDO $pdo): array
{
    $snapshot = [];
    foreach ($pdo->query("SELECT name,sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $row) {
        $table = $row['name'];
        if (in_array($table, ['migration_log', 'migration_state'], true) || str_starts_with($table, 'migration_temp_')) continue;
        $indexes = [];
        foreach ($pdo->query('PRAGMA index_list(' . migrationIdentifier($table) . ')') as $index) {
            if ($index['origin'] === 'pk') continue;
            $definition = $pdo->prepare("SELECT sql FROM sqlite_master WHERE type='index' AND name=?"); $definition->execute([$index['name']]);
            $indexSql = $definition->fetchColumn(); $definition->closeCursor();
            $indexes[$index['name']] = ['unique' => $index['unique'], 'origin' => $index['origin'], 'partial' => $index['partial'], 'columns' => $pdo->query('PRAGMA index_xinfo(' . migrationIdentifier($index['name']) . ')')->fetchAll(), 'sql' => $indexSql ? normalizedMigrationSql($indexSql) : null];
        }
        ksort($indexes);
        $snapshot[$table] = ['columns' => migrationColumns($pdo, $table), 'indexes' => $indexes, 'foreign_keys' => $pdo->query('PRAGMA foreign_key_list(' . migrationIdentifier($table) . ')')->fetchAll(), 'sql' => $row['sql']];
    }
    return $snapshot;
}

function migrationSchemaChanges(array $before, array $after): array
{
    $changes = [];
    foreach (array_diff_key($before, $after) as $table => $data) $changes[] = 'Удалена таблица ' . $table;
    foreach ($after as $table => $data) {
        if (!isset($before[$table])) { $changes[] = 'Создана таблица ' . $table; continue; }
        foreach (array_diff_key($before[$table]['columns'], $data['columns']) as $column => $definition) $changes[] = 'Удалена колонка ' . $table . '.' . $column;
        foreach ($data['columns'] as $column => $definition) {
            if (!isset($before[$table]['columns'][$column])) $changes[] = 'Добавлена колонка ' . $table . '.' . $column;
            elseif ($before[$table]['columns'][$column] !== $definition) $changes[] = 'Изменена колонка ' . $table . '.' . $column . ' (тип, значение по умолчанию или ограничения)';
        }
        foreach (array_diff_key($before[$table]['indexes'], $data['indexes']) as $name => $index) $changes[] = 'Удалён индекс ' . $name;
        foreach ($data['indexes'] as $name => $index) if (($before[$table]['indexes'][$name] ?? null) !== $index) $changes[] = 'Добавлен или изменён индекс ' . $name;
        if ($before[$table]['foreign_keys'] !== $data['foreign_keys']) $changes[] = 'Изменены внешние ключи таблицы ' . $table;
        if (normalizedMigrationSql($before[$table]['sql']) !== normalizedMigrationSql($data['sql'])) $changes[] = 'Изменено определение таблицы ' . $table;
    }
    return $changes;
}

function executeCurrentSchema(PDO $pdo): void
{
    foreach (['schema.sql', 'orders-schema.sql'] as $name) $pdo->exec(file_get_contents(APP_ROOT . '/config/' . $name));
}

function validateCurrentMigrationSchema(PDO $pdo): void
{
    $reference = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    executeCurrentSchema($reference);
    $current = migrationSchemaSnapshot($pdo);
    foreach (migrationSchemaSnapshot($reference) as $table => $expected) {
        if (!isset($current[$table]) || $current[$table]['columns'] !== $expected['columns'] || $current[$table]['foreign_keys'] !== $expected['foreign_keys'] || normalizedMigrationSql($current[$table]['sql']) !== normalizedMigrationSql($expected['sql'])) throw new RuntimeException('Итоговая структура таблицы ' . $table . ' не соответствует схеме приложения.');
        foreach ($expected['indexes'] as $name => $index) if (($current[$table]['indexes'][$name] ?? null) !== $index) throw new RuntimeException('Индекс ' . $name . ' не соответствует схеме приложения.');
    }
    if ($pdo->query('PRAGMA foreign_key_check')->fetch()) throw new RuntimeException('После обновления нарушены внешние связи БД.');
}

/** Не меняет строковые литералы в CHECK/DEFAULT при нормализации SQL. */
function normalizedMigrationSql(string $sql): string
{
    $tokens = preg_split("/('(?:''|[^'])*')/", $sql, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($tokens as $index => &$token) {
        if ($index % 2 === 0) $token = str_replace('ifnotexists', '', strtolower(preg_replace('/\s+/', '', str_replace(['"', '`', '[', ']'], '', $token))));
    }
    unset($token);
    return implode('', $tokens);
}

/** Проверяется только известная структура, SQL из загруженной БД не исполняется. */
function validateBackupStructure(PDO $pdo, bool $currentOnly = false): int
{
    $versions = appliedMigrationVersions($pdo);
    if (!$versions || $versions !== range(1, max($versions))) throw new InvalidArgumentException('Копия не содержит совместимой последовательности версий.');
    $version = max($versions); $codeVersion = count(applicationMigrations());
    if ($version > $codeVersion) throw new InvalidArgumentException('Копия создана более новой версией сайта. Сначала загрузите соответствующий код.');
    if ($currentOnly && $version !== $codeVersion) throw new InvalidArgumentException('Копия ещё не обновлена до текущей версии.');
    $schemas = require APP_ROOT . '/config/backup-schemas.php';
    $sql = $version <= 8 ? $schemas['legacy'] : ($schemas[(string) $version] ?? null);
    $reference = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if ($version === $codeVersion) { executeCurrentSchema($reference); initializeMigrationJournal($reference); }
    elseif ($sql !== null) { $reference->exec($sql); initializeMigrationJournal($reference); }
    else throw new InvalidArgumentException('Описание старой структуры отсутствует в этой сборке.');
    $definitions = [];
    foreach ($reference->query("SELECT name,type,sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%'") as $object) $definitions[$object['name']] = $object;
    $present = [];
    foreach ($pdo->query("SELECT name,type,sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%'") as $object) {
        $name = $object['name'];
        if (!isset($definitions[$name]) || $definitions[$name]['type'] !== $object['type'] || normalizedMigrationSql($object['sql']) !== normalizedMigrationSql($definitions[$name]['sql'])) throw new InvalidArgumentException('Неподдерживаемое определение объекта БД: ' . $name);
        $present[] = $name;
    }
    $required = ['schema_version', 'records', 'settings', 'admins', 'login_attempts'];
    if ($version >= 3 || in_array('orders', $present, true)) $required = array_merge($required, ['orders', 'order_items', 'order_events', 'order_mail_queue', 'order_attempts']);
    foreach ($required as $name) if (!in_array($name, $present, true)) throw new InvalidArgumentException('В копии отсутствует обязательная таблица ' . $name);
    if ($pdo->query('PRAGMA quick_check')->fetchColumn() !== 'ok' || $pdo->query('PRAGMA foreign_key_check')->fetch()) throw new InvalidArgumentException('Копия повреждена или содержит нарушенные связи.');
    if (migrationTableExists($pdo, 'migration_log')) {
        foreach ($pdo->query('SELECT * FROM migration_log') as $row) {
            $event = json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR);
            if (!preg_match('/^[a-f0-9]{32}(?:-v[0-9]+)?$/D', $row['id']) || !is_array($event) || ($event['id'] ?? '') !== $row['id'] || !is_array($event['migrations'] ?? null) || !$event['migrations'] || !in_array($event['status'] ?? '', ['started', 'success', 'failed', 'rolled_back', 'skipped'], true) || !is_string($event['source'] ?? null) || strtotime($event['started_at'] ?? '') === false) throw new InvalidArgumentException('Некорректная запись журнала обновлений.');
            foreach ($event['migrations'] as $step) if (!is_int($step['version'] ?? null) || !is_string($step['title'] ?? null) || !is_string($step['description'] ?? null)) throw new InvalidArgumentException('Некорректное описание миграции в журнале.');
            foreach ($event['changes'] ?? [] as $change) if (!is_string($change)) throw new InvalidArgumentException('Некорректные изменения в журнале.');
        }
    }
    return $version;
}

function mergeMigrationJournal(PDO $source, PDO $destination): void
{
    initializeMigrationJournal($destination);
    if (!migrationTableExists($source, 'migration_log')) return;
    foreach ($source->query('SELECT * FROM migration_log') as $row) {
        $event = migrationEventFromRow($row);
        // Live-журнал содержит завершение попытки, которое в старой копии ещё могло быть started.
        appendMigrationEvent($event, $destination, $row['entry_type']);
        setMigrationMailStatus($destination, $row['id'], $row['mail_status'], $row['mail_error']);
        if ($row['read_at']) {
            $query = $destination->prepare('UPDATE migration_log SET read_at=COALESCE(read_at,?) WHERE id=?'); $query->execute([$row['read_at'], $row['id']]);
        }
    }
}
