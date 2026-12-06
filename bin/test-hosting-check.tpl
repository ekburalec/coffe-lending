<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=UTF-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow');
$data = __DIR__ . '/data';
$checks = ['PHP 8.2 или выше (сейчас ' . PHP_VERSION . ')' => version_compare(PHP_VERSION, '8.2', '>='), 'Поддержка WebP' => function_exists('imagewebp'), 'Приватная база загружена' => is_file($data . '/site.sqlite') && is_readable($data . '/site.sqlite'), 'Приватный каталог доступен для записи' => is_dir($data) && is_writable($data), 'База доступна для записи' => is_file($data . '/site.sqlite') && is_writable($data . '/site.sqlite')];
foreach (['pdo_sqlite','dom','mbstring','fileinfo','gd','zip','openssl'] as $extension) $checks[$extension] = extension_loaded($extension);
if (__NEEDS_ARGON__) $checks['Argon2 для перенесённого администратора'] = in_array('argon2id', password_algos(), true);
$ok = !in_array(false, $checks, true); http_response_code($ok ? 200 : 503);
?>
<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="description" content="Проверка тестового размещения"><title>Проверка тестового стенда</title><link rel="stylesheet" href="/assets/css/main.css"></head><body><main class="checkout"><h1>Проверка тестового стенда</h1><p><?= $ok ? 'Основные требования выполнены. Проверьте вход и тестовый заказ.' : 'Есть невыполненные требования. Настройте PHP или права в панели хостинга.' ?></p><ul><?php foreach ($checks as $name => $passed): ?><li><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>: <?= $passed ? 'OK' : 'не выполнено' ?></li><?php endforeach; ?></ul><p><a href="/admin">Войти в админку</a></p><p>После проверки удалите hosting-check.php из public_html.</p></main></body></html>
