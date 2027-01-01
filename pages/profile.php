<?php
defined('AQUA') or exit;
$title = 'Your profile';
$errors = [];
$v = ['name' => $user['name'], 'email' => $user['email']];
if ($isPost) {
    $hash = value('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
    if (post('action') === 'details') {
        $v = ['name' => post('name'), 'email' => mb_strtolower(post('email'))];
        if (mb_strlen($v['name']) < 2 || mb_strlen($v['name']) > 80) {
            $errors['name'] = 'Enter a name between 2 and 80 characters.';
        }
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 150) {
            $errors['email'] = 'Enter a valid email address, such as name@example.com.';
        } elseif (value('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$v['email'], $user['id']])) {
            $errors['email'] = 'Another account already uses this email.';
        }
        if (!$errors) {
            q('UPDATE users SET name = ?, email = ? WHERE id = ?', [$v['name'], $v['email'], $user['id']]);
            log_activity('profile_edited');
            flash('Your details were saved.');
            redirect(url('profile'));
        }
    } else {
        $new = (string) ($_POST['new_password'] ?? '');
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $hash)) {
            $errors['current_password'] = 'This is not your current password.';
        } elseif ($problem = password_problem($new)) {
            $errors['new_password'] = $problem;
        } else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            log_activity('password_changed');
            flash('Your password was changed.');
            redirect(url('profile'));
        }
    }
}
?>
<div class="two">
    <section class="panel">
        <h2>Details</h2>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="details">
            <?= field('name', 'Name', $v['name'], $errors, 'type="text" required maxlength="80" autocomplete="name"') ?>
            <?= field('email', 'Email', $v['email'], $errors, 'type="email" required maxlength="150" autocomplete="email"') ?>
            <button class="btn btn-primary">Save details</button>
        </form>
        <p class="muted mt-4 mb-0"><?= is_admin() ? 'Administrator' : 'User' ?> since <?= e(show_time($user['created_at'], 'd M Y')) ?></p>
    </section>
    <section class="panel">
        <h2>Change password</h2>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="password">
            <?= field('current_password', 'Current password', '', $errors, 'type="password" required autocomplete="current-password"') ?>
            <?= field('new_password', 'New password', '', $errors, 'type="password" required minlength="8" autocomplete="new-password"', 'At least 8 characters, with a letter and a number.') ?>
            <button class="btn btn-primary">Change password</button>
        </form>
    </section>
</div>
