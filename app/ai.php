<?php
/**
 * Connects PHP to the Python models in ml/.
 * If Python cannot run (for example on basic free hosting), a simpler formula
 * in PHP takes over, and the pages say that it was used.
 */
defined('AQUA') or exit;

const ENGINE_ML = 'python-ml';
const ENGINE_BASIC = 'php-basic';
const READINGS_PER_ANALYSIS = 3000;
const ANOMALY_ALERT_DAYS = 3;

function python_path(): ?string
{
    $set = $GLOBALS['config']['python'];
    if ($set !== '') {
        return $set;
    }
    foreach (['runtime/python.exe', '.venv/Scripts/python.exe', '.venv/bin/python'] as $path) {
        if (is_file(APP_ROOT . "/ml/$path")) {
            return APP_ROOT . "/ml/$path";
        }
    }
    return PHP_OS_FAMILY === 'Windows' ? null : 'python3';
}

/** Send a request to ml/predict.py. Returns null when Python is not usable. */
function run_python(array $request): ?array
{
    $python = python_path();
    if (!$python || !function_exists('proc_open') || !is_file(APP_ROOT . '/ml/model/aquasense.joblib')) {
        return null;
    }
    $errorLog = tempnam(sys_get_temp_dir(), 'aqua');
    $process = @proc_open(
        [$python, APP_ROOT . '/ml/predict.py'],
        [['pipe', 'r'], ['pipe', 'w'], ['file', $errorLog, 'w']],
        $pipes,
        APP_ROOT . '/ml'
    );
    if (!is_resource($process)) {
        @unlink($errorLog);
        return null;
    }
    fwrite($pipes[0], json_encode($request));
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($process);

    $reply = json_decode((string) $output, true);
    if (empty($reply['ok'])) {
        error_log('AquaSense: Python analysis failed. ' . ($reply['error'] ?? '') . ' ' . file_get_contents($errorLog));
        $reply = null;
    }
    @unlink($errorLog);
    return $reply;
}

/** What the model is told about each filter. The simulator's hidden wear is not included. */
function filter_model_input(array $p, array $filters): array
{
    $clock = $p['sim_clock'];
    $recent = row(
        'SELECT AVG(input_tds) AS tds, SUM(litres) AS litres, MIN(recorded_at) AS first FROM readings
         WHERE purifier_id = ? AND is_anomaly = 0 AND recorded_at > ?',
        [$p['id'], date(SQL_TIME, strtotime($clock) - 14 * 86400)]
    );
    $recentReduction = value(
        'SELECT AVG(reduction_pct) FROM (SELECT reduction_pct FROM readings WHERE purifier_id = ? AND is_anomaly = 0
         ORDER BY recorded_at DESC LIMIT 72) t',
        [$p['id']]
    );
    $days = $recent['first'] ? (strtotime($clock) - strtotime($recent['first'])) / 86400 : 0;

    $input = [];
    foreach ($filters as $type => $f) {
        if ($type === 'uv_lamp') {
            continue;
        }
        $input[] = [
            'id' => (int) $f['id'],
            'filter_type' => $type,
            'days_used' => max(0, (strtotime($clock) - strtotime($f['installed_at'])) / 86400),
            'litres_used' => (float) value(
                'SELECT COALESCE(SUM(litres), 0) FROM readings WHERE purifier_id = ? AND recorded_at > ?',
                [$p['id'], $f['installed_at']]
            ),
            // Less than three days of readings says little about habits, so use the household's own estimate.
            'litres_per_day' => $days >= 3 ? $recent['litres'] / $days : (float) $p['daily_litres'],
            'avg_input_tds' => (float) ($recent['tds'] ?? $p['base_tds']),
            'recent_reduction' => (float) ($recentReduction ?? sim_params()['base_reduction_pct']),
        ];
    }
    return $input;
}

/** Filter life from rated litres and days only. No learning involved. */
function basic_filter_life(array $f): array
{
    $used = wear_step($f['filter_type'], $f['litres_used'], $f['days_used'] * 24, $f['avg_input_tds'], 1);
    $perDay = wear_step($f['filter_type'], $f['litres_per_day'], 24, $f['avg_input_tds'], 1);
    $days = max(0, (1 - $used) / $perDay);
    return ['id' => $f['id'], 'days' => round($days, 1), 'low' => round($days * 0.75, 1), 'high' => round($days * 1.25, 1)];
}

/** Flag readings far from the median of the readings before them. */
function basic_anomalies(array $readings): array
{
    $found = [];
    foreach ($readings as $i => $r) {
        if (!$r['score'] || $i < 12) {
            continue;
        }
        $before = array_slice($readings, max(0, $i - 72), min($i, 72));
        foreach (['input_tds' => 'Input TDS', 'output_tds' => 'Output TDS'] as $key => $label) {
            $values = array_column($before, $key);
            sort($values);
            $median = max(1, $values[intdiv(count($values), 2)]);
            $change = ($r[$key] / $median - 1) * 100;
            if (abs($change) > ($key === 'input_tds' ? 20 : 45)) {
                $found[] = [
                    'id' => $r['id'], 'score' => round(abs($change) / 100, 4),
                    'reason' => sprintf('%s is %.0f%% %s its recent level', $label, abs($change), $change > 0 ? 'above' : 'below'),
                ];
                break;
            }
        }
    }
    return $found;
}

