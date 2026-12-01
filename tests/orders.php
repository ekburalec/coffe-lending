<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/core/bootstrap.php';
function checkOrder(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$q = orderQuote(['americano' => 2], 'pickup');
checkOrder($q['subtotal'] === 380 && $q['fee'] === 0, 'Server quote');
[$customer, $errors] = validateOrderCustomer(['first_name' => 'Тест', 'phone' => '+7 900 123-45-67'], 'pickup');
checkOrder(!$errors, 'Optional customer fields');
$key = bin2hex(random_bytes(32));
$order = insertOrder($customer, $q, 'pickup', $key);
checkOrder(insertOrder($customer, $q, 'pickup', $key)['id'] === $order['id'], 'Idempotency');
changeOrderStatus($order, 'contacted');
try { changeOrderStatus($order, 'contacted'); throw new RuntimeException('No conflict'); } catch (DomainException $expected) {}
$order = findOrder((int) $order['id']);
try { changeOrderStatus($order, 'cancelled'); throw new RuntimeException('Cancellation without reason'); } catch (InvalidArgumentException $expected) {}
try { changeOrderStatus($order, 'courier'); throw new RuntimeException('Wrong receiving path'); } catch (InvalidArgumentException $expected) {}
changeOrderStatus($order, 'cancelled', 'Тестовая отмена');
checkOrder(findOrder((int) $order['id'])['status'] === 'cancelled', 'Cancellation');
try { orderQuote(['americano' => -1], 'pickup'); throw new RuntimeException('Negative quantity'); } catch (InvalidArgumentException $expected) {}
echo "PASS: quotes, validation, idempotency, conflicts, statuses, quantities\n";

// Реальные часы и исключения проверяем с явным временем, независимо от запуска теста.
$now = new DateTimeImmutable('2026-11-28 12:00:00');
orderAcceptsTime('', false, $now);
try { orderAcceptsTime('2026-11-29T12:00', false, $now); throw new RuntimeException('Prepared future time accepted'); } catch (InvalidArgumentException $expected) {}
orderAcceptsTime('2026-11-29T12:00', true, $now);
try { orderAcceptsTime('2026-11-29T03:00', true, $now); throw new RuntimeException('Closed hours accepted'); } catch (InvalidArgumentException $expected) {}
$product = findRecord('products', 'americano');
$snapshot = $product;
$product['price'] = 999;
saveRecord('products', 'americano', $product);
$freshQuote = orderQuote(['americano' => 2], 'pickup');
checkOrder($freshQuote['fingerprint'] !== $q['fingerprint'], 'Price change invalidates confirmation');
$oldQuote = orderQuote(['americano' => 3], 'pickup', [], $order);
checkOrder($oldQuote['items'][0]['price'] === 190, 'Manager preserves old price');
$product['order_type'] = 'beans';
saveRecord('products', 'americano', $product);
checkOrder(orderQuote(['americano' => 1], 'pickup')['scheduled_allowed'], 'Beans scheduling');
checkOrder(!orderQuote(['americano' => 1, 'cappuccino' => 1], 'pickup')['scheduled_allowed'], 'Mixed cart immediate');
saveRecord('products', 'americano', $snapshot);
[$deliveryCustomer, $deliveryErrors] = validateOrderCustomer(['first_name' => 'Тест', 'phone' => '+79001234567'], 'delivery');
checkOrder(isset($deliveryErrors['street'], $deliveryErrors['house']), 'Delivery requires address');
try { orderQuote(['americano' => 0], 'pickup'); throw new RuntimeException('Empty order accepted'); } catch (InvalidArgumentException $expected) {}
checkOrder(str_starts_with(orderMailDate('2026-11-14T09:00'), 'Сб, 14 ноября 2026, 09:00'), 'Absolute mail date');
echo "PASS: hours, future dates, closed hours, changed prices, snapshots, beans, mixed cart, address\n";

$settingsBefore = orderSettings();
saveSettings('orders', array_merge($settingsBefore, ['cutoff' => 0, 'local_demo' => 1, 'enabled' => 1]));
orderAcceptsTime('', false, new DateTimeImmutable('2026-11-29 23:59:59'));
try { orderAcceptsTime('', false, new DateTimeImmutable('2026-11-30 00:00:00')); throw new RuntimeException('Accepted after closing'); } catch (InvalidArgumentException $expected) {}
try { orderAcceptsTime('2026-11-30T12:00', true, new DateTimeImmutable('2026-11-30 00:00:00')); throw new RuntimeException('Scheduled application accepted after closing'); } catch (InvalidArgumentException $expected) {}
checkOrder((bool) orderSettings()['enabled'] === !is_file(APP_ROOT . '/config/release.php'), 'Local demo must stay disabled in release');
saveSettings('orders', $settingsBefore);
checkOrder(orderQuote(['beans-250' => 1], 'pickup')['scheduled_allowed'], 'New beans can be ordered');
echo "PASS: 23:59:59 accepted, midnight closed, local demo gate, beans checkout\n";

foreach (['delivery', 'pickup'] as $receiving) {
    $flow = insertOrder($customer, orderQuote(['americano' => 2], $receiving), $receiving, bin2hex(random_bytes(32)));
    foreach (['contacted', 'processing'] as $next) {
        changeOrderStatus($flow, $next); $flow = findOrder((int) $flow['id']);
    }
    try {
        changeOrderStatus($flow, $receiving === 'delivery' ? 'courier' : 'collected');
        throw new RuntimeException('Ready was skipped');
    } catch (InvalidArgumentException $expected) {}
    checkOrder(findOrder((int) $flow['id'])['status'] === 'processing', 'Rejected skip leaves status unchanged');
    changeOrderStatus($flow, 'ready'); $flow = findOrder((int) $flow['id']);
    checkOrder(!editableOrder($flow), 'Ready order contents stay locked');
    foreach ($receiving === 'delivery' ? ['courier', 'delivered'] : ['collected'] as $next) {
        changeOrderStatus($flow, $next); $flow = findOrder((int) $flow['id']);
    }
    checkOrder($flow['finished_at'] !== null, 'Both paths complete');
}
checkOrder(orderStatusLabels()['ready'] === 'Готов', 'Shared ready label');
echo "PASS: shared ready stage, no skipping, pickup/delivery completion, contents locked\n";

$customerCancellation = insertOrder($customer, orderQuote(['americano' => 2], 'pickup'), 'pickup', bin2hex(random_bytes(32)));
cancelCustomerOrder($customerCancellation, 'Заказ оформлен ошибочно');
$cancelled = findOrder((int) $customerCancellation['id']);
checkOrder($cancelled['status'] === 'cancelled' && $cancelled['version'] === 2, 'Customer cancels a new order');
checkOrder(end($cancelled['events'])['actor'] === 'customer', 'Customer cancellation audit actor');
try { cancelCustomerOrder($customerCancellation, 'Повтор'); throw new RuntimeException('Repeated stale cancellation'); } catch (DomainException $expected) {}
$active = insertOrder($customer, orderQuote(['americano' => 2], 'delivery'), 'delivery', bin2hex(random_bytes(32)));
foreach (['contacted', 'processing', 'ready', 'courier', 'delivered'] as $next) {
    changeOrderStatus($active, $next); $active = findOrder((int) $active['id']);
    try { cancelCustomerOrder($active, 'Отменить'); throw new RuntimeException('Customer cancelled at ' . $next); } catch (DomainException $expected) {}
    checkOrder(findOrder((int) $active['id'])['status'] === $next, 'Customer denial leaves manager status intact');
}
echo "PASS: customer new-only cancellation, audit actor, stale version, all delivery stages protected\n";
