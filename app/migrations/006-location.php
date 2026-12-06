<?php
declare(strict_types=1);

return [
    'version' => 6,
    'title' => 'Тексты о кофейне и ссылка на карту',
    'description' => 'Обновлены исходные тексты о пространстве и якорь раздела «Как добраться».',
    'up' => function (PDO $pdo, array $seed): void {
        if (!migrationTableExists($pdo, 'records')) return;
        $textUpdates = [
            'copy-31' => ['Место для паузы и встреч', 'Кофейня для встреч и работы'],
            'copy-32' => ['Забегайте за кофе с собой или выбирайте столик и оставайтесь. Можно поговорить с друзьями, выпить чай вдвоём или устроиться с ноутбуком.', 'Встречайтесь с друзьями за кофе или устраивайтесь с ноутбуком.'],
            'copy-33' => ['Для работы есть общий стол с розетками и Wi-Fi. Для разговоров и встреч есть отдельные столики.', 'Для работы есть общий стол, для разговоров и встреч есть отдельные столики.'],
        ];
        foreach ($textUpdates as $id => [$old, $new]) {
            $record = findRecord('content', $id, $pdo);
            if ($record && $record['text'] === $old && ($record['format'] ?? 'text') !== 'inline') {
                $record['text'] = $new;
                saveRecord('content', $id, $record, $pdo);
            }
        }
        foreach (listRecords('navigation', false, $pdo) as $link) {
            if ($link['target'] === '#contacts' && $link['name'] === 'Как добраться') {
                $link['target'] = '#location';
                saveRecord('navigation', $link['id'], $link, $pdo);
            }
        }
    },
];
