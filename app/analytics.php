<?php
defined('AQUA') or exit;

const CHART_RANGES = ['24h' => ['Last 24 hours', 24], '3d' => ['Last 3 days', 72], '7d' => ['Last 7 days', 168], '30d' => ['Last 30 days', 720]];

function latest_reading(int $purifierId): ?array
{
    return row('SELECT * FROM readings WHERE purifier_id = ? ORDER BY recorded_at DESC LIMIT 1', [$purifierId]);
}

/** Readings as chart points. Long ranges are averaged so a chart stays readable. */
function chart_points(array $p, int $hours): array
{
    $since = date(SQL_TIME, strtotime($p['sim_clock']) - $hours * 3600);
    $bucket = $hours > 168 ? 6 : 1; // hours per point
    $points = [];
    foreach (rows('SELECT recorded_at, input_tds, output_tds, reduction_pct, is_anomaly FROM readings WHERE purifier_id = ? AND recorded_at > ? ORDER BY recorded_at', [$p['id'], $since]) as $r) {
        $t = strtotime($r['recorded_at']);
        $key = $bucket === 1 ? $r['recorded_at'] : date('Y-m-d ', $t) . intdiv((int) date('G', $t), $bucket);
        $points[$key]['t'] ??= $r['recorded_at'];
        $points[$key]['rows'][] = $r;
    }
    $avg = fn(array $rows, string $k) => round(array_sum(array_column($rows, $k)) / count($rows), 1);
    return array_map(fn($x) => [
        't' => $x['t'],
        'input' => $avg($x['rows'], 'input_tds'),
        'output' => $avg($x['rows'], 'output_tds'),
        'reduction' => $avg($x['rows'], 'reduction_pct'),
        'anomaly' => (bool) array_sum(array_column($x['rows'], 'is_anomaly')),
    ], array_values($points));
}

const SUMMARY_SQL = 'COUNT(*) AS readings,
    AVG(input_tds) AS input_avg, MIN(input_tds) AS input_min, MAX(input_tds) AS input_max,
    AVG(output_tds) AS output_avg, MIN(output_tds) AS output_min, MAX(output_tds) AS output_max,
    AVG(reduction_pct) AS reduction_avg, MIN(reduction_pct) AS reduction_min,
    COALESCE(SUM(litres), 0) AS litres, COALESCE(SUM(uv_hours), 0) AS uv_hours, COALESCE(SUM(is_anomaly), 0) AS anomalies';

function period_summary(int $purifierId, string $from, string $to): array
{
    return row('SELECT ' . SUMMARY_SQL . ' FROM readings WHERE purifier_id = ? AND recorded_at >= ? AND recorded_at < ?', [$purifierId, $from, $to]);
}

/** Everything the live dashboard needs, in one reply. */
function snapshot(array $p, string $range): array
{
    $last = latest_reading((int) $p['id']);
    $clock = strtotime($p['sim_clock']);
    $day = date('Y-m-d 00:00:00', $clock);
    $filters = [];
    foreach (active_filters((int) $p['id']) as $type => $f) {
        $days = $f['predicted_days'] === null ? null : (float) $f['predicted_days'];
        [$state, $label] = life_state($days);
        $age = max(0, ($clock - strtotime($f['installed_at'])) / 86400);
        $filters[] = [
            'type' => $type, 'label' => FILTER_LABELS[$type], 'life' => life_text($days), 'state' => $state, 'state_label' => $label,
            'left_pct' => $days === null ? 0 : round($days / max(1, $days + $age) * 100),
        ];
    }
    return [
        'clock' => show_time($p['sim_clock']),
        'scenario' => $p['scenario'],
        'uv_switch' => (bool) $p['uv_switch'],
        'engine' => engine_label($p['last_engine']),
        'analysis_age_hours' => $p['last_analysis_at'] ? ($clock - strtotime($p['last_analysis_at'])) / 3600 : null,
        'last' => $last ? [
            'input' => (float) $last['input_tds'], 'output' => (float) $last['output_tds'], 'reduction' => (float) $last['reduction_pct'],
            'uv_on' => (bool) $last['uv_on'], 'source' => $last['source'],
        ] : null,
        'limits' => ['output' => (float) $p['output_limit'], 'input' => (float) $p['input_limit'], 'reduction' => (float) $p['min_reduction']],
        'litres_today' => (float) value('SELECT COALESCE(SUM(litres), 0) FROM readings WHERE purifier_id = ? AND recorded_at >= ?', [$p['id'], $day]),
        'filters' => $filters,
        'alerts' => array_map(fn($a) => [
            'severity' => $a['severity'], 'message' => $a['message'], 'time' => show_time($a['last_seen_at'], 'd M, h:i A'),
        ], rows("SELECT * FROM alerts WHERE purifier_id = ? AND status = 'open' ORDER BY FIELD(severity, 'critical', 'warning', 'info'), last_seen_at DESC LIMIT 5", [$p['id']])),
        'alert_count' => open_alert_count(),
        'points' => chart_points($p, CHART_RANGES[$range][1] ?? 72),
    ];
}

/** Start, end and title of a report that includes $date. */
function report_period(string $period, DateTimeImmutable $date): array
{
    [$from, $to] = match ($period) {
        'weekly' => [$date->modify('monday this week'), $date->modify('monday this week')->modify('+7 days')],
        'monthly' => [$date->modify('first day of this month'), $date->modify('first day of next month')],
        default => [$date, $date->modify('+1 day')],
    };
    $title = match ($period) {
        'weekly' => 'Weekly report, ' . $from->format('d M') . ' to ' . $to->modify('-1 day')->format('d M Y'),
        'monthly' => 'Monthly report, ' . $from->format('F Y'),
        default => 'Daily report, ' . $from->format('d F Y'),
    };
    return ['from' => $from->format(SQL_TIME), 'to' => $to->format(SQL_TIME), 'title' => $title];
}

/** Report rows: one per hour in a daily report, otherwise one per day. */
function report_rows(int $purifierId, string $period, array $range): array
{
    $format = $period === 'daily' ? '%Y-%m-%d %H:00' : '%Y-%m-%d';
    return rows(
        "SELECT DATE_FORMAT(recorded_at, '$format') AS bucket, " . SUMMARY_SQL . ' FROM readings
         WHERE purifier_id = ? AND recorded_at >= ? AND recorded_at < ? GROUP BY bucket ORDER BY bucket',
        [$purifierId, $range['from'], $range['to']]
    );
}
