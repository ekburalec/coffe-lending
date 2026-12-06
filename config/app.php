<?php
declare(strict_types=1);

$root = dirname(__DIR__);
if (is_file(__DIR__ . '/release.php') && is_file(__DIR__ . '/test-site.php') && !is_file(__DIR__ . '/admin.php')) {
    throw new RuntimeException('Сначала распакуйте архив конфигурации и стартовой базы.');
}
$installation = is_file(__DIR__ . '/admin.php') ? require __DIR__ . '/admin.php' : [];
$dataDirectory = getenv('APP_DATA_DIR') ?: (isset($installation['data_dir']) ? $root . '/' . $installation['data_dir'] : (is_file(__DIR__ . '/release.php') ? dirname($root) . '/coffee-data' : $root . '/var'));
return [
    'data_dir' => $dataDirectory,
    'upload_dir' => getenv('APP_UPLOAD_DIR') ?: (isset($installation['upload_dir']) ? $root . '/' . $installation['upload_dir'] : $dataDirectory . '/media'),
    'mail_config' => isset($installation['data_dir']) ? $dataDirectory . '/mail.php' : null,
    'mail_defaults' => isset($installation['data_dir']) ? ['enabled' => false, 'preset' => 'custom', 'host' => '', 'port' => 587, 'security' => 'starttls', 'from' => '', 'manager' => '', 'username' => '', 'password' => ''] : [],
    'timezone' => 'Asia/Yekaterinburg',
    'session_timeout' => 1800,
];
