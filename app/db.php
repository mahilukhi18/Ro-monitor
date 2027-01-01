<?php
defined('AQUA') or exit;

function db_connect(bool $withDatabase = true): PDO
{
    $c = $GLOBALS['config'];
    $dsn = "mysql:host={$c['db_host']};port={$c['db_port']};charset=utf8mb4"
        . ($withDatabase ? ";dbname={$c['db_name']}" : '');
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if ($c['db_ssl_ca'] !== '') {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $c['db_ssl_ca'];
    }
    return new PDO($dsn, $c['db_user'], $c['db_pass'], $options);
}

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= db_connect();
}

function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function row(string $sql, array $params = []): ?array
{
    return q($sql, $params)->fetch() ?: null;
}

function value(string $sql, array $params = []): mixed
{
    return q($sql, $params)->fetchColumn();
}

/** Run $work in one transaction; undo everything if it fails. */
function transaction(callable $work): mixed
{
    db()->beginTransaction();
    try {
        $result = $work();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

function is_installed(): bool
{
    try {
        return (int) value("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0;
    } catch (PDOException $e) {
        // 1049 unknown database, 42S02 missing table: not installed yet.
        if (($e->errorInfo[1] ?? $e->getCode()) == 1049 || $e->getCode() === '42S02') {
            return false;
        }
        throw $e;
    }
}
