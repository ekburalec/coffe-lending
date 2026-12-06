<?php
declare(strict_types=1);

require __DIR__ . '/app/core/bootstrap.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
try { $applicationLock = prepareMigrationRequest(); }
catch (Throwable $error) {
    error_log('Application lock: ' . migrationErrorText($error));
    http_response_code(503);
    header('Retry-After: 60'); header('Cache-Control: no-store');
    render('site-updating');
    exit;
}
if (!migrationRequestReady() && !str_starts_with(requestPath(), '/admin')) {
    http_response_code(503);
    header('Retry-After: 60');
    header('Cache-Control: no-store');
    render('site-updating');
} else dispatchRequest();
