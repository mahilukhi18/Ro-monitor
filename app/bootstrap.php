<?php
/** Loaded first by index.php, api.php, export.php and install.php. */
defined('AQUA') or exit;

const APP_NAME = 'AquaSense';
define('APP_ROOT', dirname(__DIR__));

$GLOBALS['config'] = require __DIR__ . '/config.php';
date_default_timezone_set($GLOBALS['config']['timezone']);

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/alerts.php';
require __DIR__ . '/simulator.php';
require __DIR__ . '/ai.php';
require __DIR__ . '/analytics.php';

set_exception_handler(function (Throwable $e) {
    error_log((string) $e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (defined('AQUA_JSON')) {
        echo json_encode(['ok' => false, 'error' => 'Something went wrong on the server. The details are in the PHP error log.']);
        return;
    }
    echo '<p style="font-family:sans-serif;max-width:32rem;margin:4rem auto">Something went wrong on the server. '
        . 'Check that MySQL is running in XAMPP, then reload this page. The details are in the PHP error log.</p>';
});

if (PHP_SAPI !== 'cli') {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_name('aquasense');
    session_start();
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}
