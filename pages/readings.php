<?php
defined('AQUA') or exit;
$title = 'Readings';
$from = parse_date(get('from'));
$to = parse_date(get('to'));
$source = in_array(get('source'), ['simulated', 'manual'], true) ? get('source') : '';
$unusual = get('unusual') === '1';

$where = 'purifier_id = ?';
$params = [$purifier['id']];
if ($from) {
    $where .= ' AND recorded_at >= ?';
    $params[] = $from->format(SQL_TIME);
}
if ($to) {
    $where .= ' AND recorded_at < ?';
    $params[] = $to->modify('+1 day')->format(SQL_TIME);
}
if ($source) {
    $where .= ' AND source = ?';
    $params[] = $source;
}
if ($unusual) {
    $where .= ' AND is_anomaly = 1';
}
$perPage = 48;
$total = (int) value("SELECT COUNT(*) FROM readings WHERE $where", $params);
$current = max(1, min((int) get('p', '1'), max(1, (int) ceil($total / $perPage))));
$list = rows("SELECT * FROM readings WHERE $where ORDER BY recorded_at DESC LIMIT $perPage OFFSET " . ($current - 1) * $perPage, $params);
$query = array_filter(['from' => $from?->format('Y-m-d'), 'to' => $to?->format('Y-m-d'), 'source' => $source, 'unusual' => $unusual ? '1' : '']);
?>
<section class="panel">
    <form class="filters" method="get" action="index.php">
        <input type="hidden" name="page" value="readings">
        <label>From <input class="form-control" type="date" name="from" value="<?= e($query['from'] ?? '') ?>"></label>
        <label>To <input class="form-control" type="date" name="to" value="<?= e($query['to'] ?? '') ?>"></label>
        <label>Source <select class="form-select" name="source"><?= options(['' => 'All', 'simulated' => 'Simulated', 'manual' => 'Entered by hand'], $source) ?></select></label>
        <div class="form-check"><input class="form-check-input" type="checkbox" id="unusual" name="unusual" value="1"<?= $unusual ? ' checked' : '' ?>><label class="form-check-label" for="unusual">Unusual only</label></div>
        <button class="btn btn-outline-primary">Apply</button>
        <a class="btn btn-primary ms-auto" href="<?= url('add_reading') ?>">Add a reading</a>
    </form>
    <?php if (!$list): ?>
        <p class="empty"><?= $query ? 'No readings match these filters.' : 'There are no readings yet. Start the simulator on the dashboard, or add one by hand.' ?></p>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Time</th><th class="n">Input, ppm</th><th class="n">Output, ppm</th><th class="n">Reduction, %</th><th>UV lamp</th><th class="n">Water, litres</th><th>Source</th><th>AI check</th></tr></thead>
            <tbody>
            <?php foreach ($list as $r): ?>
                <tr>
                    <td class="nowrap"><?= e(show_time($r['recorded_at'])) ?></td>
                    <td class="n"><?= num($r['input_tds']) ?></td>
                    <td class="n"><?= num($r['output_tds'], 1) ?></td>
                    <td class="n"><?= num($r['reduction_pct'], 1) ?></td>
                    <td><?= $r['uv_on'] ? 'ON' : badge('critical', 'OFF') ?></td>
                    <td class="n"><?= num($r['litres'], 2) ?></td>
                    <td><?= $r['source'] === 'manual' ? 'By hand' : 'Simulated' ?></td>
                    <td><?= $r['is_anomaly'] ? badge('warning', $r['anomaly_reason']) : ($r['ml_checked'] ? 'Usual' : 'Not checked yet') ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <div class="table-foot"><span><?= num($total) ?> readings</span><?= pager($total, $perPage, $current, 'readings', $query) ?></div>
    <?php endif ?>
</section>
