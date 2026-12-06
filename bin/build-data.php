<?php
declare(strict_types=1);

// Полная копия данных только по явному флагу --with-data для локальной проверки.
function buildDataDist(string $root, string $dist): void
{
    $script = <<<'PHP'
require 'app/core/bootstrap.php';
$lock = applicationLock(true);
if (!is_file(appConfig('data_dir') . '/site.sqlite')) throw new RuntimeException('Рабочая база не найдена.');
$destination = APP_ROOT . '/dist/var';
mkdir($destination, 0700, true);
databaseSnapshot($destination . '/site.sqlite');
$media = appConfig('upload_dir');
if (is_dir($media)) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($media, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) if ($file->isFile()) {
        $relative = substr($file->getPathname(), strlen($media) + 1);
        $target = $destination . '/media/' . $relative;
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
        if (!copy($file->getPathname(), $target)) throw new RuntimeException('Не удалось скопировать фотографию.');
    }
}
PHP;
    runBuildProcess([PHP_BINARY, '-r', $script], $root, getenv());
    // Рабочая редакция может ссылаться на статические фотографии вне seed.
    $images = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/assets/img', FilesystemIterator::SKIP_DOTS));
    foreach ($images as $file) if ($file->isFile()) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        writeDistFile($dist, $relative, file_get_contents($file->getPathname()));
    }
    // Локальная редакция использует dist/var и разрешённый локальный тестовый приём.
    unlink($dist . '/config/release.php');
    writeDistFile($dist, 'var/.htaccess', "Require all denied\n");
    writeDistFile($dist, 'config/mail.php', "<?php\nreturn ['enabled' => false];\n");
    writeDistFile($dist, 'README.md', "# Локальная копия сайта\n\nПолная текущая база: var/site.sqlite. Загруженные фото: var/media.\nАккаунт администратора, контент и заказы сохранены из рабочей базы.\nСессии, отдельные файловые журналы, старые архивы и SMTP-пароли не копируются. SQL-журнал миграций входит в SQLite, если он уже существует. Отправка писем отключена.\n\nЗапуск из этой папки: `php -S localhost:8090 router.php`.\nТребуется PHP 8.2+ с pdo_sqlite, DOM, mbstring, fileinfo, GD/WebP, ZIP и OpenSSL.\nСайт: http://localhost:8090. Админка: http://localhost:8090/admin.\nЛогин и пароль прежние. Не запускайте index.php двойным щелчком.\n\nЭта копия предназначена для локальной проверки; обычная сборка для хостинга\nсоздаётся без базы командой php bin/build-dist.php.\n");
}
