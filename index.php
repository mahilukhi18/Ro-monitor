<?php
/** The application. Every signed-in page is opened as index.php?page=name */
define('AQUA', true);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/view.php';

if (!is_installed()) {
    redirect('install.php');
}

const PAGES = [
    // page => [who may open it, needs a selected purifier]
    'login' => ['guest', false],
    'register' => ['guest', false],
    'dashboard' => ['user', true],
    'readings' => ['user', true],
    'add_reading' => ['user', true],
    'performance' => ['user', true],
    'uv' => ['user', true],
    'filters' => ['user', true],
    'reports' => ['user', true],
    'alerts' => ['user', false],
    'purifiers' => ['user', false],
    'purifier_form' => ['user', false],
    'profile' => ['user', false],
    'admin' => ['admin', false],
    'users' => ['admin', false],
    'activity' => ['admin', false],
];

$user = current_user();
$page = get('page', $user ? 'dashboard' : 'login');
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($isPost && !csrf_ok()) {
    flash('That page was out of date, so nothing was changed. Please try again.', 'danger');
    redirect(url(isset(PAGES[$page]) ? $page : 'dashboard'));
}
if ($page === 'logout' && $isPost) {
    log_activity('logout');
    $_SESSION = [];
    session_regenerate_id(true);
    redirect(url('login'));
}

$title = 'Page not found';
$purifier = null;
$purifiers = $user ? visible_purifiers() : [];
[$access, $needsPurifier] = PAGES[$page] ?? [null, false];

if ($access === 'guest' && $user) {
    redirect(url('dashboard'));
}
if ($access !== 'guest' && !$user) {
    redirect(url('login'));
}
if ($access === 'admin' && !is_admin()) {
    $access = null;
}

if ($needsPurifier) {
    if (!$purifiers) {
        redirect(url('purifiers'));
    }
    $wanted = (int) (get('purifier') ?: ($_SESSION['purifier'] ?? 0));
    $byId = array_column($purifiers, null, 'id');
    $purifier = $byId[$wanted] ?? $purifiers[0];
    $_SESSION['purifier'] = (int) $purifier['id'];
}

// The page runs first so that it can redirect or set $title, then the layout wraps it.
ob_start();
if ($access === null) {
    http_response_code(404);
    echo '<p>This page does not exist, or your account cannot open it.</p><a class="btn btn-primary" href="' . url('dashboard') . '">Go to the dashboard</a>';
} else {
    require __DIR__ . "/pages/$page.php";
}
$content = ob_get_clean();
require __DIR__ . '/pages/_layout.php';
