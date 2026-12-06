<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;
$required = ['pdo_sqlite', 'dom', 'mbstring', 'fileinfo', 'gd', 'zip', 'openssl'];
$missing = array_filter($required, fn (string $name): bool => !extension_loaded($name));
if (version_compare(PHP_VERSION, '8.2', '<') || $missing || !function_exists('imagewebp')) {
    fwrite(STDERR, 'Нужен PHP 8.2+ с WebP. Отсутствуют расширения: ' . implode(', ', $missing) . "\n");
    exit(1);
}
require dirname(__DIR__) . '/app/core/bootstrap.php';
$applicationLock = applicationLock(false);
echo 'PHP: ' . PHP_VERSION . "\nДанные: " . appConfig('data_dir') . "\nФото: " . appConfig('upload_dir') . "\n";
if (!is_file(appConfig('data_dir') . '/site.sqlite')) {
    fwrite(STDERR, "База ещё не создана. Первый запрос к сайту создаст её.\n");
    exit(1);
}
database()->exec('PRAGMA query_only=ON');
echo 'SQLite: ' . database()->query('SELECT sqlite_version()')->fetchColumn() . "\n";
$versions = appliedMigrationVersions();
echo 'Миграция БД: ' . ($versions ? max($versions) : 0) . "\n";
try {
    echo 'Версия кода: ' . count(applicationMigrations()) . "\n";
    if (pendingApplicationMigrations()) { fwrite(STDERR, "База ожидает обновления. Откройте сайт или журнал миграций.\n"); exit(1); }
} catch (Throwable $error) { fwrite(STDERR, migrationErrorText($error) . "\n"); exit(1); }

$admin = adminAccount();
echo 'Администратор: ' . ($admin ? 'создан' : 'не создан; выполните bin/create-admin.php') . "\n";
if ($admin && !password_get_info($admin['password_hash'])['algo']) {
    fwrite(STDERR, "Алгоритм сохранённого пароля недоступен в этой сборке PHP. Проверьте поддержку Argon2id до переноса аккаунта.\n");
    exit(1);
}
echo 'Новые пароли: ' . (hasArgonPasswords() ? 'Argon2id' : 'bcrypt, предел 72 байта') . "; " . newPasswordHint() . "\n";
echo "Проверка окружения пройдена.\n";
