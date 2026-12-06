<?php
declare(strict_types=1);

return [
    'version' => 2,
    'title' => 'Раздел отзывов',
    'description' => 'Добавлен пункт навигации «Отзывы».',
    'up' => function (PDO $pdo, array $seed): void {
        if (!migrationTableExists($pdo, 'records')) return;
        $links = listRecords('navigation', false, $pdo);
        $reviewLink = null;
        foreach ($links as $link) if ($link['target'] === '#reviews') { $reviewLink = $link; break; }
        $reviewLink ??= ['id' => 'nav-reviews', 'target' => '#reviews', 'sort_order' => $links ? max(array_column($links, 'sort_order')) + 1 : 0];
        $reviewLink['name'] = 'Отзывы';
        $reviewLink['visible'] = 1;
        saveRecord('navigation', $reviewLink['id'], $reviewLink, $pdo);
    },
];
