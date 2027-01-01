<?php
defined('AQUA') or exit;
$title = 'Alerts';
if ($isPost) {
    $alert = row("SELECT * FROM alerts WHERE id = ? AND status = 'open'", [(int) post('id')]);
    $owner = $alert ? find_purifier((int) $alert['purifier_id']) : null;
    if ($owner) {
        q("UPDATE alerts SET status = 'resolved', resolved_at = ?, resolved_by = ? WHERE id = ?", [$owner['sim_clock'], $user['name'], $alert['id']]);
        log_activity('alert_closed', $owner['name'] . ': ' . $alert['message']);
        flash('The alert was closed. It opens again if the next reading or analysis finds the same problem.');
    }
    redirect(url('alerts'));
}
$statuses = ['open' => 'Open', 'resolved' => 'Closed', 'all' => 'All'];
$status = isset($statuses[get('status')]) ? get('status') : 'open';
$ids = array_map('intval', array_column($purifiers, 'id'));
$only = (int) get('only');
if (in_array($only, $ids, true)) {
    $ids = [$only];
} else {
    $only = 0;
}
$perPage = 30;
$total = 0;
$list = [];
$current = max(1, (int) get('p', '1'));
if ($ids) {
    $where = 'a.purifier_id IN (' . implode(',', $ids) . ')' . ($status === 'all' ? '' : " AND a.status = '$status'");
    $total = (int) value("SELECT COUNT(*) FROM alerts a WHERE $where");
    $current = min($current, max(1, (int) ceil($total / $perPage)));
    $list = rows("SELECT a.*, p.name AS purifier_name FROM alerts a JOIN purifiers p ON p.id = a.purifier_id WHERE $where
        ORDER BY a.status, FIELD(a.severity, 'critical', 'warning', 'info') * (a.status = 'open'), a.last_seen_at DESC LIMIT $perPage OFFSET " . ($current - 1) * $perPage);
}
$levels = ['critical' => 'Urgent', 'warning' => 'Warning', 'info' => 'Reminder'];
?>
<form class="filters" method="get" action="index.php">
    <input type="hidden" name="page" value="alerts">
    <label>Show <select class="form-select" name="status" data-autosubmit><?= options($statuses, $status) ?></select></label>
    <label>Purifier <select class="form-select" name="only" data-autosubmit><?= options([0 => 'All purifiers'] + array_column($purifiers, 'name', 'id'), (string) $only) ?></select></label>
</form>
<section class="panel">
    <?php if (!$list): ?><p class="empty"><?= $status === 'open' ? 'There are no open alerts.' : 'There are no alerts to show.' ?></p><?php else: ?>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Level</th><th>What happened</th><th>Purifier</th><th>First seen</th><th>Last seen</th><th class="n">Times</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($list as $a): ?>
            <tr>
                <td><?= badge($a['severity'], $levels[$a['severity']]) ?></td>
                <td class="wide"><?= e($a['message']) ?></td>
                <td><?= e($a['purifier_name']) ?></td>
                <td class="nowrap"><?= e(show_time($a['created_at'], 'd M Y, h:i A')) ?></td>
                <td class="nowrap"><?= e(show_time($a['last_seen_at'], 'd M Y, h:i A')) ?></td>
                <td class="n"><?= num($a['occurrences']) ?></td>
                <td><?php if ($a['status'] === 'open'): ?>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-sm btn-outline-primary">Close alert</button></form>
                <?php else: ?>Closed<br><span class="muted"><?= e($a['resolved_by']) ?></span><?php endif ?></td>
            </tr>
        <?php endforeach ?></tbody>
    </table></div>
    <div class="table-foot"><span><?= num($total) ?> alerts</span><?= pager($total, $perPage, $current, 'alerts', ['status' => $status, 'only' => $only]) ?></div>
    <?php endif ?>
</section>
