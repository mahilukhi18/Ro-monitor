<?php
defined('AQUA') or exit;
$links = [
    'dashboard' => 'Dashboard', 'readings' => 'Readings', 'performance' => 'RO performance', 'uv' => 'UV lamp',
    'filters' => 'Filters and AI', 'alerts' => 'Alerts', 'reports' => 'Reports', 'purifiers' => 'Purifiers',
];
$adminLinks = ['admin' => 'System overview', 'users' => 'Users', 'activity' => 'Activity log'];
$parent = ['add_reading' => 'readings', 'purifier_form' => 'purifiers'][$page] ?? $page;
$openAlerts = $user ? open_alert_count() : 0;
$item = fn(string $key, string $label) => '<li><a href="' . url($key) . '"' . ($parent === $key ? ' aria-current="page"' : '') . '>' . $label
    . ($key === 'alerts' ? ' <span class="count" data-alert-count' . ($openAlerts ? '' : ' hidden') . '>' . $openAlerts . '</span>' : '') . '</a></li>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf" content="<?= csrf_token() ?>">
    <title><?= e($title) ?> | <?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<?php if (!$user): ?>
<body class="auth-body">
<main class="auth-box">
    <a class="brand" href="index.html"><?= APP_NAME ?></a>
    <h1><?= e($title) ?></h1>
    <?php foreach (take_flash() as $f): ?><div class="alert alert-<?= e($f['kind']) ?>" role="status"><?= e($f['message']) ?></div><?php endforeach ?>
    <?= $content ?>
</main>
<?php else: ?>
<body class="app-body">
<a class="skip" href="#main">Skip to content</a>
<header class="topbar">
    <a class="brand" href="<?= url('dashboard') ?>"><?= APP_NAME ?></a>
    <button class="btn btn-outline-primary menu-button" type="button" data-bs-toggle="collapse" data-bs-target="#side" aria-controls="side" aria-expanded="false">Menu</button>
</header>
<nav class="side collapse" id="side" aria-label="Main">
    <a class="brand side-brand" href="<?= url('dashboard') ?>"><?= APP_NAME ?></a>
    <ul><?php foreach ($links as $k => $v) { echo $item($k, $v); } ?></ul>
    <?php if (is_admin()): ?>
        <h2>Administration</h2>
        <ul><?php foreach ($adminLinks as $k => $v) { echo $item($k, $v); } ?></ul>
    <?php endif ?>
    <div class="side-user">
        <a href="<?= url('profile') ?>"<?= $page === 'profile' ? ' aria-current="page"' : '' ?>><?= e($user['name']) ?></a>
        <form method="post" action="<?= url('logout') ?>"><?= csrf_field() ?><button class="btn btn-link">Sign out</button></form>
    </div>
</nav>
<main class="main" id="main">
    <div class="page-head">
        <h1><?= e($title) ?></h1>
        <?php if ($purifier) { echo purifier_picker($purifiers, $purifier, $parent); } ?>
    </div>
    <?php foreach (take_flash() as $f): ?><div class="alert alert-<?= e($f['kind']) ?>" role="status"><?= e($f['message']) ?></div><?php endforeach ?>
    <?= $content ?>
    <footer class="foot">Readings are simulated or typed in by users. Predictions are estimates, and nothing here certifies that water is safe to drink.</footer>
</main>
<?php endif ?>
<script src="assets/vendor/bootstrap.bundle.min.js"></script>
<script src="assets/vendor/chart.umd.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
