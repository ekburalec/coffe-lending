<?php
declare(strict_types=1);

/** Только поставляемые с кодом файлы, не загрузки из админки. */
function applicationMigrations(): array
{
    $migrations = [];
    $files = glob(APP_ROOT . '/app/migrations/*.php') ?: [];
    sort($files, SORT_STRING);
    foreach ($files as $file) {
        $migration = require $file;
        $version = $migration['version'] ?? 0;
        if (!preg_match('/^([0-9]{3})-[a-z0-9-]+\.php$/D', basename($file), $match) || (int) $match[1] !== $version || $version !== count($migrations) + 1 || !is_string($migration['title'] ?? null) || !is_string($migration['description'] ?? null) || !is_callable($migration['up'] ?? null)) {
            throw new RuntimeException('Неполный или некорректный комплект обновлений.');
        }
        $migrations[$version] = $migration;
    }
    if (!$migrations) throw new RuntimeException('Файлы обновлений не найдены.');
    if (is_file(APP_ROOT . '/config/migration-release.php')) {
        $release = require APP_ROOT . '/config/migration-release.php';
        if (($release['version'] ?? 0) !== count($migrations) || !hash_equals($release['fingerprint'] ?? '', migrationFingerprint())) throw new RuntimeException('Комплект обновлений не совпадает со сборкой. Дождитесь окончания загрузки всех файлов.');
    }
    return $migrations;
}

