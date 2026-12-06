<?php
declare(strict_types=1);

return [
    'version' => 4,
    'title' => 'Фасовки зёрен',
    'description' => 'Добавлены отсутствующие начальные товары зёрен 250, 500 и 1000 г.',
    'up' => function (PDO $pdo, array $seed): void {
        if (!migrationTableExists($pdo, 'records')) return;
        if (!findRecord('categories', 'beans', $pdo)) saveRecord('categories', 'beans', ['name' => 'Кофе в зёрнах', 'sort_order' => 100, 'visible' => 1], $pdo);
        foreach ($seed['records']['products'] as $product) {
            if (($product['category'] ?? '') === 'beans' && !findRecord('products', $product['id'], $pdo)) saveRecord('products', $product['id'], $product, $pdo);
        }
    },
];
