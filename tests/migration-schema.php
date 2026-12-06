<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/core/bootstrap.php';

function migrationCheck(bool $value, string $message): void
{
    if (!$value) throw new RuntimeException($message);
}

function migrationTestPdo(): PDO
{
    return new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}

$seed = json_decode(file_get_contents(APP_ROOT . '/config/seed.json'), true, 512, JSON_THROW_ON_ERROR);
$freshMigrations = applicationMigrations();
$freshMigrations[1]['up'] = function (): void { throw new RuntimeException('Historical up must not run on an empty database'); };
$fresh = migrationTestPdo();
migrateDatabaseTransaction($fresh, $freshMigrations, $seed);
$unversioned = migrationTestPdo();
$unversioned->exec('CREATE TABLE private_data(id INTEGER)');
try { pendingApplicationMigrations($unversioned); throw new LogicException('Unversioned database accepted'); }
catch (RuntimeException $error) { migrationCheck(migrationTableExists($unversioned, 'private_data'), 'Unversioned data preserved'); }
foreach ([0, 1, 2, 7, 8] as $version) {
    $pdo = migrationTestPdo();
    migrateDatabaseTransaction($pdo, applicationMigrations(), $seed);
    if ($version) {
        $pdo->exec('DELETE FROM schema_version WHERE version>' . $version);
        if ($version < 3) foreach (['order_items', 'order_events', 'order_mail_queue', 'order_attempts', 'orders'] as $table) $pdo->exec('DROP TABLE ' . $table);
        $contact = getSettings('contacts', $pdo); $contact['city'] = 'Авторский город'; saveSettings('contacts', $contact, $pdo);
        migrateDatabaseTransaction($pdo, applicationMigrations(), $seed);
        migrationCheck(getSettings('contacts', $pdo)['city'] === 'Авторский город', 'Preserve edited data');
    }
    migrationCheck(count(appliedMigrationVersions($pdo)) === count(applicationMigrations()), 'All markers');
    migrationCheck(!pendingApplicationMigrations($pdo), 'Repeat is no-op');
}
$pdo = migrationTestPdo();
$pdo->exec('CREATE TABLE parent(id INTEGER PRIMARY KEY AUTOINCREMENT, value TEXT NOT NULL, obsolete TEXT); CREATE TABLE child(parent_id INTEGER REFERENCES parent(id)); INSERT INTO parent(value) VALUES ("1"),("2"),("3"); DELETE FROM parent WHERE id=3; INSERT INTO child VALUES(1);');
migrationCheck(!addMigrationColumn($pdo, 'missing', 'x', 'TEXT'), 'Missing table is skipped');
migrationCheck(addMigrationColumn($pdo, 'parent', 'comment', 'TEXT'), 'Add column');
migrationCheck(!addMigrationColumn($pdo, 'parent', 'comment', 'TEXT'), 'Repeated add');
migrationCheck(renameMigrationColumn($pdo, 'parent', 'comment', 'note'), 'Rename column');
migrationCheck(!renameMigrationColumn($pdo, 'parent', 'comment', 'note'), 'Repeated rename');
$before = migrationSchemaSnapshot($pdo);
$pdo->exec('BEGIN IMMEDIATE');
$sql = 'CREATE TABLE {table}(id INTEGER PRIMARY KEY AUTOINCREMENT, value INTEGER NOT NULL, note TEXT)';
rebuildMigrationTable($pdo, 'parent', $sql, ['id' => 'id', 'value' => 'CAST(value AS INTEGER)', 'note' => 'note']);
$pdo->exec('COMMIT');
migrationCheck(!$pdo->query('PRAGMA foreign_key_check')->fetch(), 'Foreign keys after rebuild');
migrationCheck(count(migrationSchemaChanges($before, migrationSchemaSnapshot($pdo))) > 0, 'Actual diff');
$pdo->exec('INSERT INTO parent(value) VALUES(4)');
migrationCheck((int) $pdo->lastInsertId() === 4, 'AUTOINCREMENT high water mark');
$pdo->exec('BEGIN IMMEDIATE');
migrationCheck(!rebuildMigrationTable($pdo, 'parent', $sql, ['id' => 'id', 'value' => 'value', 'note' => 'note']), 'Repeated rebuild');
$pdo->exec('ROLLBACK');
$pdo = migrationTestPdo();
executeCurrentSchema($pdo);
foreach ($seed['records'] as $kind => $records) foreach ($records as $record) saveRecord($kind, $record['id'], $record, $pdo);
foreach ($seed['settings'] as $name => $settings) saveSettings($name, $settings, $pdo);
for ($i = 1; $i <= 6; $i++) recordMigrationVersion($i, $pdo);
$before = migrationSchemaSnapshot($pdo);
$pdo->exec('PRAGMA foreign_keys=ON');
try {
    migrateDatabaseTransaction($pdo, applicationMigrations(), $seed, function (int $version, string $phase): void {
        if ($version === 8 && $phase === 'before') throw new RuntimeException('Deliberate failure');
    });
    throw new RuntimeException('Failure was ignored');
} catch (RuntimeException $error) { migrationCheck($error->getMessage() === 'Deliberate failure', 'Expected failure'); }
migrationCheck(max(appliedMigrationVersions($pdo)) === 6 && migrationSchemaSnapshot($pdo) === $before, 'Entire batch rolled back');
migrationCheck((int) $pdo->query('PRAGMA foreign_keys')->fetchColumn() === 1, 'FK restored on failure');
echo "PASS: empty install, versions 1/2/7/8, explicit PDO, idempotent add/rename/rebuild, missing tables, diff, IDs, foreign keys and batch rollback\n";
