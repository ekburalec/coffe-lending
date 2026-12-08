<?php
declare(strict_types=1);

function adminUpdatesController(): void
{
    requireAdmin();
    global $applicationMigrationStatus;
    $error = migrationRequestReady() ? '' : ($applicationMigrationStatus['error'] ?? 'База не обновлена.');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validCsrf()) {
            http_response_code(403);
            $error = 'Форма устарела. Обновите страницу.';
        } else {
            try {
                $result = applyApplicationMigrations('admin', true);
                $_SESSION['migration_notice'] = $result['ok']
                    ? ($result['count'] ? 'Обновление БД выполнено. Применено изменений: ' . $result['count'] . '.' : 'База данных уже обновлена.')
                    : 'Обновление не выполнено. Изменения этого запуска отменены. Подробности смотрите в журнале ниже.';
                redirect('/admin/updates');
            } catch (Throwable $exception) {
                error_log((string) $exception);
                http_response_code(500);
                $error = 'Не удалось завершить обновление или записать его результат. Проверьте журнал PHP, права записи и свободное место.';
            }
        }
    }
    $pending = [];
    $history = [];
    $applied = [];
    try {
        $applied = appliedMigrationVersions();
        $history = migrationHistory(max(1, (int) ($_GET['page'] ?? 1)));
        $pending = pendingApplicationMigrations();
    } catch (Throwable $exception) {
        error_log((string) $exception);
        $error = migrationErrorText($exception);
    }
    $notice = $_SESSION['migration_notice'] ?? '';
    unset($_SESSION['migration_notice']);
    $statuses = ['success' => 'Выполнено', 'failed' => 'Ошибка, изменения отменены', 'started' => 'Запуск прерван или результат не записан'];
    foreach ($history as &$event) {
        $event['status_label'] = $statuses[$event['status']] ?? 'Неизвестный результат';
        $versions = array_column($event['migrations'], 'version');
        $event['versions_label'] = $versions ? 'Версии файлов: ' . min($versions) . (min($versions) !== max($versions) ? '–' . max($versions) : '') : 'Список файлов не сохранён';
        $event['read_label'] = empty($event['read_at']) ? 'Не прочитано' : 'Прочитано: ' . date('d.m.Y H:i', strtotime($event['read_at']));
        $event['date'] = date('d.m.Y H:i:s', strtotime($event['finished_at'] ?? $event['started_at']));
        $event['backup_available'] = !empty($event['backup']) && backupFilenameAllowed($event['backup']) && is_file(backupDirectory() . '/' . $event['backup']);
    }
    unset($event);
    $codeVersion = 0;
    try { $codeVersion = count(applicationMigrations()); } catch (Throwable $exception) { $error = migrationErrorText($exception); }
    adminPage('Обновления', 'updates', compact('error', 'pending', 'history', 'applied', 'notice', 'codeVersion'));
}

function readAdminUpdatesController(): void
{
    requireAdmin();
    if (!validCsrf()) {
        http_response_code(403);
        adminPage('Форма устарела', 'migration-blocked');
        return;
    }
    $id = postText('run_id');
    if (preg_match('/^[a-f0-9]{32}$/D', $id)) readMigrationEvents(database(), $id);
    $return = postText('return_to');
    $routes = require APP_ROOT . '/config/routes.php';
    $path = parse_url($return, PHP_URL_PATH);
    if (!str_starts_with($return, '/admin') || preg_match('/[\r\n]/', $return) || !isset($routes['GET ' . $path])) $return = '/admin/updates';
    redirect($return);
}
