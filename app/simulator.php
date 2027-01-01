<?php
/**
 * Software sensor simulator. It stands in for the TDS probes, UV sensor and
 * flow meter that a real purifier would have. One reading = one simulated hour.
 */
defined('AQUA') or exit;

const MAX_HOURS_PER_RUN = 24 * 60;

function sim_params(): array
{
    static $params = null;
    return $params ??= json_decode(file_get_contents(APP_ROOT . '/ml/simulation_params.json'), true, 512, JSON_THROW_ON_ERROR);
}

function gauss(float $mean = 0, float $sd = 1): float
{
    $u = mt_rand(1, mt_getrandmax()) / mt_getrandmax();
    $v = mt_rand() / mt_getrandmax();
    return $mean + $sd * sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
}

function new_filter(int $purifierId, string $type, string $installedAt): void
{
    q(
        'INSERT INTO filters (purifier_id, type, installed_at, sim_quality) VALUES (?, ?, ?, ?)',
        [$purifierId, $type, $installedAt, exp(gauss(0, sim_params()['quality_sigma']))]
    );
}

function active_filters(int $purifierId): array
{
    return array_column(
        rows('SELECT * FROM filters WHERE purifier_id = ? AND replaced_at IS NULL', [$purifierId]),
        null,
        'type'
    );
}

/** Wear added by some use. Same formula as wear_per_day() in ml/generate_dataset.py. */
function wear_step(string $type, float $litres, float $hours, float $inputTds, float $quality): float
{
    $s = sim_params();
    $f = $s['filters'][$type];
    $factor = 1 + $f['tds_sensitivity'] * ($inputTds - $s['reference_tds']) / $s['reference_tds'];
    $used = $s['usage_weight'] * $litres / $f['rated_litres'] + $s['age_weight'] * ($hours / 24) / $f['rated_days'];
    return $used * max(0.6, min(2.0, $factor)) / $quality;
}

/** Produce the next reading and add the wear it causes to $filters. */
function simulate_hour(array $p, array &$filters, int $time): array
{
    $s = sim_params();
    $hour = (int) date('G', $time);

    $input = $p['base_tds'] * (1
        + $s['input_monthly_swing'] * sin(2 * M_PI * ($time / 86400) / 30 + $p['id'])
        + $s['input_daily_swing'] * sin(2 * M_PI * $hour / 24)
        + gauss(0, $s['input_noise']));

    $reduction = $s['base_reduction_pct'] + gauss(0, $s['reduction_noise_pct']);
    foreach ($s['reduction_loss_pct'] as $type => $loss) {
        $reduction -= $loss * min(1.3, $filters[$type]['sim_wear']) ** 2;
    }

    // Faults chosen on the dashboard, plus a rare one-hour disturbance.
    $glitch = mt_rand(1, 1000);
    if ($p['scenario'] === 'input_spike' || $glitch === 1) {
        $input *= 1.9 + gauss(0, 0.05);
    }
    if ($p['scenario'] === 'membrane_leak' || $glitch === 2) {
        $reduction -= 28 + gauss(0, 1.5);
    }
    $input = max(20, $input);
    $reduction = max(5, min(99, $reduction));

    $litres = max(0, $p['daily_litres'] * $s['hourly_usage'][$hour] / array_sum($s['hourly_usage']) * gauss(1, 0.15));
    foreach (['sediment', 'carbon', 'membrane'] as $type) {
        $filters[$type]['sim_wear'] += wear_step($type, $litres, 1, $input, $filters[$type]['sim_quality']);
    }

    return [
        'recorded_at' => date(SQL_TIME, $time),
        'input_tds' => round($input, 1),
        'output_tds' => round($input * (1 - $reduction / 100), 1),
        'reduction_pct' => round($reduction, 2),
        'uv_on' => (int) $p['uv_switch'],
        'uv_hours' => $p['uv_switch'] ? 1 : 0,
        'litres' => round($litres, 2),
    ];
}

function insert_readings(int $purifierId, array $readings, string $source): void
{
    foreach (array_chunk($readings, 200) as $chunk) {
        $params = [];
        foreach ($chunk as $r) {
            array_push($params, $purifierId, $r['recorded_at'], $r['input_tds'], $r['output_tds'], $r['reduction_pct'], $r['uv_on'], $r['uv_hours'], $r['litres'], $source);
        }
        q(
            'INSERT INTO readings (purifier_id, recorded_at, input_tds, output_tds, reduction_pct, uv_on, uv_hours, litres, source) VALUES '
            . implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?,?,?)')),
            $params
        );
    }
}

