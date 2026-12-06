<?php
declare(strict_types=1);

return [
    'version' => 5,
    'title' => 'Название раздела контактов',
    'description' => 'Исходный пункт «Контакты» переименован в «Как добраться».',
    'up' => function (PDO $pdo, array $seed): void {
        if (!migrationTableExists($pdo, 'records')) return;
        foreach (listRecords('navigation', false, $pdo) as $link) {
            if ($link['target'] === '#contacts' && $link['name'] === 'Контакты') {
                $link['name'] = 'Как добраться'; saveRecord('navigation', $link['id'], $link, $pdo);
            }
        }
    },
];
