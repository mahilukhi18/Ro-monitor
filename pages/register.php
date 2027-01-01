<?php
defined('AQUA') or exit;
$title = 'Create an account';
$errors = [];
if ($isPost) {
    $password = (string) ($_POST['password'] ?? '');
    if ($password !== (string) ($_POST['confirm'] ?? '')) {
        $errors['confirm'] = 'The two passwords do not match.';
    } else {
        [$id, $errors] = create_user(post('name'), post('email'), $password);
        if ($id) {
            log_activity('register', '', $id);
            login(post('email'), $password);
            flash('Your account is ready. Add your first purifier to start monitoring.');
            redirect(url('purifiers'));
        }
    }
}
?>
<form method="post">
    <?= csrf_field() ?>
    <?= field('name', 'Name', post('name'), $errors, 'type="text" required maxlength="80" autocomplete="name"') ?>
    <?= field('email', 'Email', post('email'), $errors, 'type="email" required maxlength="150" autocomplete="username"') ?>
    <?= field('password', 'Password', '', $errors, 'type="password" required minlength="8" autocomplete="new-password"', 'At least 8 characters, with a letter and a number.') ?>
    <?= field('confirm', 'Repeat password', '', $errors, 'type="password" required autocomplete="new-password"') ?>
    <button class="btn btn-primary w-100">Create account</button>
</form>
<p class="mt-4 mb-0">Already registered? <a href="<?= url('login') ?>">Sign in</a></p>
