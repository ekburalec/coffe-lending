<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="description" content="Подтверждение и состав заказа в кофейне Вкусный повод"><title>Заказ получен — Вкусный повод</title><link rel="icon" href="/assets/icons/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="<?= e(assetUrl('assets/css/main.css')) ?>"></head>
<body><main class="checkout" id="main">
    <h1>Заказ <?= e($order['number']) ?> получен</h1>
    <p class="checkout__notice" role="status">Статус заявки: <strong><?= e($publicStatus) ?></strong>.</p>
    <p>Заявка передана менеджеру. Он свяжется с вами, чтобы подтвердить состав и получение. Онлайн-оплаты нет.</p>
    <section id="order-summary" aria-labelledby="order-summary-title">
        <h2 id="order-summary-title">Ваш заказ</h2>
        <ul class="checkout__summary-items"><?php foreach ($order['items'] as $item): ?><li><strong><?= e($item['name']) ?></strong> · <?= e($item['portion']) ?> × <?= e($item['quantity']) ?> — <?= e(rubles($item['price'] * $item['quantity'])) ?><?php if ($item['comment'] !== ''): ?><p>Пожелание: <?= e($item['comment']) ?></p><?php endif; ?></li><?php endforeach; ?></ul>
        <dl class="checkout__receipt">
            <div><dt>Получение</dt><dd><?= $order['receiving'] === 'pickup' ? 'Самовывоз' : 'Доставка' ?></dd></div>
            <div><dt>Адрес</dt><dd><?= e($address) ?></dd></div>
            <div><dt>Время</dt><dd><?= e($receivingTime) ?>. Время подтверждает менеджер.</dd></div>
            <div><dt>Имя</dt><dd><?= e(trim(($order['customer']['first_name'] ?? '') . ' ' . ($order['customer']['last_name'] ?? ''))) ?></dd></div>
            <div><dt>Телефон</dt><dd><?= e($order['customer']['phone'] ?? '') ?></dd></div>
            <?php if (!empty($order['customer']['email'])): ?><div><dt>Электронная почта</dt><dd><?= e($order['customer']['email']) ?></dd></div><?php endif; ?>
            <?php if (!empty($order['customer']['comment'])): ?><div><dt>Комментарий</dt><dd><?= e($order['customer']['comment']) ?></dd></div><?php endif; ?>
            <div><dt>Товары</dt><dd><?= e(rubles($order['subtotal'])) ?></dd></div>
            <div><dt>Доставка</dt><dd><?= e(rubles($order['delivery_fee'])) ?></dd></div>
            <div class="checkout__total"><dt>Итого</dt><dd><?= e(rubles($order['total'])) ?></dd></div>
        </dl>
    </section>
    <a class="btn btn--primary" href="/">Вернуться в кофейню</a>
</main></body></html>
