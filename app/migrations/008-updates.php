<?php
declare(strict_types=1);

return [
    'version' => 8,
    'title' => 'Автоматические обновления',
    'description' => 'Подключены автоматическое применение обновлений и журнал; добавлены отсутствующие фиксированные поля контента, фото и графика.',
    'up' => function (PDO $pdo, array $seed): void {
        if (!migrationTableExists($pdo, 'records')) return;
        foreach (['content', 'images', 'hours'] as $kind) {
            foreach ($seed['records'][$kind] as $record) {
                if (!findRecord($kind, $record['id'], $pdo)) saveRecord($kind, $record['id'], $record, $pdo);
            }
        }
    },
];