function pendingApplicationMigrations(?PDO $pdo = null): array
{
    $migrations = applicationMigrations();
    $pdo ??= database();
    $applied = appliedMigrationVersions($pdo);
    if (!$applied && $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT IN ('migration_log','migration_state')")->fetch()) throw new RuntimeException('Непустая база не содержит версии. Автоматическая установка запрещена.');
    if ($applied && $applied !== range(1, max($applied))) throw new RuntimeException('Нарушена последовательность версий БД.');
    if ($applied && max($applied) > count($migrations)) throw new RuntimeException('База новее загруженного кода. Загрузите актуальную версию приложения.');
    return array_diff_key($migrations, array_flip($applied));
}

function migrationFingerprint(): string
{
    $hash = hash_init('sha256');
    foreach (array_merge(glob(APP_ROOT . '/app/migrations/*.php') ?: [], [APP_ROOT . '/config/schema.sql', APP_ROOT . '/config/orders-schema.sql', APP_ROOT . '/config/migrations-schema.sql']) as $file) {
        hash_update($hash, basename($file) . ':' . (is_file($file) && is_readable($file) ? hash_file('sha256', $file) : 'missing') . "\n");
    }
    return hash_final($hash);
}

function migrationAttemptFingerprint(): string
{
    $files = migrationFingerprint();
    $manifest = APP_ROOT . '/config/migration-release.php';
    return is_file($manifest) ? hash('sha256', $files . ':' . hash_file('sha256', $manifest)) : $files;
}

/** Не управляет внешней файловой блокировкой; вызывающий удерживает её сам. */
function migrateDatabaseTransaction(PDO $pdo, array $migrations, array $seed, ?callable $onStep = null): void
{
    $foreignKeys = (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn();
    $pdo->exec('PRAGMA foreign_keys=OFF');
    $begun = false;
    try {
        $pdo->exec('BEGIN IMMEDIATE');
        $begun = true;
        $pending = pendingApplicationMigrations($pdo);
        $expected = array_diff_key($migrations, array_flip(appliedMigrationVersions($pdo)));
        if (array_keys($pending) !== array_keys($expected)) throw new RuntimeException('Комплект обновлений изменился до начала транзакции.');
        $pending = array_intersect_key($migrations, $pending);
        if (!appliedMigrationVersions($pdo)) {
            executeCurrentSchema($pdo);
            foreach ($seed['records'] as $kind => $records) foreach ($records as $record) saveRecord($kind, $record['id'], $record, $pdo);
            foreach ($seed['settings'] as $name => $settings) saveSettings($name, $settings, $pdo);
        } else {
            foreach ($pending as $version => $migration) {
                if ($onStep) $onStep($version, 'before');
                $migration['up']($pdo, $seed);
                if ($onStep) $onStep($version, 'after');
            }
            executeCurrentSchema($pdo);
        }
        validateCurrentMigrationSchema($pdo);
        foreach (array_keys($pending) as $version) recordMigrationVersion($version, $pdo);
        if ($onStep) $onStep(0, 'commit');
        $pdo->exec('COMMIT');
        $begun = false;
    } finally {
        if ($begun) $pdo->exec('ROLLBACK');
        $pdo->exec('PRAGMA foreign_keys=' . $foreignKeys);
    }
}

/** Вызывается только под эксклюзивной applicationLock, включая staging. */
function applyApplicationMigrations(string $source, bool $force = false, ?PDO $pdo = null, ?string $backupDirectory = null, bool $notify = true): array
{
    $live = $pdo === null;
    $pdo ??= database();
    $fingerprint = migrationAttemptFingerprint();
    $event = null;
    try {
        $pending = pendingApplicationMigrations($pdo);
        if (!$pending) return ['ok' => true, 'count' => 0];
        if ($live && !$force && ($failure = migrationEmergencyFailure($fingerprint))) return ['ok' => false, 'count' => 0, 'error' => $failure];
        initializeMigrationJournal($pdo);
        if ($live) { importLegacyMigrationHistory($pdo); importMigrationEmergency($pdo); }
        $state = migrationState($pdo);
        $unfinished = unfinishedMigrationEvent($pdo, $fingerprint);
        if (!$force && ((($state['fingerprint'] ?? '') === $fingerprint && in_array($state['status'], ['failed', 'started'], true)) || $unfinished)) {
            // Эксклюзивная блокировка уже получена: прежний владелец больше не работает.
            if ($unfinished) {
                cleanupMigrationPartials($backupDirectory ?? backupDirectory());
                $unfinished['status'] = 'failed';
                $unfinished['error'] = 'Предыдущий процесс обновления был прерван. Незавершённые изменения отменены.';
                $unfinished['changes'] = []; $unfinished['detected_at'] = date(DATE_ATOM);
                foreach ($unfinished['migrations'] as &$step) { $step['status'] = 'rolled_back'; $step['changes'] = []; }
                unset($step);
                appendMigrationEvent($unfinished, $pdo); appendMigrationSteps($pdo, $unfinished);
                updateMigrationState($pdo, $fingerprint, 'failed', $unfinished['id']);
                if ($notify && $live) queueMigrationNotification($unfinished);
            }
            if ($notify && $live && ($notification = pendingMigrationNotification($pdo))) queueMigrationNotification($notification);
            return ['ok' => false, 'count' => 0, 'error' => 'Предыдущее обновление не завершено. Исправьте файлы или нажмите «Повторить».'];
        }
        $seed = json_decode(file_get_contents(APP_ROOT . '/config/seed.json'), true, 512, JSON_THROW_ON_ERROR);
        $from = appliedMigrationVersions($pdo);
        if (!$from) {
            migrateDatabaseTransaction($pdo, $pending, $seed);
            if ($live) clearMigrationEmergency();
            return ['ok' => true, 'count' => count($pending)];
        }
        $started = hrtime(true);
        $event = ['id' => bin2hex(random_bytes(16)), 'started_at' => date(DATE_ATOM), 'source' => $source,
            'status' => 'started', 'backup' => '', 'failed_version' => null, 'fingerprint' => $fingerprint,
            'from_version' => max($from), 'to_version' => max(array_keys($pending)), 'changes' => [],
            'migrations' => array_values(array_map(fn (array $migration): array => array_intersect_key($migration, array_flip(['version', 'title', 'description'])), $pending))];
        appendMigrationEvent($event, $pdo);
        updateMigrationState($pdo, $fingerprint, 'started', $event['id']);
        $event['backup'] = basename(createMigrationBackup($pdo, max($from), $event['to_version'], $backupDirectory));
        appendMigrationEvent($event, $pdo);
        $before = migrationSchemaSnapshot($pdo);
        $stepBefore = []; $stepStarted = 0;
        migrateDatabaseTransaction($pdo, $pending, $seed, function (int $version, string $phase) use ($pdo, &$event, $before, &$stepBefore, &$stepStarted, $started, $fingerprint): void {
            if (migrationAttemptFingerprint() !== $fingerprint) throw new RuntimeException('Комплект файлов изменился во время обновления.');
            if ($phase === 'commit') {
                $event['status'] = 'success'; $event['failed_version'] = null;
                $event['changes'] = migrationSchemaChanges($before, migrationSchemaSnapshot($pdo));
                $event['finished_at'] = date(DATE_ATOM); $event['duration_ms'] = (int) ((hrtime(true) - $started) / 1000000);
                appendMigrationEvent($event, $pdo); appendMigrationSteps($pdo, $event);
                updateMigrationState($pdo, $fingerprint, 'success', '');
                return;
            }
            $index = array_search($version, array_column($event['migrations'], 'version'), true);
            if ($phase === 'before') {
                $event['failed_version'] = $version;
                $stepBefore = migrationSchemaSnapshot($pdo); $stepStarted = hrtime(true);
                $event['migrations'][$index]['started_at'] = date(DATE_ATOM);
            } else {
                $event['migrations'][$index]['changes'] = migrationSchemaChanges($stepBefore, migrationSchemaSnapshot($pdo));
                $event['migrations'][$index]['duration_ms'] = (int) ((hrtime(true) - $stepStarted) / 1000000);
                $event['migrations'][$index]['finished_at'] = date(DATE_ATOM);
                $event['migrations'][$index]['status'] = 'success';
            }
        });
        if ($live) clearMigrationEmergency();
        if ($notify && $live) queueMigrationNotification($event);
        return ['ok' => true, 'count' => count($pending), 'run_id' => $event['id']];
    } catch (Throwable $error) {
        $message = migrationErrorText($error);
        error_log('Database update: ' . $message);
        // Ошибка после успешного COMMIT не должна превращать применённый пакет в «откат».
        if ($event) {
            try {
                if (max(appliedMigrationVersions($pdo) ?: [0]) >= $event['to_version']) {
                    if ($notify && $live) queueMigrationNotification($event);
                    return ['ok' => true, 'count' => count($event['migrations']), 'run_id' => $event['id']];
                }
            } catch (Throwable) { /* Недоступная БД обрабатывается аварийным маркером ниже. */ }
        }
        if ($event) {
            $event['status'] = 'failed'; $event['error'] = $message; $event['changes'] = [];
            $event['finished_at'] = date(DATE_ATOM); $event['duration_ms'] = (int) ((hrtime(true) - $started) / 1000000);
            foreach ($event['migrations'] as &$step) {
                $step['attempted_changes'] = $step['changes'] ?? []; $step['changes'] = [];
                $step['status'] = $step['version'] === $event['failed_version'] ? 'failed' : (isset($step['status']) ? 'rolled_back' : 'skipped');
                if ($step['status'] === 'failed' && isset($stepStarted) && $stepStarted) {
                    $step['duration_ms'] = (int) ((hrtime(true) - $stepStarted) / 1000000);
                    $step['finished_at'] = date(DATE_ATOM);
                }
            }
            unset($step);
            try {
                $pdo->exec('BEGIN IMMEDIATE');
                appendMigrationEvent($event, $pdo); appendMigrationSteps($pdo, $event);
                updateMigrationState($pdo, $fingerprint, 'failed', $event['id']);
                $pdo->exec('COMMIT');
            } catch (Throwable $journalError) {
                try { $pdo->exec('ROLLBACK'); } catch (Throwable) { /* BEGIN мог не выполниться. */ }
                error_log('Migration journal: ' . migrationErrorText($journalError));
                if ($live) saveMigrationEmergency($fingerprint, $message, $event);
            }
            if ($notify && $live) queueMigrationNotification($event);
        } elseif ($live) {
            if (!migrationEmergencyFailure($fingerprint)) {
                saveMigrationEmergency($fingerprint, $message);
                if ($notify) queueMigrationNotification(['id' => bin2hex(random_bytes(16)), 'started_at' => date(DATE_ATOM), 'status' => 'failed', 'error' => $message, 'backup' => '', 'source' => $source, 'migrations' => []]);
            }
        }
        return ['ok' => false, 'count' => 0, 'error' => $message];
    }
}

function appendMigrationSteps(PDO $pdo, array $event): void
{
    foreach ($event['migrations'] as $step) {
        $row = array_merge($event, ['id' => $event['id'] . '-v' . $step['version'], 'run_id' => $event['id'], 'migrations' => [$step], 'started_at' => $step['started_at'] ?? $event['started_at'], 'finished_at' => $step['finished_at'] ?? $event['finished_at'] ?? null, 'duration_ms' => $step['duration_ms'] ?? null, 'changes' => $step['changes'] ?? [], 'status' => $step['status'] ?? $event['status']]);
        appendMigrationEvent($row, $pdo, 'step');
    }
}

function createMigrationBackup(PDO $pdo, int $from, int $to, ?string $directory = null): string
{
    $directory ??= backupDirectory();
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) throw new RuntimeException('Не удалось создать каталог копий.');
    cleanupMigrationPartials($directory);
    $path = $directory . '/before-migrate-v' . $from . '-to-v' . $to . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sqlite';
    try {
        databaseSnapshot($path . '.partial', $pdo);
        $copy = new PDO('sqlite:' . $path . '.partial', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $check = $copy->query('PRAGMA quick_check')->fetchColumn(); $copy = null;
        if ($check !== 'ok' || !rename($path . '.partial', $path)) throw new RuntimeException('Защитная копия не прошла проверку.');
    } finally {
        $copy = null;
        if (is_file($path . '.partial') && !unlink($path . '.partial')) error_log('Не удалось удалить незавершённый снимок миграции.');
    }
    $copies = glob($directory . '/before-migrate-*.sqlite') ?: [];
    usort($copies, fn (string $a, string $b): int => (filemtime($b) <=> filemtime($a)) ?: strcmp($b, $a));
    $others = array_values(array_filter($copies, fn (string $copy): bool => $copy !== $path));
    foreach (array_slice($others, 4) as $copy) if (!unlink($copy)) throw new RuntimeException('Не удалось удалить старую миграционную копию.');
    return $path;
}

/** Под эксклюзивной application.lock: активного владельца снимка уже нет. */
function cleanupMigrationPartials(string $directory): void
{
    $parent = realpath($directory);
    if ($parent === false) return;
    foreach (glob($directory . '/before-migrate-*.sqlite.partial') ?: [] as $partial) {
        $resolved = realpath($partial);
        if ($resolved && dirname($resolved) === $parent && backupFilenameAllowed(substr(basename($partial), 0, -8)) && !unlink($partial)) throw new RuntimeException('Не удалось удалить прерванный снимок.');
    }
}

function migrationErrorText(Throwable $error): string
{
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', mb_scrub($error->getMessage(), 'UTF-8'));
    $text = preg_replace('/\b(password|secret|authorization)\s*[:=]\s*\S+/i', '$1=[скрыто]', $text);
    return mb_substr($text, 0, 4000);
}

function migrationEmergencyFailure(string $fingerprint): string
{
    $path = appConfig('data_dir') . '/migration-failure.json';
    if (!is_file($path)) return '';
    $data = json_decode(file_get_contents($path), true);
    return ($data['fingerprint'] ?? '') === $fingerprint ? ($data['error'] ?? 'Обновление не завершено.') : '';
}

function saveMigrationEmergency(string $fingerprint, string $message, ?array $event = null): void
{
    $path = appConfig('data_dir') . '/migration-failure.json';
    $previous = is_file($path) ? json_decode(file_get_contents($path), true) : [];
    $bytes = json_encode(['fingerprint' => $fingerprint, 'error' => $message, 'event' => $event ?? $previous['event'] ?? null], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (file_put_contents($path . '.tmp', $bytes, LOCK_EX) !== strlen($bytes) || !rename($path . '.tmp', $path)) {
        error_log('Не удалось сохранить аварийный маркер обновления.');
        return;
    }
    chmod($path, 0600);
}

/** После восстановления записи переносим единственную аварийную попытку в основной журнал. */
function importMigrationEmergency(PDO $pdo): void
{
    $path = appConfig('data_dir') . '/migration-failure.json';
    if (!is_file($path)) return;
    $marker = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $event = $marker['event'] ?? null;
    if (!is_array($event)) return;
    $existing = migrationEventById($pdo, $event['id']);
    if (!$existing || $existing['status'] === 'started') {
        appendMigrationEvent($event, $pdo); appendMigrationSteps($pdo, $event);
        // Сетевая попытка могла пройти до отказа журнала: не создаём повторную доставку.
        setMigrationMailStatus($pdo, $event['id'], 'unknown', 'Результат письма не сохранён из-за ошибки записи журнала.');
    }
}

function clearMigrationEmergency(): void
{
    $path = appConfig('data_dir') . '/migration-failure.json';
    if (is_file($path) && !unlink($path)) error_log('Не удалось удалить аварийный маркер обновления.');
}

/** До любых запросов контроллера; возвращает блокировку обычного HTTP-запроса. */
function prepareMigrationRequest(): mixed
{
    global $applicationMigrationStatus;
    $applicationMigrationStatus = ['ok' => true];
    $exclusive = ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET';
    $lock = applicationLock($exclusive);
    try { $pending = pendingApplicationMigrations(); }
    catch (Throwable) { $pending = true; }
    if ($pending) {
        if (!$exclusive) { fclose($lock); $lock = applicationLock(true); }
        $applicationMigrationStatus = applyApplicationMigrations('http');
    }
    if ($applicationMigrationStatus['ok']) {
        // Если процесс умер после COMMIT, до shutdown, следующая страница отправит письмо.
        try { if ($notification = pendingMigrationNotification(database())) queueMigrationNotification($notification); }
        catch (Throwable $error) { error_log('Migration mail lookup: ' . migrationErrorText($error)); }
    }
    return $lock;
}

function migrationRequestReady(): bool
{
    global $applicationMigrationStatus;
    return $applicationMigrationStatus['ok'] ?? true;
}

/** CLI-писатель уже держит applicationLock(true). */
function requireCurrentDatabase(): void
{
    $result = applyApplicationMigrations('cli');
    if (!$result['ok']) throw new RuntimeException('База не обновлена. Откройте журнал обновлений.');
}
