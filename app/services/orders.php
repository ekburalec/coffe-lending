<?php
declare(strict_types=1);

/** Разрешение поставляется только отдельной сборкой стенда и связано с его адресом. */
function testOrderDeployment(): bool
{
    if (!is_file(APP_ROOT . '/config/release.php') || !is_file(APP_ROOT . '/config/test-site.php')) return false;
    $test = require APP_ROOT . '/config/test-site.php';
    $deploy = require APP_ROOT . '/config/deploy.php';
    $expected = $test['host'] ?? '';
    $configured = strtolower((string) parse_url($deploy['site_url'] ?? '', PHP_URL_HOST));
    $actual = PHP_SAPI === 'cli' ? $configured : strtolower((string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    return $expected !== '' && !empty($deploy['noindex']) && $configured === $expected && $actual === $expected;
}

function orderSettings(): array
{
    $settings = array_merge(['enabled' => 0, 'local_demo' => 0, 'minimum' => 0, 'cutoff' => 0, 'horizon' => 30,
        'pause_message' => 'Приём заказов временно приостановлен.', 'company' => '', 'inn' => '', 'privacy_email' => ''], getSettings('orders'));
    if (!empty($settings['local_demo']) && is_file(APP_ROOT . '/config/release.php') && !testOrderDeployment()) $settings['enabled'] = 0;
    return $settings;
}

function orderStatusLabels(): array
{
    return ['new' => 'Новый', 'contacted' => 'Связались с клиентом', 'processing' => 'В обработке',
        'ready' => 'Готов', 'courier' => 'Передан курьеру', 'delivered' => 'Доставлен', 'collected' => 'Выдан', 'cancelled' => 'Отменён'];
}

function orderPath(string $receiving): array
{
    return $receiving === 'delivery' ? ['new', 'contacted', 'processing', 'ready', 'courier', 'delivered'] : ['new', 'contacted', 'processing', 'ready', 'collected'];
}

function orderHoursFor(DateTimeImmutable $day): ?array
{
    $hours = findRecord('hours', $day->format('N'));
    foreach (listRecords('exceptions', true) as $exception) if ($exception['date'] === $day->format('Y-m-d')) $hours = $exception;
    return $hours;
}

function orderAvailability(?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable('now', new DateTimeZone(appConfig('timezone')));
    $now = $now->setTimezone(new DateTimeZone(appConfig('timezone')));
    $settings = orderSettings();
    $message = empty($settings['enabled']) ? ($settings['pause_message'] ?: 'Приём заказов временно приостановлен.') : '';
    if ($message === '') try { orderAcceptsTime('', false, $now); }
    catch (InvalidArgumentException $error) { $message = $error->getMessage(); }
    $refreshAfter = 30000;
    $hours = orderHoursFor($now);
    if ($hours && empty($hours['closed'])) {
        foreach (['opens', 'closes'] as $field) {
            $boundary = $now->setTime((int) substr($hours[$field], 0, 2), (int) substr($hours[$field], 3, 2));
            if ($field === 'closes') {
                if ($hours['closes'] === '00:00') $boundary = $boundary->modify('+1 day');
                $boundary = $boundary->modify('-' . (int) $settings['cutoff'] . ' minutes');
            }
            if ($boundary > $now) $refreshAfter = min($refreshAfter, ($boundary->getTimestamp() - $now->getTimestamp()) * 1000);
        }
    }
    return ['available' => $message === '', 'message' => $message, 'refresh_after' => max(250, $refreshAfter)];
}

/** Состояние графика для настроек на момент открытия страницы. */
function orderScheduleSummary(?DateTimeImmutable $now = null): array
{
    $now = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone(appConfig('timezone')));
    $hours = orderHoursFor($now);
    $opening = 'Сегодня кофейня закрыта.';
    $accepting = 'Часов приёма сегодня нет.';
    if ($hours && empty($hours['closed'])) {
        $start = $now->setTime((int) substr($hours['opens'], 0, 2), (int) substr($hours['opens'], 3, 2));
        $end = $now->setTime((int) substr($hours['closes'], 0, 2), (int) substr($hours['closes'], 3, 2));
        if ($hours['closes'] === '00:00') $end = $end->modify('+1 day');
        $last = $end->modify('-' . (int) orderSettings()['cutoff'] . ' minutes');
        $opening = 'Сегодня кофейня открыта: ' . $hours['opens'] . '–' . $hours['closes'] . ($hours['closes'] === '00:00' ? ' (до конца дня)' : '') . '.';
        $accepting = $last > $start ? 'По графику заказы принимаются: ' . $start->format('H:i') . '–' . $last->format('H:i') . '.' : 'При текущей отсечке часов приёма сегодня нет.';
    }
    $availability = orderAvailability($now);
    return ['time' => $now->format('d.m.Y H:i:s'), 'datetime' => $now->format(DATE_ATOM),
        'timezone' => 'Екатеринбург, UTC' . $now->format('P'), 'opening' => $opening, 'accepting' => $accepting,
        'state' => $availability['available'] ? 'Сейчас приём открыт.' : $availability['message']];
}

function orderQuote(array $quantities, string $receiving, array $comments = [], ?array $previous = null): array
{
    if (!in_array($receiving, ['pickup', 'delivery'], true)) throw new InvalidArgumentException('Выберите способ получения.');
    if (count($quantities) > 50) throw new InvalidArgumentException('В заказе может быть до 50 позиций.');
    $tariff = $previous['tariff'] ?? getSettings('delivery');
    if (!$previous && empty($tariff[$receiving === 'delivery' ? 'delivery_enabled' : 'pickup_enabled'])) throw new InvalidArgumentException('Этот способ получения сейчас недоступен.');
    $oldItems = array_column($previous['items'] ?? [], null, 'product_id');
    $categories = array_column(listRecords('categories', true), 'id');
    $items = []; $subtotal = 0; $scheduledAllowed = true;
    foreach ($quantities as $id => $raw) {
        if (!is_scalar($raw) || filter_var($raw, FILTER_VALIDATE_INT) === false) throw new InvalidArgumentException('Некорректное количество.');
        $quantity = (int) $raw;
        if ($quantity === 0) continue;
        if ($quantity < 1 || $quantity > 99) throw new InvalidArgumentException('Количество должно быть от 1 до 99.');
        $product = findRecord('products', (string) $id);
        $old = $oldItems[$id] ?? null;
        if (!$old && (!$product || empty($product['visible']) || empty($product['available']) || !in_array($product['category'], $categories, true))) throw new InvalidArgumentException('Товар недоступен. Обновите состав.');
        if ($old && $quantity > $old['quantity'] && (!$product || empty($product['visible']) || empty($product['available']) || !in_array($product['category'], $categories, true))) throw new InvalidArgumentException('Нельзя увеличить количество недоступного товара.');
        $comment = $comments[$id] ?? '';
        if (!is_string($comment) || mb_strlen($comment) > 500) throw new InvalidArgumentException('Пожелание к позиции: до 500 символов.');
        $item = ['product_id' => (string) $id, 'name' => $old['name'] ?? $product['name'], 'portion' => $old['portion'] ?? $product['portion'],
            'price' => (int) ($old['price'] ?? $product['price']), 'quantity' => $quantity, 'comment' => trim($comment)];
        $items[] = $item; $subtotal += $item['price'] * $quantity;
        if (!in_array($product['order_type'] ?? 'prepared', ['beans', 'merch'], true)) $scheduledAllowed = false;
    }
    if (!$items) throw new InvalidArgumentException('Добавьте хотя бы один товар.');
    if ($subtotal < (int) orderSettings()['minimum']) throw new InvalidArgumentException('Минимальная сумма товаров: ' . rubles((int) orderSettings()['minimum']) . '. Добавьте товары в заказ.');
    $fee = $receiving === 'delivery' && $subtotal < (int) $tariff['threshold'] ? (int) $tariff['fee'] : 0;
    $quote = ['items' => $items, 'subtotal' => $subtotal, 'fee' => $fee, 'total' => $subtotal + $fee, 'tariff' => $tariff, 'scheduled_allowed' => $scheduledAllowed];
    $quote['fingerprint'] = hash('sha256', json_encode([$items, $tariff, $receiving, $fee]));
    return $quote;
}

function orderAcceptsTime(string $requested, bool $scheduledAllowed, ?DateTimeImmutable $now = null): void
{
    $settings = orderSettings();
    $timezone = new DateTimeZone(appConfig('timezone'));
    $now = ($now ?? new DateTimeImmutable('now', $timezone))->setTimezone($timezone);
    $target = $now;
    if ($requested !== '') {
        orderAcceptsTime('', false, $now);
        if (!$scheduledAllowed) throw new InvalidArgumentException('Для напитков и десертов доступно получение только по готовности.');
        $target = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $requested, $timezone);
        if (!$target || $target->format('Y-m-d\TH:i') !== $requested || $target <= $now || $target > $now->modify('+' . (int) $settings['horizon'] . ' days')) throw new InvalidArgumentException('Выберите будущее время в допустимом диапазоне.');
    }
    $hours = orderHoursFor($target);
    if (!$hours || !empty($hours['closed'])) throw new InvalidArgumentException('В этот день кофейня закрыта.');
    $start = $target->setTime((int) substr($hours['opens'], 0, 2), (int) substr($hours['opens'], 3, 2));
    $end = $target->setTime((int) substr($hours['closes'], 0, 2), (int) substr($hours['closes'], 3, 2));
    if ($hours['closes'] === '00:00') $end = $end->modify('+1 day');
    $end = $end->modify('-' . (int) $settings['cutoff'] . ' minutes');
    if ($target < $start || $target >= $end) throw new InvalidArgumentException(($requested === '' ? 'Приём заказов сейчас закрыт.' : 'Выбранное время вне часов приёма.') . ' Часы приёма: ' . $start->format('H:i') . '–' . $end->format('H:i') . '.');
}

