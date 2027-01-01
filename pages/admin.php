<?php
defined('AQUA') or exit;
$title = 'System overview';
$count = fn(string $sql, array $params = []) => num(value($sql, $params));
$python = python_path();
$ready = $python && is_file(APP_ROOT . '/ml/model/aquasense.joblib');
$problems = rows(
    "SELECT p.id, p.name, u.name AS owner, COUNT(a.id) AS alerts, SUM(a.severity = 'critical') AS urgent
     FROM alerts a JOIN purifiers p ON p.id = a.purifier_id JOIN users u ON u.id = p.user_id
     WHERE a.status = 'open' GROUP BY p.id, p.name, u.name ORDER BY urgent DESC, alerts DESC LIMIT 10"
);
$activity = rows('SELECT l.*, u.name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 8');
?>
<section class="panel">
    <dl class="stats">
        <?= figure('Registered users', $count('SELECT COUNT(*) FROM users'), '', $count("SELECT COUNT(*) FROM users WHERE status = 'blocked'") . ' blocked') ?>
        <?= figure('Purifiers', $count('SELECT COUNT(*) FROM purifiers')) ?>
        <?= figure('Readings stored', $count('SELECT COUNT(*) FROM readings'), '', $count("SELECT COUNT(*) FROM readings WHERE source = 'manual'") . ' entered by hand') ?>
        <?= figure('Unusual readings', $count('SELECT COUNT(*) FROM readings WHERE is_anomaly = 1')) ?>
        <?= figure('Open alerts', num($openAlerts = open_alert_count())) ?>
    </dl>
</section>
<div class="two">
    <section class="panel">
        <div class="panel-head"><h2>Purifiers with open alerts</h2><a href="<?= url('alerts') ?>">All alerts</a></div>
        <?php if (!$problems): ?><p class="empty">No purifier has an open alert.</p><?php else: ?>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Purifier</th><th>Owner</th><th class="n">Alerts</th><th class="n">Urgent</th></tr></thead>
            <tbody><?php foreach ($problems as $p): ?>
                <tr><td><a href="<?= e(url('dashboard', ['purifier' => $p['id']])) ?>"><?= e($p['name']) ?></a></td><td><?= e($p['owner']) ?></td><td class="n"><?= num($p['alerts']) ?></td><td class="n"><?= num($p['urgent']) ?></td></tr>
            <?php endforeach ?></tbody>
        </table></div>
        <?php endif ?>
    </section>
    <section class="panel">
        <h2>Services</h2>
        <ul class="plain-list">
            <li><span>Database</span><span><?= badge('good', 'Connected') ?><br><span class="muted"><?= e($config['db_name'] . ' on ' . $config['db_host']) ?></span></span></li>
            <li><span>AI models</span><span><?= $ready ? badge('good', 'Ready') : badge('warning', 'Basic formula in use') ?><br><span class="muted"><?= $ready ? 'Python and trained models found' : 'Python or the trained models are missing' ?></span></span></li>
            <li><span>PHP</span><span><?= e(PHP_VERSION) ?></span></li>
        </ul>
    </section>
</div>
<section class="panel">
    <div class="panel-head"><h2>Recent activity</h2><a href="<?= url('activity') ?>">Full log</a></div>
    <ul class="plain-list"><?php foreach ($activity as $a): ?>
        <li><span class="nowrap"><?= e(show_time($a['created_at'], 'd M, h:i A')) ?></span><span><?= e(($a['name'] ?? 'Guest') . ': ' . str_replace('_', ' ', $a['action'])) ?><?= $a['details'] !== '' ? ' <span class="muted">' . e($a['details']) . '</span>' : '' ?></span></li>
    <?php endforeach ?></ul>
</section>
