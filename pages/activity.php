<?php
defined('AQUA') or exit;
$title = 'Activity log';
$perPage = 50;
$total = (int) value('SELECT COUNT(*) FROM activity_logs');
$current = max(1, min((int) get('p', '1'), max(1, (int) ceil($total / $perPage))));
$list = rows("SELECT l.*, u.name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT $perPage OFFSET " . ($current - 1) * $perPage);
?>
<section class="panel">
    <?php if (!$list): ?><p class="empty">Nothing has been recorded yet.</p><?php else: ?>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Details</th><th>IP address</th></tr></thead>
        <tbody><?php foreach ($list as $a): ?>
            <tr><td class="nowrap"><?= e(show_time($a['created_at'])) ?></td><td><?= e($a['name'] ?? 'Guest') ?></td><td><?= e(ucfirst(str_replace('_', ' ', $a['action']))) ?></td><td><?= e($a['details']) ?></td><td><?= e($a['ip']) ?></td></tr>
        <?php endforeach ?></tbody>
    </table></div>
    <div class="table-foot"><span><?= num($total) ?> entries</span><?= pager($total, $perPage, $current, 'activity', []) ?></div>
    <?php endif ?>
</section>