function changeOrderStatus(array $order, string $next, string $reason = '', bool $correction = false): void
{
    if ($next === 'cancelled' && trim($reason) === '') throw new InvalidArgumentException('Укажите причину отмены заказа.');
    $path = orderPath($order['receiving']);
    if (!in_array($next, [...$path, 'cancelled'], true) || $next === $order['status']) throw new InvalidArgumentException('Недопустимый переход.');
    $terminal = in_array($order['status'], ['delivered', 'collected', 'cancelled'], true);
    $position = array_search($order['status'], $path, true);
    $forward = !$terminal && ($next === 'cancelled' || ($position !== false && ($path[$position + 1] ?? '') === $next));
    if (!$forward && (!$correction || trim($reason) === '')) throw new InvalidArgumentException('Для исправления статуса укажите пояснение и отметьте возврат/исправление.');
    if (mb_strlen($reason) > 1000) throw new InvalidArgumentException('Пояснение: до 1000 символов.');
    $finished = in_array($next, ['delivered', 'collected', 'cancelled'], true);
    updateOrderRecord($order, ['status' => $next, 'finished_at' => $finished ? date('Y-m-d H:i:s') : null],
        orderStatusLabels()[$order['status']] . ' → ' . orderStatusLabels()[$next] . ($reason !== '' ? ': ' . $reason : ''));
}

