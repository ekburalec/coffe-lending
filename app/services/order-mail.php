<?php
declare(strict_types=1);

function smtpSettings(): array
{
    $path = appConfig('data_dir') . '/smtp.json';
    $privatePath = mailConfigPath();
    $values = is_file($privatePath) ? require $privatePath : (is_file($path) ? json_decode(file_get_contents($path), true, 16, JSON_THROW_ON_ERROR) : (appConfig('mail_defaults') ?? []));
    return array_merge(['enabled' => true, 'from_name' => '', 'host' => '127.0.0.1', 'port' => 1025, 'security' => 'none', 'username' => '', 'password' => '',
        'from' => 'coffee@example.test', 'manager' => 'manager@example.test'], $values);
}

function mailConfigPath(): string
{
    return getenv('APP_MAIL_CONFIG') ?: (appConfig('mail_config') ?: APP_ROOT . '/config/mail.php');
}

function smtpPresets(): array
{
    return [
        'mailpit' => ['title' => 'Mailpit — тестирование заказов', 'hint' => 'Тестовая почта перед переносом на рабочий хостинг. Письма менеджеру и клиенту остаются в Mailpit и не уходят в реальные ящики. Запустите Mailpit локально; логин и пароль не нужны.', 'settings' => ['host' => '127.0.0.1', 'port' => 1025, 'security' => 'none']],
        'yandex' => ['title' => 'Яндекс Почта', 'hint' => 'Логин — полный адрес почты. Используйте пароль приложения для почтового клиента. Адрес отправителя должен совпадать с логином.', 'settings' => ['host' => 'smtp.yandex.ru', 'port' => 465, 'security' => 'tls']],
        'gmail' => ['title' => 'Gmail', 'hint' => 'Логин — адрес Gmail. Используйте пароль приложения; для него требуется двухэтапная аутентификация. Адрес отправителя должен совпадать с логином.', 'settings' => ['host' => 'smtp.gmail.com', 'port' => 465, 'security' => 'tls']],
        'custom' => ['title' => 'Свой SMTP-сервер', 'hint' => 'Укажите параметры вашего почтового сервиса. Для удалённого сервера необходимо шифрование SSL/TLS или STARTTLS.', 'settings' => []],
    ];
}

function smtpPresetKey(array $config): string
{
    if (isset($config['preset'], smtpPresets()[$config['preset']])) return $config['preset'];
    foreach (smtpPresets() as $key => $preset) {
        if ($key !== 'custom' && $config['host'] === $preset['settings']['host'] && (int) $config['port'] === $preset['settings']['port'] && $config['security'] === $preset['settings']['security']) return $key;
    }
    return 'custom';
}

