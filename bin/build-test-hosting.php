<?php
declare(strict_types=1);

// Отдельный комплект первой установки тестового HTTP-стенда. Обычный dist не меняется.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/build-php.php';

function copyTestHostingFiles(string $from, string $to, array $exclude = []): void
{
    if (!is_dir($to) && !mkdir($to, 0700, true)) throw new RuntimeException('Не удалось создать каталог комплекта.');
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($from) + 1));
        if (!$file->isFile() || in_array($relative, $exclude, true)) continue;
        $target = $to . '/' . $relative;
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
        if (!copy($file->getPathname(), $target)) throw new RuntimeException('Не удалось скопировать файл комплекта.');
    }
}

function testHostingZip(string $tree, string $path, callable $include, string $stripPrefix = ''): void
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException('Не удалось создать ZIP.');
    try {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file->isFile()) continue;
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($tree) + 1));
            if ($include($relative) && !$zip->addFile($file->getPathname(), substr($relative, strlen($stripPrefix)))) throw new RuntimeException('Не удалось добавить файл в ZIP.');
        }
        if (!$zip->close()) throw new RuntimeException('Не удалось завершить ZIP.');
        chmod($path, 0600);
    } catch (Throwable $error) { $zip->close(); throw $error; }
}

try {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Для комплекта требуется расширение ZIP.');
    $url = rtrim($argv[1] ?? '', '/');
    if (!preg_match('~^https?://([a-z0-9][a-z0-9.-]*\.[a-z]{2,})$~D', $url, $match)) throw new RuntimeException('Укажите HTTP- или HTTPS-адрес тестового сайта без пути.');
    $host = $match[1];
    $root = dirname(__DIR__);
    date_default_timezone_set('Asia/Yekaterinburg');
    $output = $root . '/var/releases/test-hosting-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $source = $output . '/.source'; $tree = $output . '/files';
    mkdir($source, 0700, true); mkdir($tree, 0700, true);
    foreach (['app', 'templates', 'config', 'assets', 'bin', 'deploy', 'licenses'] as $directory) {
        copyTestHostingFiles($root . '/' . $directory, $source . '/' . $directory, $directory === 'config' ? ['mail.php', 'mail.php.tmp', 'test-site.php', 'migration-release.php', 'release.php', 'assets.php'] : []);
    }
    foreach (['index.php', 'router.php', 'manifest.webmanifest'] as $file) copy($root . '/' . $file, $source . '/' . $file);
    file_put_contents($source . '/config/deploy.php', "<?php\nreturn " . var_export(['site_url' => $url, 'noindex' => true], true) . ";\n");
    $isolated = array_merge(getenv(), ['APP_MIGRATION_MAIL' => '0', 'APP_MAIL_CONFIG' => $output . '/no-mail.php']);
    runBuildProcess([PHP_BINARY, $source . '/bin/build-dist.php'], $source, $isolated);
    copyTestHostingFiles($source . '/dist', $tree . '/public_html');
    file_put_contents($tree . '/public_html/config/admin.php', "<?php\nreturn " . var_export(['site_url' => $url, 'noindex' => true, 'test_host' => $host, 'data_dir' => 'data', 'upload_dir' => 'uploads'], true) . ";\n");
    file_put_contents($tree . '/public_html/config/deploy.php', "<?php\n\$installation = require __DIR__ . '/admin.php';\nreturn ['site_url' => \$installation['site_url'], 'noindex' => \$installation['noindex']];\n");
    file_put_contents($tree . '/public_html/config/test-site.php', "<?php\n\$installation = require __DIR__ . '/admin.php';\nreturn ['host' => \$installation['test_host']];\n");
    $snapshot = <<<'PHP'
require $argv[1] . '/app/core/bootstrap.php';
$lock = applicationLock(true);
$data = appConfig('data_dir');
if (!is_file($data . '/site.sqlite')) throw new RuntimeException('Локальная рабочая база не найдена.');
$destination = $argv[2] . '/public_html/data';
$uploads = $argv[2] . '/public_html/uploads';
mkdir($destination, 0700, true);
mkdir($uploads, 0700, true);
$before = hash_file('sha256', $data . '/site.sqlite');
$read = new PDO('sqlite:' . $data . '/site.sqlite', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
databaseSnapshot($destination . '/site.sqlite', $read);
$media = appConfig('upload_dir');
if (is_dir($media)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($media, FilesystemIterator::SKIP_DOTS)) as $file) if ($file->isFile()) {
    $relative = substr($file->getPathname(), strlen($media) + 1);
    $target = $uploads . '/' . $relative;
    if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
    if (!copy($file->getPathname(), $target)) throw new RuntimeException('Не удалось скопировать фотографию.');
}
if ($before !== hash_file('sha256', $data . '/site.sqlite')) throw new RuntimeException('Исходная база изменилась во время снимка.');
PHP;
    runBuildProcess([PHP_BINARY, '-r', $snapshot, $root, $tree], $root, getenv());
    // Удаляем заказы и ограничения попыток только из передаваемой тестовой копии.
    $prepare = <<<'PHP'
require 'app/core/bootstrap.php';
$lock = applicationLock(true);
$pdo = database(); $pdo->beginTransaction();
try {
    foreach (['order_mail_queue','order_events','order_items','orders','order_attempts','login_attempts'] as $table) if (migrationTableExists($pdo, $table)) $pdo->exec('DELETE FROM ' . migrationIdentifier($table));
    if (migrationTableExists($pdo, 'sqlite_sequence')) $pdo->exec("DELETE FROM sqlite_sequence WHERE name IN ('orders','order_items','order_events','order_mail_queue')");
    $settings = getSettings('orders'); $settings['enabled']=1; $settings['local_demo']=1; saveSettings('orders',$settings);
    if ((int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() !== 1) throw new RuntimeException('В исходной базе должен быть один администратор.');
    $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack(); throw $e; }
$account=adminAccount(); echo json_encode(['argon'=>str_starts_with($account['password_hash'],'$argon2')],JSON_THROW_ON_ERROR);
PHP;
    $env = array_merge($isolated, ['APP_DATA_DIR' => $tree . '/public_html/data', 'APP_UPLOAD_DIR' => $tree . '/public_html/uploads', 'APP_MAIL_CONFIG' => $tree . '/public_html/data/mail.php']);
    $account = json_decode(runBuildProcess([PHP_BINARY, '-r', $prepare], $tree . '/public_html', $env), true, 512, JSON_THROW_ON_ERROR);
    runBuildProcess([PHP_BINARY, 'bin/migrate.php'], $tree . '/public_html', $env);
    // Рабочие БД могут ссылаться на статические фото, уже не используемые seed.
    copyTestHostingFiles($root . '/assets/img', $tree . '/public_html/assets/img');
    $check = file_get_contents(__DIR__ . '/test-hosting-check.tpl');
    file_put_contents($tree . '/public_html/hosting-check.php', str_replace('__NEEDS_ARGON__', $account['argon'] ? 'true' : 'false', $check));
    foreach (['data', 'uploads'] as $directory) file_put_contents($tree . '/public_html/' . $directory . '/.htaccess', "Require all denied\n");
    $initial = ['public_html/config/admin.php', 'public_html/data/site.sqlite'];
    testHostingZip($tree, $output . '/01-site.zip', fn (string $path): bool => str_starts_with($path, 'public_html/') && !in_array($path, $initial, true) && (!str_starts_with($path, 'public_html/data/') || $path === 'public_html/data/.htaccess'), 'public_html/');
    testHostingZip($tree, $output . '/02-initial-data.zip', fn (string $path): bool => in_array($path, $initial, true), 'public_html/');
    $instructions = file_get_contents(__DIR__ . '/test-hosting-upload.txt');
    file_put_contents($output . '/UPLOAD.txt', str_replace(['__HOST__', '__URL__'], [$host, $url], $instructions));
    echo "Тестовый комплект готов: {$output}\nОба ZIP распаковываются прямо в public_html.\n01-site.zip — сайт и фото; 02-initial-data.zip — config/admin.php и data/site.sqlite.\nИсходная БД и текущий dist не изменены.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Комплект не создан: ' . $error->getMessage() . "\n");
    exit(1);
}
