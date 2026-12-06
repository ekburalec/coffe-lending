<?php
declare(strict_types=1);

function dispatchRequest(): void
{
    $path = requestPath();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!migrationRequestReady() && str_starts_with($path, '/admin')) {
        $allowed = ['GET /admin/login', 'POST /admin/login', 'POST /admin/logout', 'GET /admin/updates', 'POST /admin/updates', 'POST /admin/updates/read', 'GET /admin/backups', 'POST /admin/backups'];
        if (!in_array($method . ' ' . $path, $allowed, true)) {
            requireAdmin();
            http_response_code(503);
            header('Retry-After: 60');
            adminPage('База не обновлена', 'migration-blocked');
            return;
        }
    }
    if ($method === 'GET' && preg_match('~^/assets/img/uploads/([a-f0-9]{32}(?:@2x)?\.(?:webp|jpg))$~D', $path, $match)) {
        uploadedMediaController($match[1]);
        return;
    }
    $routes = require APP_ROOT . '/config/routes.php';
    $handler = $routes[$method . ' ' . $path] ?? null;
    if ($handler) {
        $handler();
        return;
    }
    http_response_code(404);
    render('error', ['title' => 'Страница не найдена', 'message' => 'Проверьте адрес страницы.']);
}
