<?php
/**
 * First-time setup: creates the database, tables, administrator and demo data.
 * Browser:  open install.php
 * Terminal: php install.php            (uses the demo logins listed in README.md)
 * It refuses to run again once an administrator exists.
 */
define('AQUA', true);
require __DIR__ . '/app/bootstrap.php';

function create_tables(): void
{
    $name = $GLOBALS['config']['db_name'];
    if (!preg_match('/^\w+$/', $name)) {
        throw new RuntimeException('The database name may contain only letters, numbers and underscores.');
    }
    try {
        db_connect();
    } catch (PDOException $e) {
        db_connect(false)->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }
    $sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/database/schema.sql'));
    foreach (array_filter(array_map('trim', explode(";\n", str_replace("\r", '', $sql)))) as $statement) {
        db()->exec(rtrim($statement, ';'));
    }
}

/** A demo user with two purifiers at different stages of wear. */
function add_demo_data(): void
{
    [$userId, $errors] = create_user('Demo User', 'user@aquasense.test', 'User@1234');
    if ($errors) {
        throw new RuntimeException(implode(' ', $errors));
    }
    $limits = ['output_limit' => 120, 'input_limit' => 900, 'min_reduction' => 75];
    $kitchen = create_purifier($userId, [
        'name' => 'Kitchen purifier', 'location' => 'Home', 'model' => 'RO + UV, 8 litre', 'base_tds' => 460, 'daily_litres' => 22,
    ] + $limits, 120);
    $office = create_purifier($userId, [
        'name' => 'Office purifier', 'location' => 'Second floor pantry', 'model' => 'RO + UV, 15 litre', 'base_tds' => 620, 'daily_litres' => 38,
    ] + $limits, 90);
    foreach ([$kitchen, $office] as $id) {
        run_analysis($id);
    }
}

if (PHP_SAPI === 'cli') {
    create_tables();
    if (is_installed()) {
        exit("Already installed.\n");
    }
    [, $errors] = create_user('Administrator', 'admin@aquasense.test', 'Admin@1234', 'admin');
    if ($errors) {
        exit(implode("\n", $errors) . "\n");
    }
    add_demo_data();
    exit("Installed.\nAdmin: admin@aquasense.test / Admin@1234\nUser:  user@aquasense.test / User@1234\n");
}

if (is_installed()) {
    redirect(url('login'));
}
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $errors['form'] = 'This page is out of date. Submit the form again.';
    } else {
        set_time_limit(300);
        create_tables();
        [$adminId, $errors] = create_user(post('name'), post('email'), (string) ($_POST['password'] ?? ''), 'admin');
        if ($adminId) {
            if (post('demo') === '1' && !value("SELECT 1 FROM users WHERE email = 'user@aquasense.test'")) {
                add_demo_data();
            }
            flash('Setup is complete. Sign in with the administrator account you just created.');
            redirect(url('login'));
        }
    }
}
$field = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
$hint = fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback">' . e($errors[$k]) . '</div>' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set up <?= APP_NAME ?></title>
    <link rel="stylesheet" href="assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
<main class="auth-box">
    <h1>Set up <?= APP_NAME ?></h1>
    <p>This creates the <strong><?= e($GLOBALS['config']['db_name']) ?></strong> database and your administrator account.</p>
    <?php if (isset($errors['form'])): ?><div class="alert alert-danger"><?= e($errors['form']) ?></div><?php endif ?>
    <form method="post" data-busy="Setting up, this takes up to a minute">
        <?= csrf_field() ?>
        <div class="mb-3">
            <label class="form-label" for="name">Administrator name</label>
            <input class="form-control<?= $field('name') ?>" id="name" name="name" value="<?= e(post('name')) ?>" required autocomplete="name">
            <?= $hint('name') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="email">Email</label>
            <input class="form-control<?= $field('email') ?>" id="email" name="email" type="email" value="<?= e(post('email')) ?>" required autocomplete="username">
            <?= $hint('email') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control<?= $field('password') ?>" id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
            <?= $hint('password') ?>
            <div class="form-text">At least 8 characters, with a letter and a number.</div>
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" id="demo" name="demo" value="1" checked>
            <label class="form-check-label" for="demo">Add a demo user with two purifiers and simulated history</label>
        </div>
        <button class="btn btn-primary w-100">Create database and account</button>
    </form>
</main>
<script src="assets/js/app.js"></script>
</body>
</html>
