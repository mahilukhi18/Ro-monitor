<?php
defined('AQUA') or exit;

const SQL_TIME = 'Y-m-d H:i:s';

const MAINTENANCE_TYPES = [
    'sediment' => 'Sediment filter replaced',
    'carbon' => 'Carbon filter replaced',
    'membrane' => 'RO membrane replaced',
    'uv_lamp' => 'UV lamp replaced',
    'uv_clean' => 'UV chamber cleaned',
    'service' => 'General service',
];

const FILTER_LABELS = [
    'sediment' => 'Sediment filter',
    'carbon' => 'Carbon filter',
    'membrane' => 'RO membrane',
    'uv_lamp' => 'UV lamp',
];

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function now(): string
{
    return date(SQL_TIME);
}

function url(string $page, array $params = []): string
{
    return 'index.php?' . http_build_query(['page' => $page] + $params);
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $message, string $kind = 'success'): void
{
    $_SESSION['flash'][] = ['message' => $message, 'kind' => $kind];
}

function take_flash(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_ok(): bool
{
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($sent) && hash_equals(csrf_token(), $sent);
}

/** Text from the submitted form, trimmed. Arrays are treated as empty. */
function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function get(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/** A number inside the limits, or null when the text is not one. */
function number_in(string $text, float $min, float $max): ?float
{
    if (!is_numeric($text)) {
        return null;
    }
    $n = (float) $text;
    return $n >= $min && $n <= $max ? $n : null;
}

function parse_date(string $text, string $format = 'Y-m-d'): ?DateTimeImmutable
{
    $d = DateTimeImmutable::createFromFormat('!' . $format, $text);
    return $d && $d->format($format) === $text ? $d : null;
}

function show_time(?string $time, string $format = 'd M Y, h:i A'): string
{
    return $time ? date($format, strtotime($time)) : 'Never';
}

function num(mixed $value, int $decimals = 0): string
{
    return $value === null ? '–' : number_format((float) $value, $decimals);
}

/** "34 days", or months once days stop being easy to picture. */
function life_text(?float $days): string
{
    if ($days === null) {
        return 'Not analysed yet';
    }
    if ($days < 1) {
        return 'Due now';
    }
    if ($days < 60) {
        $d = (int) round($days);
        return $d . ($d === 1 ? ' day' : ' days');
    }
    return 'About ' . round($days / 30.4) . ' months';
}

/** @return array{0:string,1:string} state name and its label */
function life_state(?float $days): array
{
    return match (true) {
        $days === null => ['none', 'Waiting for analysis'],
        $days <= 3 => ['critical', 'Replace now'],
        $days <= 15 => ['warning', 'Replace soon'],
        default => ['good', 'In good condition'],
    };
}

function badge(string $state, string $label): string
{
    $icon = ['good' => '✓', 'warning' => '!', 'critical' => '✕', 'info' => 'i'][$state] ?? '·';
    return '<span class="state state-' . e($state) . '"><span class="state-icon" aria-hidden="true">' . $icon . '</span>'
        . e($label) . '</span>';
}

function log_activity(string $action, string $details = '', ?int $userId = null): void
{
    q(
        'INSERT INTO activity_logs (user_id, action, details, ip, created_at) VALUES (?, ?, ?, ?, ?)',
        [$userId ?? ($_SESSION['uid'] ?? null), $action, mb_substr($details, 0, 255), $_SERVER['REMOTE_ADDR'] ?? 'cli', now()]
    );
}

/** Page numbers for a long table. */
function pager(int $total, int $perPage, int $current, string $page, array $params): string
{
    $pages = (int) ceil($total / $perPage);
    if ($pages < 2) {
        return '';
    }
    $link = fn(int $n, string $label, bool $off = false) => '<li class="page-item' . ($off ? ' disabled' : '') . '">'
        . '<a class="page-link" href="' . e(url($page, ['p' => $n] + $params)) . '">' . $label . '</a></li>';
    return '<nav aria-label="Table pages"><ul class="pagination mb-0">'
        . $link(max(1, $current - 1), 'Newer', $current <= 1)
        . '<li class="page-item disabled"><span class="page-link">Page ' . $current . ' of ' . $pages . '</span></li>'
        . $link(min($pages, $current + 1), 'Older', $current >= $pages)
        . '</ul></nav>';
}
