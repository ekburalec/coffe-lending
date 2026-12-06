<?php
declare(strict_types=1);

/** Уведомление выполняется после контроллера/CLI и освобождения его блокировки. */
function queueMigrationNotification(array $event): void
{
    static $registered = false;
    global $migrationNotifications;
    $migrationNotifications[$event['id']] = $event;
    if ($registered) return;
    $registered = true;
    register_shutdown_function(function (): void {
        global $applicationLock, $migrationNotifications;
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        if (is_resource($applicationLock)) { fclose($applicationLock); $applicationLock = null; }
        if (PHP_SAPI !== 'cli' && function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        foreach ($migrationNotifications ?? [] as $event) {
            try { sendMigrationNotification($event); }
            catch (Throwable $error) { error_log('Migration mail: ' . migrationErrorText($error)); }
        }
    });
}

function sendMigrationNotification(array $event): void
{
    $lock = applicationLock(true);
    try {
        $stored = migrationEventById(database(), $event['id']);
        if ($stored && $stored['mail_status'] !== 'pending') return;
        if ($stored) { $event = $stored; setMigrationMailStatus(database(), $event['id'], 'sending'); }
    } finally { closeDatabase(); fclose($lock); }
    $status = 'sent'; $message = '';
    try {
        $configured = is_file(mailConfigPath()) || is_file(appConfig('data_dir') . '/smtp.json');
        $config = smtpSettings();
        if (getenv('APP_MIGRATION_MAIL') === '0' || !$configured || !filter_var($config['manager'], FILTER_VALIDATE_EMAIL) || str_ends_with($config['manager'], '@example.test')) {
            $status = 'not_configured';
            $message = 'Служебная почта не настроена или отключена в проверочном окружении.';
        } else {
            $deploy = require APP_ROOT . '/config/deploy.php';
            $base = $deploy['site_url'] ?? '';
            $url = filter_var($base, FILTER_VALIDATE_URL) && preg_match('~^https?://~', $base) ? rtrim($base, '/') . '/admin/updates' : '/admin/updates (домен не задан)';
            ob_start();
            try { render('mail/migration-result', ['event' => $event, 'journalUrl' => $url]); $body = ob_get_contents(); }
            finally { ob_end_clean(); }
            sendSmtpMail($config, $config['manager'], ($event['status'] === 'success' ? 'База обновлена' : 'Ошибка обновления базы') . ' — Вкусный повод', $body, 15);
        }
    } catch (Throwable $error) {
        $status = 'failed'; $message = migrationErrorText($error);
    }
    if ($status !== 'sent') error_log('Migration mail ' . $event['id'] . ': ' . $message);
    $lock = applicationLock(true);
    try { if (migrationEventById(database(), $event['id'])) setMigrationMailStatus(database(), $event['id'], $status, $message); }
    finally { closeDatabase(); fclose($lock); }
}
