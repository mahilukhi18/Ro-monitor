<?php
/** Downloads a report as CSV, which opens in Excel. */
define('AQUA', true);
require __DIR__ . '/app/bootstrap.php';

if (!current_user()) {
    redirect(url('login'));
}
$p = find_purifier((int) get('purifier'));
$date = parse_date(get('date'));
$period = get('period');
if (!$p || !$date || !in_array($period, ['daily', 'weekly', 'monthly'], true)) {
    http_response_code(404);
    exit('This report was not found.');
}
$range = report_period($period, $date);
$s = period_summary((int) $p['id'], $range['from'], $range['to']);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="aquasense-' . $period . '-' . $date->format('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // tells Excel the file is UTF-8

$line = function (array $cells) use ($out) {
    // A leading = + - @ in typed text would run as a formula in Excel.
    $safe = array_map(fn($c) => is_string($c) && !is_numeric($c) && preg_match('/^[=+\-@\t\r]/', $c) ? "'" . $c : $c, $cells);
    fputcsv($out, $safe, ',', '"', '');
};
$n = fn($v, $d = 1) => $v === null ? '' : number_format((float) $v, $d, '.', '');

$line([$range['title']]);
$line(['Purifier', $p['name']]);
$line(['Location', $p['location']]);
$line(['Note', 'Simulated or manually entered data. This is not a drinking-water safety certificate.']);
$line([]);
$line(['Average input TDS (ppm)', $n($s['input_avg'])]);
$line(['Average output TDS (ppm)', $n($s['output_avg'])]);
$line(['Average TDS reduction (%)', $n($s['reduction_avg'])]);
$line(['Water used (litres)', $n($s['litres'])]);
$line(['UV lamp hours', $n($s['uv_hours'])]);
$line(['Unusual readings', (int) $s['anomalies']]);
$line([]);
$line([$period === 'daily' ? 'Hour' : 'Date', 'Readings', 'Input avg (ppm)', 'Output avg (ppm)', 'Output max (ppm)', 'Reduction avg (%)', 'Water (litres)', 'UV hours', 'Unusual readings']);
foreach (report_rows((int) $p['id'], $period, $range) as $r) {
    $line([$r['bucket'], (int) $r['readings'], $n($r['input_avg']), $n($r['output_avg']), $n($r['output_max']), $n($r['reduction_avg']), $n($r['litres']), $n($r['uv_hours']), (int) $r['anomalies']]);
}
log_activity('report_download', "{$p['name']}: {$range['title']}");
