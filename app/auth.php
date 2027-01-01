<?php
defined('AQUA') or exit;

const MAX_LOGIN_FAILURES = 8;
const LOGIN_WINDOW_MINUTES = 15;

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = isset($_SESSION['uid'])
            ? row("SELECT id, name, email, role, created_at FROM users WHERE id = ? AND status = 'active'", [$_SESSION['uid']])
            : null;
    }
    return $user;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

/** @return string|null an error message, or null when signed in */
function login(string $email, string $password): ?string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $since = date(SQL_TIME, time() - LOGIN_WINDOW_MINUTES * 60);
    $failures = (int) value(
        "SELECT COUNT(*) FROM activity_logs WHERE action = 'login_failed' AND ip = ? AND created_at > ?",
        [$ip, $since]
    );
    if ($failures >= MAX_LOGIN_FAILURES) {
        return 'Too many failed attempts. Try again in ' . LOGIN_WINDOW_MINUTES . ' minutes.';
    }

    $user = row('SELECT * FROM users WHERE email = ?', [mb_strtolower($email)]);
    // Check against a dummy hash too, so response time does not reveal which emails exist.
    $hash = $user['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    if (!password_verify($password, $hash) || !$user) {
        log_activity('login_failed', mb_strtolower($email));
        return 'The email or password is incorrect.';
    }
    if ($user['status'] !== 'active') {
        return 'This account is blocked. Ask the administrator to unblock it.';
    }

    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    unset($_SESSION['csrf']);
    q('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $user['id']]);
    log_activity('login');
    return null;
}

/** @return array{0:?int,1:array<string,string>} new user id and field errors */
function create_user(string $name, string $email, string $password, string $role = 'user'): array
{
    $errors = [];
    $email = mb_strtolower($email);
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
        $errors['name'] = 'Enter a name between 2 and 80 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors['email'] = 'Enter a valid email address, such as name@example.com.';
    } elseif (value('SELECT 1 FROM users WHERE email = ?', [$email])) {
        $errors['email'] = 'An account with this email already exists. Sign in instead.';
    }
    if ($problem = password_problem($password)) {
        $errors['password'] = $problem;
    }
    if ($errors) {
        return [null, $errors];
    }
    q(
        'INSERT INTO users (name, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)',
        [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, now()]
    );
    return [(int) db()->lastInsertId(), []];
}

function password_problem(string $password): ?string
{
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Use at least 8 characters, with a letter and a number.';
    }
    return strlen($password) > 72 ? 'Use 72 characters or fewer.' : null;
}

/** Purifiers this person may see: their own, or all of them for an administrator. */
function visible_purifiers(): array
{
    $sql = 'SELECT p.*, u.name AS owner_name FROM purifiers p JOIN users u ON u.id = p.user_id';
    return is_admin()
        ? rows("$sql ORDER BY u.name, p.name")
        : rows("$sql WHERE p.user_id = ? ORDER BY p.name", [current_user()['id']]);
}

/** One purifier, or null if it does not exist or belongs to someone else. */
function find_purifier(int $id): ?array
{
    $p = row('SELECT p.*, u.name AS owner_name FROM purifiers p JOIN users u ON u.id = p.user_id WHERE p.id = ?', [$id]);
    return $p && (is_admin() || (int) $p['user_id'] === (int) current_user()['id']) ? $p : null;
}
