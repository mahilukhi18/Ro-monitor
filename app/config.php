<?php
/**
 * Settings. The defaults suit XAMPP on this computer.
 * For a cloud database, set the AQUA_* environment variables on the host
 * instead of writing passwords into this file.
 */
defined('AQUA') or exit;

function env(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

return [
    'db_host' => env('AQUA_DB_HOST', '127.0.0.1'),
    'db_port' => env('AQUA_DB_PORT', '3306'),
    'db_name' => env('AQUA_DB_NAME', 'aquasense_db'),
    'db_user' => env('AQUA_DB_USER', 'root'),
    'db_pass' => env('AQUA_DB_PASS', ''),
    // Path to a CA certificate file. Most cloud databases require an encrypted connection.
    'db_ssl_ca' => env('AQUA_DB_SSL_CA', ''),
    // Path to python. Leave empty to use ml/runtime, then ml/.venv, then python3.
    'python' => env('AQUA_PYTHON', ''),
    'timezone' => env('AQUA_TIMEZONE', 'Asia/Kolkata'),
];
