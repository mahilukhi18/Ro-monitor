<?php
defined('AQUA') or exit;
$title = 'Filters and AI';
if ($isPost) {
    if (post('action') === 'analyse') {
        $result = run_analysis((int) $purifier['id']);
        flash(sprintf('Analysis finished. %d new readings were checked and %d looked unusual.', $result['checked'], $result['anomalies']));
    } elseif (isset(MAINTENANCE_TYPES[post('type')]) && !str_starts_with(post('type'), 'uv_')) {
        record_maintenance($purifier, post('type'), post('notes'), (int) $user['id']);
        run_analysis((int) $purifier['id']);
        log_activity('maintenance', $purifier['name'] . ': ' . MAINTENANCE_TYPES[post('type')]);
        flash(MAINTENANCE_TYPES[post('type')] . '. The record was saved and the predictions were updated.');
    }
    redirect(url('filters'));
}
$clock = strtotime($purifier['sim_clock']);
$filters = active_filters((int) $purifier['id']);
unset($filters['uv_lamp']);
$usage = array_column(filter_model_input($purifier, $filters), null, 'filter_type');
$isMl = $purifier['last_engine'] === ENGINE_ML;
$metrics = model_metrics();
$history = rows(
    "SELECT m.*, u.name AS user_name FROM maintenance_logs m LEFT JOIN users u ON u.id = m.user_id
     WHERE m.purifier_id = ? AND m.type NOT IN ('uv_clean', 'uv_lamp') ORDER BY m.performed_at DESC, m.id DESC LIMIT 30",
    [$purifier['id']]
);
$advice = function (string $type, ?float $days, array $u): string {
    if ($days === null) {
        return 'Run the analysis to get an estimate.';
    }
    if ($days <= 3) {
        return 'Replace this part now, then record it below.';
    }
    if ($days <= 15) {
        return 'Order a replacement now so that it is ready in time.';
    }
    if ($type === 'membrane' && $u['recent_reduction'] < 80) {
        return sprintf('TDS reduction is down to %.0f%%. Check the membrane for a leak.', $u['recent_reduction']);
    }
    return 'No action is needed yet.';
};
?>
<section class="panel">
    <div class="panel-head">
        <h2>Estimated filter life</h2>
        <form method="post" data-busy="Running analysis"><?= csrf_field() ?><input type="hidden" name="action" value="analyse"><button class="btn btn-primary">Run AI analysis</button></form>
    </div>
    <div class="table-responsive"><table class="table life-table">
        <thead><tr><th>Part</th><th>Estimated life left</th><th>Replace around</th><th class="n">Days used</th><th class="n">Water filtered, litres</th><th>Advice</th></tr></thead>
        <tbody>
        <?php foreach (['sediment', 'carbon', 'membrane'] as $type):
            $f = $filters[$type];
            $u = $usage[$type];
            $days = $f['predicted_days'] === null ? null : (float) $f['predicted_days'];
            [$state, $label] = life_state($days); ?>
            <tr>
                <th scope="row"><?= e(FILTER_LABELS[$type]) ?><br><?= badge($state, $label) ?></th>
                <td><strong><?= e(life_text($days)) ?></strong><?php if ($f['predicted_low'] !== null): ?><br><span class="muted">Likely <?= num($f['predicted_low']) ?> to <?= num($f['predicted_high']) ?> days</span><?php endif ?></td>
                <td class="nowrap"><?= $days === null ? '–' : date('d M Y', strtotime($f['predicted_at']) + (int) ($days * 86400)) ?></td>
                <td class="n"><?= num($u['days_used']) ?></td>
                <td class="n"><?= num($u['litres_used']) ?></td>
                <td><?= e($advice($type, $days, $u)) ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table></div>
    <p class="muted mb-0">Last analysis: <?= e(show_time($purifier['last_analysis_at'])) ?> simulated time. Method: <?= e(engine_label($purifier['last_engine'])) ?>.</p>
