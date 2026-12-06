<?php
declare(strict_types=1);

return [
    'version' => 3,
    'title' => 'Оформление заказов',
    'description' => 'Созданы таблицы заказов, добавлены категории зёрен и мерча; обновлены исходные тексты оформления и демо-тариф.',
    'up' => function (PDO $pdo, array $seed): void {
        if (!migrationTableExists($pdo, 'records')) return;
        foreach (['beans' => 'Кофе в зёрнах', 'merch' => 'Мерч'] as $id => $name) {
            if (!findRecord('categories', $id, $pdo)) saveRecord('categories', $id, ['name' => $name, 'sort_order' => 100, 'visible' => 1], $pdo);
        }
        $textUpdates = [
            'copy-13' => ['Выбирайте позиции и смотрите итоговую сумму. Состав заказа не отправляется в кофейню.', 'Выберите товары, проверьте сумму и перейдите к оформлению заказа.'],
            'copy-38' => ['Время указано ориентировочно. На сайте доступен только просмотр состава заказа, без отправки и оплаты.', 'Время указано ориентировочно. Состав, адрес и получение подтвердит менеджер. Онлайн-оплаты нет.'],
        ];
        foreach ($textUpdates as $id => [$old, $new]) {
            $record = findRecord('content', $id, $pdo);
            if ($record && $record['text'] === $old) { $record['text'] = $new; $record['label'] = $new; saveRecord('content', $id, $record, $pdo); }
        }
        $faq = findRecord('faq', 'faq-5', $pdo);
        if ($faq && str_starts_with($faq['answer'], 'Нет. Здесь можно выбрать позиции')) {
            $faq['question'] = 'Как оформить заказ и оплатить?';
            $faq['answer'] = 'Выберите товары и получение, заполните контакты и оформите заказ. Менеджер подтвердит детали и согласует способ расчёта. Онлайн-оплаты нет.';
            saveRecord('faq', 'faq-5', $faq, $pdo);
        }
        $delivery = getSettings('delivery', $pdo);
        if (($delivery['fee'] ?? null) === 150 && ($delivery['zone'] ?? '') === 'В радиусе 3 км от кофейни') {
            $delivery['fee'] = 200;
            $delivery['zone'] = 'Екатеринбург. Адрес подтвердит менеджер';
            saveSettings('delivery', $delivery, $pdo);
        }
    },
];
