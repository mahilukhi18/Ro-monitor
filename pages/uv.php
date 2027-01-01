<?php
defined('AQUA') or exit;
$title = 'UV lamp';
if ($isPost) {
    $type = post('type');
    if (in_array($type, ['uv_clean', 'uv_lamp'], true)) {
        record_maintenance($purifier, $type, post('notes'), (int) $user['id']);
        if ($type === 'uv_lamp') {
            run_analysis((int) $purifier['id']);
        }
        log_activity('maintenance', $purifier['name'] . ': ' . MAINTENANCE_TYPES[$type]);
        flash(MAINTENANCE_TYPES[$type] . '. The record was saved.');
    }
    redirect(url('uv'));
}
$lamp = active_filters((int) $purifier['id'])['uv_lamp'];
$rated = sim_params()['uv_lamp_rated_hours'];
$used = uv_hours_used((int) $purifier['id'], $lamp['installed_at']);
$left = max(0, $rated - $used);
$perDay = uv_hours_per_day($purifier);
$daysLeft = $left / max(1, $perDay);
[$state, $stateLabel] = life_state($daysLeft);
$last = latest_reading((int) $purifier['id']);
$cleaned = last_uv_clean($purifier, $lamp['installed_at']);
$nextClean = strtotime($cleaned) + sim_params()['uv_clean_interval_days'] * 86400;
$end = (new DateTimeImmutable($purifier['sim_clock']))->modify('tomorrow');
$daily = report_rows((int) $purifier['id'], 'weekly', ['from' => $end->modify('-30 days')->format(SQL_TIME), 'to' => $end->format(SQL_TIME)]);
$history = rows(
    "SELECT m.*, u.name AS user_name FROM maintenance_logs m LEFT JOIN users u ON u.id = m.user_id
     WHERE m.purifier_id = ? AND m.type IN ('uv_clean', 'uv_lamp') ORDER BY m.performed_at DESC, m.id DESC LIMIT 30",
    [$purifier['id']]
);
?>
<section class="panel">
    <p class="verdict">
        <?php if (!$last): ?>There are no readings yet, so the lamp status is unknown.
        <?php elseif ($last['uv_on']): ?><?= badge('good', 'Lamp is ON') ?> at <?= e(show_time($last['recorded_at'])) ?>
        <?php else: ?><?= badge('critical', 'Lamp is OFF') ?> at <?= e(show_time($last['recorded_at'])) ?>. Water is not getting UV treatment in this simulation.
        <?php endif ?>
    </p>
    <dl class="stats">
        <?= figure('Hours used', num($used), 'hours', 'Since ' . show_time($lamp['installed_at'], 'd M Y')) ?>
        <?= figure('Hours left', num($left), 'hours', 'Rated life ' . num($rated) . ' hours') ?>
        <?= figure('Estimated replacement', date('d M Y', strtotime($purifier['sim_clock']) + (int) ($daysLeft * 86400)), '', $stateLabel) ?>
        <?= figure('Next cleaning', date('d M Y', $nextClean), '', $nextClean < strtotime($purifier['sim_clock']) ? 'Overdue' : 'Last done ' . show_time($cleaned, 'd M Y')) ?>
    </dl>
    <div class="meter" data-state="<?= $state ?>" role="img" aria-label="<?= num($used / $rated * 100) ?>% of lamp life used"><span style="width:<?= min(100, round($used / $rated * 100, 1)) ?>%"></span></div>
    <p class="muted mb-0"><?= num($used / $rated * 100) ?>% of lamp life used. This figure comes from counted hours, not from the AI model.</p>
</section>
<div class="split">
    <div class="stack">
        <?php if ($daily): ?>
        <section class="panel">
            <h2>Lamp hours per day, last 30 days</h2>
            <?= chart('UV lamp hours per day', ['type' => 'bar', 'labels' => array_map(fn($r) => date('d M', strtotime($r['bucket'])), $daily), 'unit' => 'hours', 'zero' => true, 'max' => 24, 'series' => [
                ['name' => 'Lamp hours', 'color' => 'pure', 'data' => array_map(fn($r) => round((float) $r['uv_hours'], 1), $daily)],
            ]]) ?>
        </section>
        <?php endif ?>
        <section class="panel">
            <h2>UV maintenance history</h2>
            <?php if (!$history): ?><p class="empty">Nothing is recorded yet. Save a cleaning or a lamp change and it will be listed here.</p><?php else: ?>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>Date</th><th>Work done</th><th>Notes</th><th>Recorded by</th></tr></thead>
                <tbody><?php foreach ($history as $m): ?>
                    <tr><td class="nowrap"><?= e(show_time($m['performed_at'])) ?></td><td><?= e(MAINTENANCE_TYPES[$m['type']]) ?></td><td><?= e($m['notes']) ?></td><td><?= e($m['user_name'] ?? 'Deleted user') ?></td></tr>
                <?php endforeach ?></tbody>
            </table></div>
            <?php endif ?>
        </section>
    </div>
    <section class="panel">
        <h2>Record maintenance</h2>
        <form method="post" data-busy="Saving">
            <?= csrf_field() ?>
            <div class="mb-3"><label class="form-label" for="type">Work done</label>
                <select class="form-select" id="type" name="type"><?= options(['uv_clean' => 'UV chamber cleaned', 'uv_lamp' => 'UV lamp replaced'], 'uv_clean') ?></select></div>
            <?= field('notes', 'Notes (optional)', '', [], 'type="text" maxlength="255"') ?>
            <button class="btn btn-primary">Save record</button>
        </form>
    </section>
</div>