/** Move a purifier's simulated clock forward and save one reading per hour. */
function run_simulation(int $purifierId, int $hours): int
{
    $hours = max(1, min(MAX_HOURS_PER_RUN, $hours));
    return transaction(function () use ($purifierId, $hours) {
        // The row lock stops two open tabs from writing the same hour twice.
        $p = row('SELECT * FROM purifiers WHERE id = ? FOR UPDATE', [$purifierId]);
        $filters = active_filters($purifierId);
        $alerts = new AlertBook($purifierId);
        // Manual readings can sit at any minute, so start from the next full hour.
        $start = strtotime(date('Y-m-d H:00:00', strtotime($p['sim_clock'])));

        $taken = array_flip(array_column(
            rows('SELECT recorded_at FROM readings WHERE purifier_id = ? AND recorded_at > ?', [$purifierId, $p['sim_clock']]),
            'recorded_at'
        ));
        $readings = [];
        for ($i = 1; $i <= $hours; $i++) {
            $r = simulate_hour($p, $filters, $start + $i * 3600);
            if (isset($taken[$r['recorded_at']])) {
                continue;
            }
            $alerts->checkReading($p, $r);
            $readings[] = $r;
        }
        insert_readings($purifierId, $readings, 'simulated');
        $alerts->flush();
        foreach ($filters as $f) {
            q('UPDATE filters SET sim_wear = ? WHERE id = ?', [$f['sim_wear'], $f['id']]);
        }
        q('UPDATE purifiers SET sim_clock = ? WHERE id = ?', [date(SQL_TIME, $start + $hours * 3600), $purifierId]);
        return count($readings);
    });
}

/**
 * Add a purifier with new filters.
 * With $historyDays it starts that long ago and fills in simulated readings up to now.
 */
function create_purifier(int $userId, array $data, int $historyDays = 0): int
{
    $start = date('Y-m-d H:00:00', time() - $historyDays * 86400);
    $id = transaction(function () use ($userId, $data, $start) {
        q(
            'INSERT INTO purifiers (user_id, name, location, model, installed_at, base_tds, daily_litres, output_limit, input_limit, min_reduction, sim_clock, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId, $data['name'], $data['location'], $data['model'], $start, $data['base_tds'], $data['daily_litres'],
                $data['output_limit'], $data['input_limit'], $data['min_reduction'], $start, now(),
            ]
        );
        $id = (int) db()->lastInsertId();
        foreach (array_keys(FILTER_LABELS) as $type) {
            new_filter($id, $type, $start);
        }
        return $id;
    });
    if ($historyDays > 0) {
        for ($left = $historyDays * 24; $left > 0; $left -= MAX_HOURS_PER_RUN) {
            run_simulation($id, min($left, MAX_HOURS_PER_RUN));
        }
    }
    return $id;
}

/** Save a reading typed in by a person. */
function save_manual_reading(array $p, array $r): void
{
    transaction(function () use ($p, $r) {
        $p = row('SELECT * FROM purifiers WHERE id = ? FOR UPDATE', [$p['id']]);
        insert_readings($p['id'], [$r], 'manual');
        $hours = (strtotime($r['recorded_at']) - strtotime($p['sim_clock'])) / 3600;
        foreach (active_filters($p['id']) as $type => $f) {
            if ($type !== 'uv_lamp' && $r['recorded_at'] >= $f['installed_at']) {
                $add = wear_step($type, $r['litres'], max(0, $hours), $r['input_tds'], $f['sim_quality']);
                q('UPDATE filters SET sim_wear = sim_wear + ? WHERE id = ?', [$add, $f['id']]);
            }
        }
        // An old reading goes into the history; only a new one says anything about right now.
        if ($hours >= 0) {
            $alerts = new AlertBook($p['id']);
            $alerts->checkReading($p, $r);
            $alerts->flush();
            q('UPDATE purifiers SET sim_clock = ? WHERE id = ?', [$r['recorded_at'], $p['id']]);
        }
    });
}

/** Log maintenance. Replacing a part also starts a new life count for it. */
function record_maintenance(array $p, string $type, string $notes, int $userId): void
{
    transaction(function () use ($p, $type, $notes, $userId) {
        $time = $p['sim_clock'];
        q(
            'INSERT INTO maintenance_logs (purifier_id, user_id, type, notes, performed_at) VALUES (?, ?, ?, ?, ?)',
            [$p['id'], $userId, $type, mb_substr($notes, 0, 255), $time]
        );
        $alerts = new AlertBook($p['id']);
        if (isset(FILTER_LABELS[$type])) {
            q('UPDATE filters SET replaced_at = ? WHERE purifier_id = ? AND type = ? AND replaced_at IS NULL', [$time, $p['id'], $type]);
            new_filter($p['id'], $type, $time);
            $alerts->clear('filter_' . $type, $time, 'Maintenance');
        }
        if ($type === 'uv_clean' || $type === 'uv_lamp') {
            $alerts->clear('uv_clean', $time, 'Maintenance');
        }
    });
}
