<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/app/core/bootstrap.php';
$applicationLock = applicationLock(true);
$result = applyApplicationMigrations('cli', in_array('--retry', $argv, true));
if (!$result['ok']) {
    fwrite(STDERR, "Обновление не выполнено. Проверьте журнал обновлений и журнал PHP.\n");
    exit(1);
}
echo "Миграции выполнены. Существующие данные сохранены.\n";
