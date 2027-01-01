<?php
defined('AQUA') or exit;
$title = 'Sign in';
$error = null;
if ($isPost) {
    $error = login(post('email'), (string) ($_POST['password'] ?? ''));
    if (!$error) {
        redirect(url('dashboard'));
    }
}
?>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<form method="post">
    <?= csrf_field() ?>
    <?= field('email', 'Email', post('email'), [], 'type="email" required autocomplete="username" autofocus') ?>
    <div class="mb-3">
        <label class="form-label" for="password">Password</label>
        <input class="form-control" id="password" name="password" type="password" required autocomplete="current-password">
    </div>
    <button class="btn btn-primary w-100">Sign in</button>
</form>
<p class="mt-4 mb-0">New here? <a href="<?= url('register') ?>">Create an account</a></p>
