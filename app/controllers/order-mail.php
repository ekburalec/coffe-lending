<?php
declare(strict_types=1);

function adminSmtpController(): void
{
    requireAdmin();
    $errors = [];
    $notice = '';
    $config = smtpSettings();
    $passwordSaved = $config['password'] !== '';
    $presets = smtpPresets();
    $preset = smtpPresetKey($config);
    $testRecipient = $config['manager'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validCsrf()) {
            http_response_code(403);
            $errors['_form'] = 'Форма устарела. Обновите страницу.';
        } else {
            try {
                $action = postText('action');
                if ($action === 'test') {
                    $testRecipient = postText('recipient');
                    if (!filter_var($testRecipient, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Укажите корректный адрес получателя тестового письма.');
                    sendSmtpMail($config, $testRecipient, 'Проверка почты — Вкусный повод', 'Почта настроена. Теперь можно проверить письма о тестовых заказах.');
                    $notice = 'Тестовое письмо отправлено на ' . $testRecipient . '.';
                } elseif ($action === 'save' || $action === 'preset') {
                    $preset = postText('preset');
                    if (!isset($presets[$preset])) throw new InvalidArgumentException('Выберите почтовый сервис.');
                    foreach (['host', 'port', 'security', 'username', 'from', 'manager', 'from_name'] as $key) $config[$key] = postText($key);
                    $config['enabled'] = postText('enabled') === '1';
                    if ($action === 'preset') {
                        if ($preset !== 'custom') $config = array_merge($config, $presets[$preset]['settings']);
                        $notice = 'Параметры сервиса подставлены. Заполните остальные поля и сохраните настройки. Пароль при необходимости введите заново.';
                    } else {
                        if (postText('password') !== '') $config['password'] = postText('password');
                        validateSmtpSettings($config, $preset);
                        $config['preset'] = $preset;
                        saveSmtpSettings($config);
                        $passwordSaved = $config['password'] !== '';
                        $notice = 'Настройки почты сохранены. Отправьте тестовое письмо, чтобы проверить.';
                        $testRecipient = $config['manager'];
                    }
                } else {
                    throw new InvalidArgumentException('Неизвестное действие.');
                }
            } catch (Throwable $error) {
                http_response_code(422);
                $errors['_form'] = $error instanceof InvalidArgumentException ? $error->getMessage() : 'Не удалось отправить письмо или сохранить настройки. Проверьте соединение и параметры почты.';
            }
        }
    }
    unset($config['password']);
    adminPage('Почта', 'smtp', compact('config', 'errors', 'notice', 'presets', 'preset', 'passwordSaved', 'testRecipient'));
}