/** Analyse one purifier and save the results. */
function run_analysis(int $purifierId): array
{
    $p = row('SELECT * FROM purifiers WHERE id = ?', [$purifierId]);
    $filters = active_filters($purifierId);
    $filterInput = filter_model_input($p, $filters);

    $readings = array_reverse(rows(
        'SELECT id, input_tds, output_tds, recorded_at, ml_checked FROM readings WHERE purifier_id = ? ORDER BY recorded_at DESC LIMIT '
        . READINGS_PER_ANALYSIS,
        [$purifierId]
    ));
    $modelReadings = array_map(fn($r) => [
        'id' => (int) $r['id'], 'input_tds' => (float) $r['input_tds'], 'output_tds' => (float) $r['output_tds'],
        'score' => !$r['ml_checked'],
    ], $readings);

    $reply = run_python(['filters' => $filterInput, 'readings' => $modelReadings]);
    $engine = $reply ? ENGINE_ML : ENGINE_BASIC;
    $reply ??= [
        'filters' => array_map('basic_filter_life', $filterInput),
        'anomalies' => basic_anomalies($modelReadings),
    ];

    $clock = $p['sim_clock'];
    $uvHours = uv_hours_used($purifierId, $filters['uv_lamp']['installed_at']);
    $uvDaily = uv_hours_per_day($p);
    $uvDays = round(max(0, sim_params()['uv_lamp_rated_hours'] - $uvHours) / max(1, $uvDaily), 1);
    $reply['filters'][] = ['id' => (int) $filters['uv_lamp']['id'], 'days' => $uvDays, 'low' => null, 'high' => null];

    transaction(function () use ($p, $purifierId, $filters, $reply, $readings, $engine, $clock) {
        $alerts = new AlertBook($purifierId);
        $types = array_column($filters, 'type', 'id');
        foreach ($reply['filters'] as $r) {
            q(
                'UPDATE filters SET predicted_days = ?, predicted_low = ?, predicted_high = ?, predicted_at = ? WHERE id = ?',
                [$r['days'], $r['low'], $r['high'], $clock, $r['id']]
            );
            $type = $types[$r['id']];
            [$state] = life_state((float) $r['days']);
            if ($state === 'good') {
                $alerts->clear('filter_' . $type, $clock);
            } else {
                $label = FILTER_LABELS[$type];
                $alerts->raise('filter_' . $type, $state, $state === 'critical'
                    ? "$label has reached the end of its estimated life. Replace it now."
                    : sprintf('%s has about %d days left. Estimated replacement date: %s.', $label, round($r['days']),
                        date('d M Y', strtotime($clock) + (int) ($r['days'] * 86400))), $clock);
            }
        }

        // Keep chunks small enough for every MySQL host.
        $unchecked = array_column(array_filter($readings, fn($r) => !$r['ml_checked']), 'id');
        foreach (array_chunk($unchecked, 500) as $ids) {
            q('UPDATE readings SET ml_checked = 1 WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        }
        $times = array_column($readings, 'recorded_at', 'id');
        $recent = date(SQL_TIME, strtotime($clock) - ANOMALY_ALERT_DAYS * 86400);
        foreach ($reply['anomalies'] as $a) {
            q(
                'UPDATE readings SET is_anomaly = 1, anomaly_score = ?, anomaly_reason = ? WHERE id = ?',
                [$a['score'], mb_substr($a['reason'], 0, 160), $a['id']]
            );
            if ($times[$a['id']] >= $recent) {
                $alerts->raise('anomaly', 'warning', 'Unusual reading: ' . $a['reason'] . '.', $times[$a['id']]);
            }
        }

        $cleaned = last_uv_clean($p, $filters['uv_lamp']['installed_at']);
        $limit = sim_params()['uv_clean_interval_days'];
        if (strtotime($clock) - strtotime($cleaned) > $limit * 86400) {
            $alerts->raise('uv_clean', 'info', "The UV chamber has not been cleaned for more than $limit days.", $clock);
        }
        $alerts->flush();
        q('UPDATE purifiers SET last_analysis_at = ?, last_engine = ? WHERE id = ?', [$clock, $engine, $purifierId]);
    });

    return ['engine' => $engine, 'checked' => count(array_filter($modelReadings, fn($r) => $r['score'])), 'anomalies' => count($reply['anomalies'])];
}

function uv_hours_used(int $purifierId, string $since): float
{
    return (float) value('SELECT COALESCE(SUM(uv_hours), 0) FROM readings WHERE purifier_id = ? AND recorded_at > ?', [$purifierId, $since]);
}

/** Average lamp hours per day over the last 14 days; 24 until there is enough history. */
function uv_hours_per_day(array $p): float
{
    $from = max(strtotime($p['sim_clock']) - 14 * 86400, strtotime($p['installed_at']));
    $days = (strtotime($p['sim_clock']) - $from) / 86400;
    return $days >= 3 ? min(24, uv_hours_used((int) $p['id'], date(SQL_TIME, $from)) / $days) : 24;
}

/** Last cleaning; fitting a new lamp counts as one. */
function last_uv_clean(array $p, string $lampInstalled): string
{
    $cleaned = value("SELECT MAX(performed_at) FROM maintenance_logs WHERE purifier_id = ? AND type = 'uv_clean'", [$p['id']]);
    return max($cleaned ?: '', $lampInstalled);
}

function engine_label(?string $engine): string
{
    return match ($engine) {
        ENGINE_ML => 'Python machine learning models',
        ENGINE_BASIC => 'Basic PHP formula (Python is not available)',
        default => 'Not analysed yet',
    };
}

function model_metrics(): ?array
{
    $file = APP_ROOT . '/ml/model/metrics.json';
    return is_file($file) ? json_decode(file_get_contents($file), true) : null;
}
