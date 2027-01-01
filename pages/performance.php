<?php
defined('AQUA') or exit;
$title = 'RO performance';
$choices = ['14' => 'Last 14 days', '30' => 'Last 30 days', '90' => 'Last 90 days'];
$days = isset($choices[get('days')]) ? get('days') : '30';
$end = (new DateTimeImmutable($purifier['sim_clock']))->modify('tomorrow');
$range = ['from' => $end->modify("-$days days")->format(SQL_TIME), 'to' => $end->format(SQL_TIME)];
$before = ['from' => $end->modify('-' . 2 * $days . ' days')->format(SQL_TIME), 'to' => $range['from']];

$daily = report_rows((int) $purifier['id'], 'weekly', $range);
$now = period_summary((int) $purifier['id'], $range['from'], $range['to']);
$old = period_summary((int) $purifier['id'], $before['from'], $before['to']);

/** Straight-line trend of daily reduction, in points per 30 days. */
$trend = null;
if (($n = count($daily)) >= 5) {
    $y = array_map(fn($r) => (float) $r['reduction_avg'], $daily);
    $meanX = ($n - 1) / 2;
    $meanY = array_sum($y) / $n;
    $top = $bottom = 0;
    foreach ($y as $x => $value) {
        $top += ($x - $meanX) * ($value - $meanY);
        $bottom += ($x - $meanX) ** 2;
    }
    $trend = $top / $bottom * 30;
}
$verdict = match (true) {
    $trend === null => 'At least five days of readings are needed to show a trend.',
    $trend < -3 => sprintf('TDS reduction is falling by about %.1f points every 30 days. Check the RO membrane.', -$trend),
    $trend < -0.5 => sprintf('TDS reduction is falling slowly, by about %.1f points every 30 days. This is usual as a membrane ages.', -$trend),
    $trend > 0.5 => sprintf('TDS reduction is improving by about %.1f points every 30 days.', $trend),
    default => 'TDS reduction is steady over this period.',
};
$compare = fn(string $k, string $unit) => $old['readings'] && $now['readings']
    ? sprintf('%+.1f %s from the %s days before', $now[$k] - $old[$k], $unit, $days) : '';
$labels = array_map(fn($r) => date('d M', strtotime($r['bucket'])), $daily);
$column = fn(string $k) => array_map(fn($r) => round((float) $r[$k], 1), $daily);
$unusual = rows('SELECT * FROM readings WHERE purifier_id = ? AND is_anomaly = 1 AND recorded_at >= ? ORDER BY recorded_at DESC LIMIT 8', [$purifier['id'], $range['from']]);
?>
<form class="filters" method="get" action="index.php">
    <input type="hidden" name="page" value="performance">
    <label>Period <select class="form-select" name="days" data-autosubmit><?= options($choices, $days) ?></select></label>
</form>
<?php if (!$daily): ?>
    <section class="panel"><p class="empty">There are no readings in this period. Start the simulator on the dashboard, or add a reading by hand.</p></section>
<?php else: ?>
<section class="panel">
    <p class="verdict"><?= e($verdict) ?></p>
    <dl class="stats">
        <?= figure('Average TDS reduction', num($now['reduction_avg'], 1), '%', $compare('reduction_avg', 'points')) ?>
        <?= figure('Average input TDS', num($now['input_avg']), 'ppm', $compare('input_avg', 'ppm')) ?>
        <?= figure('Average output TDS', num($now['output_avg'], 1), 'ppm', $compare('output_avg', 'ppm')) ?>
        <?= figure('Unusual readings', num($now['anomalies']), '', $old['readings'] ? num($old['anomalies']) . " in the $days days before" : '') ?>
    </dl>
</section>
<section class="panel">
    <h2>Input and output TDS, daily average in ppm</h2>
    <?= chart('Daily average input and output TDS', ['labels' => $labels, 'unit' => 'ppm', 'zero' => true, 'series' => [
        ['name' => 'Input TDS', 'color' => 'raw', 'data' => $column('input_avg')],
        ['name' => 'Output TDS', 'color' => 'pure', 'data' => $column('output_avg')],
    ]]) ?>
    <h2 class="mt-4">TDS reduction, daily average in %</h2>
    <p class="muted">Reduction = (input TDS − output TDS) ÷ input TDS × 100</p>
    <?= chart('Daily average TDS reduction', ['labels' => $labels, 'unit' => '%', 'series' => [
        ['name' => 'TDS reduction', 'color' => 'pure', 'data' => $column('reduction_avg')],
    ], 'limit' => ['value' => (float) $purifier['min_reduction'], 'label' => 'Minimum']]) ?>
    <details class="table-view"><summary>Show daily figures as a table</summary>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Date</th><th class="n">Input, ppm</th><th class="n">Output, ppm</th><th class="n">Reduction, %</th><th class="n">Water, litres</th></tr></thead>
            <tbody><?php foreach (array_reverse($daily) as $r): ?>
                <tr><td><?= e(show_time($r['bucket'], 'd M Y')) ?></td><td class="n"><?= num($r['input_avg']) ?></td><td class="n"><?= num($r['output_avg'], 1) ?></td><td class="n"><?= num($r['reduction_avg'], 1) ?></td><td class="n"><?= num($r['litres'], 1) ?></td></tr>
            <?php endforeach ?></tbody>
        </table></div>
    </details>
</section>
<section class="panel">
    <h2>Unusual readings in this period</h2>
    <?php if (!$unusual): ?><p class="empty">The AI model found nothing unusual.</p><?php else: ?>
    <ul class="plain-list"><?php foreach ($unusual as $r): ?>
        <li><span class="nowrap"><?= e(show_time($r['recorded_at'])) ?></span><span><?= e($r['anomaly_reason']) ?> (input <?= num($r['input_tds']) ?> ppm, output <?= num($r['output_tds']) ?> ppm)</span></li>
    <?php endforeach ?></ul>
    <?php endif ?>
</section>
<?php endif ?>
