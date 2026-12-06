<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="description" content="Подтверждение и состав заказа в кофейне Вкусный повод"><title>Заказ <?= $order['status'] === 'cancelled' ? 'отменён' : 'получен' ?> — Вкусный повод</title><link rel="icon" href="/assets/icons/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="<?= e(assetUrl('assets/css/main.css')) ?>"></head>
<body><main class="checkout" id="main">
    <?php if ($testSite): ?><p class="checkout__notice" role="status">Это тестовый заказ. Покупка и доставка не выполняются.</p><?php endif; ?>
    <h1>Заказ <?= e($order['number']) ?> <?= $order['status'] === 'cancelled' ? 'отменён' : 'получен' ?></h1>
    <p class="checkout__notice" role="status">Статус заявки: <strong><?= e($publicStatus) ?></strong>.</p>
    <?php if ($order['status'] === 'cancelled'): ?><p>Заказ отменён. Сводка сохранена ниже.</p><?php else: ?><p>Заявка передана менеджеру. Он свяжется с вами, чтобы подтвердить состав и получение. Онлайн-оплаты нет.</p><?php endif; ?>
    <?php if ($cancelError !== ''): ?><p class="checkout__error" role="alert"><?= e($cancelError) ?></p><?php endif; ?>
    <section id="order-summary" aria-labelledby="order-summary-title">
        <h2 id="order-summary-title">Ваш заказ</h2>
        <ul class="checkout__summary-items"><?php foreach ($order['items'] as $item): ?><li><strong><?= e($item['name']) ?></strong> · <?= e($item['portion']) ?> × <?= e($item['quantity']) ?> — <?= e(rubles($item['price'] * $item['quantity'])) ?><?php if ($item['comment'] !== ''): ?><p>Пожелание: <?= e($item['comment']) ?></p><?php endif; ?></li><?php endforeach; ?></ul>
        <dl class="checkout__receipt">
            <div><dt>Получение</dt><dd><?= $order['receiving'] === 'pickup' ? 'Самовывоз' : 'Доставка' ?></dd></div>
            <div><dt>Адрес</dt><dd><?= e($address) ?></dd></div>
            <div><dt>Время</dt><dd><?= e($receivingTime) ?><?php if ($order['status'] !== 'cancelled'): ?>. Время подтверждает менеджер.<?php endif; ?></dd></div>
            <div><dt>Имя</dt><dd><?= e(trim(($order['customer']['first_name'] ?? '') . ' ' . ($order['customer']['last_name'] ?? ''))) ?></dd></div>
            <div><dt>Телефон</dt><dd><?= e($order['customer']['phone'] ?? '') ?></dd></div>
            <?php if (!empty($order['customer']['email'])): ?><div><dt>Электронная почта</dt><dd><?= e($order['customer']['email']) ?></dd></div><?php endif; ?>
            <?php if (!empty($order['customer']['comment'])): ?><div><dt>Комментарий</dt><dd><?= e($order['customer']['comment']) ?></dd></div><?php endif; ?>
            <div><dt>Товары</dt><dd><?= e(rubles($order['subtotal'])) ?></dd></div>
            <div><dt>Доставка</dt><dd><?= e(rubles($order['delivery_fee'])) ?></dd></div>
            <div class="checkout__total"><dt>Итого</dt><dd><?= e(rubles($order['total'])) ?></dd></div>
        </dl>
    </section>
    <?php if ($canCancel): ?><p>Самостоятельная отмена доступна, пока менеджер не начал работу с заказом.</p><?php endif; ?>
    <?php if ($contactToCancel): ?><p class="checkout__notice">Для отмены свяжитесь с кофейней: <a href="<?= e($contactPhoneHref) ?>"><?= e($contactPhone) ?></a>.</p><?php endif; ?>
    <div class="checkout__actions">
    <?php if ($canCancel): ?>
        <button class="btn btn--secondary" type="button" data-customer-cancel-open aria-haspopup="dialog" aria-controls="customer-cancel-dialog" hidden>Отменить заказ</button>
        <details class="checkout__cancel-fallback" data-customer-cancel-fallback <?= $cancelError !== '' ? 'open' : '' ?>><summary class="btn btn--secondary">Отменить заказ</summary><?php $cancelPrefix = 'customer-cancel-fallback'; require __DIR__ . '/partials/customer-cancel-form.tpl'; ?></details>
        <dialog class="checkout__cancel-dialog" id="customer-cancel-dialog" data-customer-cancel data-cancel-error="<?= $cancelError !== '' ? '1' : '0' ?>" aria-labelledby="customer-cancel-title">
            <h2 id="customer-cancel-title">Отменить заказ <?= e($order['number']) ?>?</h2>
            <p>Укажите причину и подтвердите отмену. Заказ останется в истории.</p>
            <?php $cancelPrefix = 'customer-cancel-dialog'; require __DIR__ . '/partials/customer-cancel-form.tpl'; ?>
            <button class="btn btn--secondary" type="button" data-customer-cancel-close>Не отменять</button>
        </dialog>
    <?php endif; ?>
        <a class="btn btn--primary" href="/">Вернуться в кофейню</a>
    </div>
    <script type="module" src="<?= e(assetUrl('assets/js/main.js')) ?>"></script>
</main></body></html>