</section>

<div class="split">
    <section class="panel">
        <h2>How the AI works</h2>
        <?php if (!$isMl && $purifier['last_engine']): ?>
            <div class="alert alert-warning">Python could not run on this server, so the last analysis used a basic formula. The scores below describe the Python models, not that formula.</div>
        <?php endif ?>
        <?php if (!$metrics): ?><p>The models are not trained yet. Run <strong>ml/setup_ml.bat</strong> once.</p><?php else:
            $life = $metrics['filter_life'];
            $an = $metrics['anomaly']; ?>
        <h3>Filter life: <?= e($life['algorithm']) ?></h3>
        <p>It learns from <?= num($life['train_rows']) ?> simulated filters, using days used, water filtered, daily use, input TDS and recent TDS reduction. On <?= num($life['test_rows']) ?> filters it had not seen, its estimate was <strong><?= num($life['mae_days']) ?> days</strong> off on average. Counting down from the rated life alone was <?= num($life['rule_mae_days']) ?> days off. The true value fell inside the likely range <?= num($life['range_coverage_pct']) ?>% of the time.</p>
        <h3>What matters most to the estimate</h3>
        <?php
        $names = ['recent_reduction' => 'Recent TDS reduction', 'litres_per_day' => 'Water used per day', 'avg_input_tds' => 'Input TDS', 'litres_used' => 'Water filtered so far', 'days_used' => 'Days used'];
        $importance = array_intersect_key($life['importance'], $names);
        $importance['filter type'] = array_sum(array_diff_key($life['importance'], $names));
        arsort($importance);
        $names['filter type'] = 'Filter type';
        foreach ($importance as $k => $share): ?>
            <div class="bar-row"><span><?= e($names[$k]) ?></span><span class="bar"><span style="width:<?= round($share / max($importance) * 100) ?>%"></span></span><span class="n"><?= num($share * 100) ?>%</span></div>
        <?php endforeach ?>
        <h3 class="mt-4">Unusual readings: <?= e($an['algorithm']) ?></h3>
        <p>It compares each reading with the median of the 72 before it. In a test with <?= num($an['test_anomalies']) ?> planted faults in <?= num($an['test_rows']) ?> simulated readings, it found <?= num($an['recall'] * 100) ?>% of them, and <?= num($an['precision'] * 100) ?>% of its warnings were correct.</p>
        <p class="muted mb-0">Trained <?= e($metrics['trained_at']) ?> on simulated data with scikit-learn <?= e($metrics['sklearn']) ?>. Results on a real purifier would differ.</p>
        <?php endif ?>
    </section>
    <section class="panel">
        <h2>Record maintenance</h2>
        <form method="post" data-busy="Saving and updating predictions">
            <?= csrf_field() ?>
            <div class="mb-3"><label class="form-label" for="type">Work done</label>
                <select class="form-select" id="type" name="type"><?= options(array_filter(MAINTENANCE_TYPES, fn($k) => !str_starts_with($k, 'uv_'), ARRAY_FILTER_USE_KEY), '') ?></select>
                <div class="form-text">Recording a replacement restarts that part's life.</div></div>
            <?= field('notes', 'Notes (optional)', '', [], 'type="text" maxlength="255"') ?>
            <button class="btn btn-primary">Save record</button>
        </form>
        <h2 class="mt-4">Filter maintenance history</h2>
        <?php if (!$history): ?><p class="empty">Nothing is recorded yet.</p><?php else: ?>
        <ul class="plain-list"><?php foreach ($history as $m): ?>
            <li><span class="nowrap"><?= e(show_time($m['performed_at'], 'd M Y')) ?></span><span><?= e(MAINTENANCE_TYPES[$m['type']]) ?><?= $m['notes'] !== '' ? '<br><span class="muted">' . e($m['notes']) . '</span>' : '' ?></span></li>
        <?php endforeach ?></ul>
        <?php endif ?>
    </section>
</div>