function editableOrder(array $order): bool
{
    return !$order['anonymized'] && in_array($order['status'], ['new', 'contacted', 'processing'], true);
}

function cancelCustomerOrder(array $order, string $reason): void
{
    if ($order['anonymized'] || $order['status'] !== 'new') throw new DomainException('Самостоятельная отмена уже недоступна. Для отмены свяжитесь с кофейней.');
    $reason = trim($reason);
    if ($reason === '' || mb_strlen($reason) > 1000) throw new InvalidArgumentException('Укажите причину отмены — от 1 до 1000 символов.');
    updateOrderRecord($order, ['status' => 'cancelled', 'finished_at' => date('Y-m-d H:i:s')],
        'Клиент отменил заказ: Новый → Отменён. Причина: ' . $reason, null, 'customer');
}

function orderEditSummary(array $order, array $customer, array $quote): string
{
    $old = array_map(fn ($item) => $item['name'] . ' × ' . $item['quantity'], $order['items']);
    $new = array_map(fn ($item) => $item['name'] . ' × ' . $item['quantity'], $quote['items']);
    $changed = [];
    foreach ($customer as $key => $value) if (($order['customer'][$key] ?? '') !== $value) $changed[] = orderCustomerFields()[$key]['label'] ?? $key;
    return 'Состав: ' . implode(', ', $old) . ' → ' . implode(', ', $new) . '. Итог: ' . rubles($order['total']) . ' → ' . rubles($quote['total']) . ($changed ? '. Изменены поля: ' . implode(', ', $changed) : '');
}
