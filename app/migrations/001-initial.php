<?php
declare(strict_types=1);

return [
    'version' => 1,
    'title' => 'Начальная установка',
    'description' => 'Созданы основные таблицы и загружены начальные данные.',
    'up' => function (PDO $pdo, array $seed): void {
        foreach ($seed['records'] as $kind => $records) {
            foreach ($records as $record) saveRecord($kind, $record['id'], $record, $pdo);
        }
        foreach ($seed['settings'] as $name => $data) saveSettings($name, $data, $pdo);
    },
];
