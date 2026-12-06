<?php
declare(strict_types=1);

return [
    'version' => 7,
    'title' => 'Ссылка самовывоза',
    'description' => 'Исходная подпись ссылки самовывоза изменена на «Как нас найти».',
    'up' => function (PDO $pdo, array $seed): void {
        if (!migrationTableExists($pdo, 'records')) return;
        $record = findRecord('content', 'copy-39', $pdo);
        if ($record && in_array($record['text'], ['Выбрать напитки и десерты', 'Выбрать десерты'], true) && ($record['format'] ?? 'text') !== 'inline') {
            $record['text'] = 'Как нас найти';
            $record['label'] = 'delivery: Как нас найти';
            saveRecord('content', 'copy-39', $record, $pdo);
        }
    },
];
