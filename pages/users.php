<?php
defined('AQUA') or exit;
$title = 'Users';
if ($isPost) {
    $target = row('SELECT * FROM users WHERE id = ?', [(int) post('id')]);
    // Administrators cannot change themselves here, so one active administrator always remains.
    if ($target && (int) $target['id'] !== (int) $user['id']) {
        $name = $target['name'];
        switch (post('action')) {
            case 'status':
                $blocked = $target['status'] === 'active';
                q('UPDATE users SET status = ? WHERE id = ?', [$blocked ? 'blocked' : 'active', $target['id']]);
                flash($name . ($blocked ? ' was blocked and can no longer sign in.' : ' was unblocked.'));
                break;
            case 'role':
                $promote = $target['role'] === 'user';
                q('UPDATE users SET role = ? WHERE id = ?', [$promote ? 'admin' : 'user', $target['id']]);
                flash($name . ($promote ? ' is now an administrator.' : ' is now a regular user.'));
                break;
            case 'password':
                $temporary = 'Aqua-' . bin2hex(random_bytes(4)) . '7a';
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($temporary, PASSWORD_DEFAULT), $target['id']]);
                flash("New password for $name: $temporary  Give it to them now, because it is shown only once.");
                break;
            case 'delete':
                q('DELETE FROM users WHERE id = ?', [$target['id']]);
                flash("$name was deleted.");
                break;
        }
        log_activity('user_' . post('action'), $target['email']);
    }
    redirect(url('users'));
}
$search = get('q');
$like = '%' . addcslashes($search, '%_\\') . '%';
$perPage = 30;
$total = (int) value('SELECT COUNT(*) FROM users WHERE name LIKE ? OR email LIKE ?', [$like, $like]);
$current = max(1, min((int) get('p', '1'), max(1, (int) ceil($total / $perPage))));
$list = rows("SELECT u.*, (SELECT COUNT(*) FROM purifiers p WHERE p.user_id = u.id) AS purifiers FROM users u
    WHERE u.name LIKE ? OR u.email LIKE ? ORDER BY u.id DESC LIMIT $perPage OFFSET " . ($current - 1) * $perPage, [$like, $like]);
$button = fn(array $u, string $action, string $label, string $confirm = '', string $style = 'primary') =>
    '<form method="post"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
    . '<input type="hidden" name="id" value="' . (int) $u['id'] . '"><input type="hidden" name="action" value="' . $action . '">'
    . '<button class="btn btn-sm btn-outline-' . $style . '">' . $label . '</button></form>';
?>
<form class="filters" method="get" action="index.php">
    <input type="hidden" name="page" value="users">
    <label>Name or email <input class="form-control" type="search" name="q" value="<?= e($search) ?>"></label>
    <button class="btn btn-outline-primary">Search</button>
</form>
<section class="panel">
    <?php if (!$list): ?><p class="empty">No users match this search.</p><?php else: ?>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th class="n">Purifiers</th><th>Last sign-in</th><th>Actions</th></tr></thead>
        <tbody><?php foreach ($list as $u): ?>
            <tr>
                <td><?= e($u['name']) ?></td><td><?= e($u['email']) ?></td>
                <td><?= $u['role'] === 'admin' ? 'Administrator' : 'User' ?></td>
                <td><?= $u['status'] === 'active' ? badge('good', 'Active') : badge('critical', 'Blocked') ?></td>
                <td class="n"><?= num($u['purifiers']) ?></td>
                <td class="nowrap"><?= e(show_time($u['last_login_at'])) ?></td>
                <td><?php if ((int) $u['id'] === (int) $user['id']): ?><span class="muted">This is you</span><?php else: ?>
                    <div class="actions">
                        <?= $button($u, 'status', $u['status'] === 'active' ? 'Block' : 'Unblock') ?>
                        <?= $button($u, 'role', $u['role'] === 'admin' ? 'Remove admin' : 'Make admin', $u['role'] === 'admin' ? '' : "Give {$u['name']} full administrator access?") ?>
                        <?= $button($u, 'password', 'Reset password', "Replace the password of {$u['name']}?") ?>
                        <?= $button($u, 'delete', 'Delete', "Delete {$u['name']} with all their purifiers and readings? This cannot be undone.", 'danger') ?>
                    </div>
                <?php endif ?></td>
            </tr>
        <?php endforeach ?></tbody>
    </table></div>
    <div class="table-foot"><span><?= num($total) ?> users</span><?= pager($total, $perPage, $current, 'users', ['q' => $search]) ?></div>
    <?php endif ?>
</section>