function validateSmtpSettings(#[SensitiveParameter] array $config, string $preset): void
{
    foreach (['from', 'manager'] as $key) {
        if (!filter_var($config[$key], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Проверьте адрес отправителя и e-mail менеджера.');
    }
    if (!preg_match('/^[a-zA-Z0-9.-]{1,253}$/D', $config['host']) || !in_array($config['security'], ['none', 'tls', 'starttls'], true) || !ctype_digit((string) $config['port']) || (int) $config['port'] < 1 || (int) $config['port'] > 65535) throw new InvalidArgumentException('Проверьте SMTP-сервер, порт и шифрование.');
    if ($config['security'] === 'none' && !in_array($config['host'], ['127.0.0.1', 'localhost'], true)) throw new InvalidArgumentException('Без шифрования разрешён только локальный почтовый сервер.');
    foreach (['username', 'password'] as $key) {
        if (strlen($config[$key]) > 1000) throw new InvalidArgumentException('Параметры авторизации слишком длинные.');
    }
    if (mb_strlen($config['from_name']) > 100 || preg_match('/[\r\n\x00]/', $config['from_name'])) throw new InvalidArgumentException('Имя отправителя — до 100 символов, без переносов строк.');
    if (in_array($preset, ['yandex', 'gmail'], true)) {
        if (!filter_var($config['username'], FILTER_VALIDATE_EMAIL) || $config['password'] === '') throw new InvalidArgumentException('Укажите полный адрес почты и пароль приложения.');
        if (strcasecmp($config['username'], $config['from']) !== 0) throw new InvalidArgumentException('Для выбранного сервиса адрес отправителя должен совпадать с логином.');
    }
}

function saveSmtpSettings(#[SensitiveParameter] array $config): void
{
    $path = mailConfigPath();
    $temp = $path . '.tmp';
    if (file_put_contents($temp, "<?php\nreturn " . var_export($config, true) . ";\n", LOCK_EX) === false) throw new RuntimeException('Cannot save SMTP');
    chmod($temp, 0600);
    if (!rename($temp, $path)) throw new RuntimeException('Cannot save SMTP');
}

function orderMailDate(string $value): string
{
    if ($value === '') return 'По готовности, после подтверждения менеджером';
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    if (!$date) return 'Время уточнит менеджер';
    $days = ['Вс', 'Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб'];
    $months = [1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    return $days[(int) $date->format('w')] . ', ' . $date->format('j') . ' ' . $months[(int) $date->format('n')] . ' ' . $date->format('Y') . ', ' . $date->format('H:i');
}

function smtpRead($socket, array $codes, ?float $deadline = null): void
{
    $size = 0;
    do {
        if ($deadline !== null) smtpDeadline($socket, $deadline);
        $line = fgets($socket, 1024);
        if ($line === false || ($size += strlen($line)) > 16384) throw new RuntimeException('SMTP connection failed');
    } while (isset($line[3]) && $line[3] === '-');
    if (!in_array((int) substr($line, 0, 3), $codes, true)) throw new RuntimeException('SMTP response rejected');
}

function smtpWrite($socket, string $command, ?float $deadline = null): void
{
    $bytes = $command . "\r\n";
    while ($bytes !== '') {
        if ($deadline !== null) smtpDeadline($socket, $deadline);
        $written = fwrite($socket, $bytes);
        if (!$written) throw new RuntimeException('SMTP write failed');
        $bytes = substr($bytes, $written);
    }
}

function smtpDeadline($socket, float $deadline): void
{
    $remaining = $deadline - microtime(true);
    if ($remaining <= 0) throw new RuntimeException('Превышено время отправки SMTP.');
    stream_set_timeout($socket, (int) $remaining, (int) (($remaining - (int) $remaining) * 1000000));
}

function sendSmtpMail(#[SensitiveParameter] array $config, string $recipient, string $subject, string $body, int $timeout = 20): void
{
    foreach ([$recipient, $config['from']] as $email) if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) throw new RuntimeException('Invalid mail address');
    if (!preg_match('/^[a-zA-Z0-9.-]+$/D', $config['host']) || !in_array($config['security'], ['none', 'tls', 'starttls'], true) || (int) $config['port'] < 1 || (int) $config['port'] > 65535) throw new RuntimeException('Invalid SMTP settings');
    if ($config['security'] === 'none' && !in_array($config['host'], ['localhost', '127.0.0.1'], true)) throw new RuntimeException('TLS required for remote SMTP');
    $deadline = microtime(true) + $timeout;
    $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $config['host']]]);
    $socket = @stream_socket_client(($config['security'] === 'tls' ? 'tls' : 'tcp') . '://' . $config['host'] . ':' . (int) $config['port'], $code, $error, min(5, $timeout), STREAM_CLIENT_CONNECT, $context);
    if (!$socket) throw new RuntimeException('SMTP unavailable');
    stream_set_timeout($socket, 5);
    try {
        smtpRead($socket, [220], $deadline); smtpWrite($socket, 'EHLO coffee.local', $deadline); smtpRead($socket, [250], $deadline);
        if ($config['security'] === 'starttls') {
            smtpWrite($socket, 'STARTTLS', $deadline); smtpRead($socket, [220], $deadline);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP TLS failed');
            smtpWrite($socket, 'EHLO coffee.local', $deadline); smtpRead($socket, [250], $deadline);
        }
        if ($config['username'] !== '') {
            smtpWrite($socket, 'AUTH LOGIN', $deadline); smtpRead($socket, [334], $deadline);
            smtpWrite($socket, base64_encode($config['username']), $deadline); smtpRead($socket, [334], $deadline);
            smtpWrite($socket, base64_encode($config['password']), $deadline); smtpRead($socket, [235], $deadline);
        }
        smtpWrite($socket, 'MAIL FROM:<' . $config['from'] . '>', $deadline); smtpRead($socket, [250], $deadline);
        smtpWrite($socket, 'RCPT TO:<' . $recipient . '>', $deadline); smtpRead($socket, [250, 251], $deadline);
        smtpWrite($socket, 'DATA', $deadline); smtpRead($socket, [354], $deadline);
        $senderName = ($config['from_name'] ?? '') !== '' ? '=?UTF-8?B?' . base64_encode($config['from_name']) . '?= ' : '';
        $message = 'From: ' . $senderName . '<' . $config['from'] . ">\r\nTo: <" . $recipient . ">\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nDate: " . date(DATE_RFC2822)
            . "\r\nMessage-ID: <" . bin2hex(random_bytes(16)) . "@coffee.local>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
        smtpWrite($socket, $message . '.', $deadline); smtpRead($socket, [250], $deadline);
        smtpWrite($socket, 'QUIT', $deadline);
    } finally { fclose($socket); }
}

function processOrderMail(): int
{
    if (!smtpSettings()['enabled']) return 0;
    $jobs = pendingOrderMail(); $sent = 0;
    foreach ($jobs as $job) {
        $order = findOrder((int) $job['order_id']);
        if (!$order || $order['anonymized']) { discardOrderMail((int) $job['id']); continue; }
        try {
            $config = smtpSettings();
            if (!$config['enabled']) break;
            $recipient = $job['recipient_kind'] === 'manager' ? $config['manager'] : $order['customer']['email'];
            $body = 'Заказ ' . $order['number'] . ' получен. Сумма: ' . rubles($order['total']) . ".\nМенеджер подтвердит состав и получение. Онлайн-оплаты нет.\n";
            $body .= 'Получение: ' . orderMailDate($order['agreed_at'] ?: $order['requested_at']) . ".\n";
            foreach ($order['items'] as $item) $body .= $item['name'] . ' × ' . $item['quantity'] . "\n";
            sendSmtpMail($config, $recipient, 'Заказ ' . $order['number'] . ' — Вкусный повод', $body);
            completeOrderMail((int) $job['id']); $sent++;
        } catch (Throwable $error) {
            $attempts = (int) $job['attempts'] + 1;
            failOrderMail((int) $job['id'], $attempts);
            orderEvent((int) $order['id'], 'Ошибка отправки письма ' . ($job['recipient_kind'] === 'manager' ? 'менеджеру' : 'клиенту') . ': SMTP недоступен или отклонил письмо. Попытка ' . $attempts, 'system');
        }
    }
    return $sent;
}
