<?php
defined('AQUA') or exit;
$title = 'Reports';
$periods = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'];
$period = isset($periods[get('period')]) ? get('period') : 'weekly';
$date = parse_date(get('date')) ?? new DateTimeImmutable(substr($purifier['sim_clock'], 0, 10));
$range = report_period($period, $date);
$s = period_summary((int) $purifier['id'], $range['from'], $range['to']);
$list = report_rows((int) $purifier['id'], $period, $range);
$alerts = rows(
    'SELECT * FROM alerts WHERE purifier_id = ? AND created_at < ? AND last_seen_at >= ? ORDER BY created_at DESC LIMIT 50',
    [$purifier['id'], $range['to'], $range['from']]
);
$labels = array_map(fn($r) => date($period === 'daily' ? 'h A' : 'd M', strtotime($r['bucket'])), $list);
$column = fn(string $k) => array_map(fn($r) => round((float) $r[$k], 1), $list);
$query = ['purifier' => $purifier['id'], 'period' => $period, 'date' => $date->format('Y-m-d')];
?>
<form class="filters no-print" method="get" action="index.php">
    <input type="hidden" name="page" value="reports">
    <label>Report <select class="form-select" name="period" data-autosubmit><?= options($periods, $period) ?></select></label>
    <label>Includes date <input class="form-control" type="date" name="date" value="<?= $date->format('Y-m-d') ?>" required></label>
    <button class="btn btn-outline-primary">Show</button>
    <?php if ($list): ?>
    <div class="ms-auto d-flex gap-2">
        <a class="btn btn-primary" href="export.php?<?= e(http_build_query($query)) ?>">Download CSV</a>
        <button class="btn btn-outline-primary" type="button" data-print>Print or save as PDF</button>
    </div>
    <?php endif ?>
</form>
<section class="panel">
    <h2><?= e($range['title']) ?></h2>
    <p class="muted"><?= e(implode(', ', array_filter([$purifier['name'], $purifier['location'], $purifier['model']]))) ?></p>
    <?php if (!$list): ?><p class="empty">There are no readings in this period. Choose another date.</p><?php else: ?>
    <dl class="stats">
        <?= figure('Average input TDS', num($s['input_avg']), 'ppm', num($s['input_min']) . ' to ' . num($s['input_max'])) ?>
        <?= figure('Average output TDS', num($s['output_avg'], 1), 'ppm', num($s['output_min']) . ' to ' . num($s['output_max'])) ?>
        <?= figure('Average TDS reduction', num($s['reduction_avg'], 1), '%', 'Lowest ' . num($s['reduction_min'], 1) . '%') ?>
        <?= figure('Water used', num($s['litres'], 1), 'litres') ?>
        <?= figure('UV lamp hours', num($s['uv_hours']), 'hours') ?>
        <?= figure('Unusual readings', num($s['anomalies']), '', 'of ' . num($s['readings'])) ?>
    </dl>
    <h3>Output TDS, ppm</h3>
    <?= chart('Output TDS in this period', ['labels' => $labels, 'unit' => 'ppm', 'series' => [['name' => 'Output TDS', 'color' => 'pure', 'data' => $column('output_avg')]], 'limit' => ['value' => (float) $purifier['output_limit'], 'label' => 'Limit']]) ?>
    <h3>Water used, litres</h3>
    <?= chart('Water used in this period', ['type' => 'bar', 'labels' => $labels, 'unit' => 'litres', 'zero' => true, 'series' => [['name' => 'Water used', 'color' => 'pure', 'data' => $column('litres')]]], 'chart-small') ?>
    <?php endif ?>
</section>
<?php if ($list): ?>
<section class="panel">
    <h2>Figures</h2>
    <div class="table-responsive"><table class="table">
        <thead><tr><th><?= $period === 'daily' ? 'Hour' : 'Date' ?></th><th class="n">Input, ppm</th><th class="n">Output, ppm</th><th class="n">Reduction, %</th><th class="n">Water, litres</th><th class="n">UV hours</th><th class="n">Unusual</th></tr></thead>
        <tbody><?php foreach ($list as $r): ?>
            <tr><td class="nowrap"><?= e(show_time($r['bucket'], $period === 'daily' ? 'h:i A' : 'D, d M Y')) ?></td><td class="n"><?= num($r['input_avg']) ?></td><td class="n"><?= num($r['output_avg'], 1) ?></td><td class="n"><?= num($r['reduction_avg'], 1) ?></td><td class="n"><?= num($r['litres'], 1) ?></td><td class="n"><?= num($r['uv_hours'], 1) ?></td><td class="n"><?= num($r['anomalies']) ?></td></tr>
        <?php endforeach ?></tbody>
    </table></div>
    <h2 class="mt-4">Alerts in this period</h2>
    <?php if (!$alerts): ?><p class="empty">No alerts.</p><?php else: ?>
    <ul class="plain-list"><?php foreach ($alerts as $a): ?><li><span class="nowrap"><?= e(show_time($a['created_at'], 'd M, h:i A')) ?></span><span><?= e($a['message']) ?></span></li><?php endforeach ?></ul>
    <?php endif ?>
</section>
<?php endif ?>
