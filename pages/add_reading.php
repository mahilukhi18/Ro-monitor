<?php
defined('AQUA') or exit;
$title = 'Add a reading';
$errors = [];
$clock = strtotime($purifier['sim_clock']);
$latestAllowed = max($clock + 86400, time());
$v = [
    'recorded_at' => post('recorded_at', date('Y-m-d\TH:i', $clock + 3600)),
    'input_tds' => post('input_tds'), 'output_tds' => post('output_tds'),
    'litres' => post('litres', '0'), 'uv_hours' => post('uv_hours', '1'),
];
if ($isPost) {
    $time = parse_date($v['recorded_at'], 'Y-m-d\TH:i');
    $input = number_in($v['input_tds'], 1, 5000);
    $output = number_in($v['output_tds'], 0, 5000);
    $litres = number_in($v['litres'], 0, 1000);
    $uvHours = number_in($v['uv_hours'], 0, 24);
    if (!$time) {
        $errors['recorded_at'] = 'Enter a date and time.';
    } elseif ($time->getTimestamp() < strtotime($purifier['installed_at']) || $time->getTimestamp() > $latestAllowed) {
        $errors['recorded_at'] = 'Use a time between ' . show_time($purifier['installed_at']) . ' and ' . date('d M Y, h:i A', $latestAllowed) . '.';
    } elseif (value('SELECT 1 FROM readings WHERE purifier_id = ? AND recorded_at = ?', [$purifier['id'], $time->format(SQL_TIME)])) {
        $errors['recorded_at'] = 'There is already a reading for this time. Choose another minute.';
    }
    if ($input === null) {
        $errors['input_tds'] = 'Enter a number from 1 to 5000.';
    }
    if ($output === null) {
        $errors['output_tds'] = 'Enter a number from 0 to 5000.';
    } elseif ($input !== null && $output > $input) {
        $errors['output_tds'] = 'Output TDS is higher than input TDS. Check that the two are not swapped.';
    }
    if ($litres === null) {
        $errors['litres'] = 'Enter a number from 0 to 1000.';
    }
    if ($uvHours === null) {
        $errors['uv_hours'] = 'Enter a number from 0 to 24.';
    }
    if (!$errors) {
        save_manual_reading($purifier, [
            'recorded_at' => $time->format(SQL_TIME), 'input_tds' => $input, 'output_tds' => $output,
            'reduction_pct' => round((1 - $output / $input) * 100, 2), 'uv_on' => post('uv_on') === '1' ? 1 : 0,
            'uv_hours' => $uvHours, 'litres' => $litres,
        ]);
        log_activity('manual_reading', $purifier['name']);
        flash('The reading was saved.');
        redirect(url('readings'));
    }
}
?>
<section class="panel narrow">
    <form method="post">
        <?= csrf_field() ?>
        <?= field('recorded_at', 'Date and time', $v['recorded_at'], $errors, 'type="datetime-local" required') ?>
        <div class="row">
            <div class="col-sm"><?= field('input_tds', 'Input TDS, ppm', $v['input_tds'], $errors, 'type="number" step="0.1" min="1" max="5000" required') ?></div>
            <div class="col-sm"><?= field('output_tds', 'Output TDS, ppm', $v['output_tds'], $errors, 'type="number" step="0.1" min="0" max="5000" required') ?></div>
        </div>
        <div class="row">
            <div class="col-sm"><?= field('litres', 'Water used since the last reading, litres', $v['litres'], $errors, 'type="number" step="0.01" min="0" max="1000" required') ?></div>
            <div class="col-sm"><?= field('uv_hours', 'UV lamp hours since the last reading', $v['uv_hours'], $errors, 'type="number" step="0.01" min="0" max="24" required') ?></div>
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" id="uv_on" name="uv_on" value="1"<?= !$isPost || post('uv_on') === '1' ? ' checked' : '' ?>>
            <label class="form-check-label" for="uv_on">The UV lamp is on</label>
        </div>
        <button class="btn btn-primary">Save reading</button>
        <a class="btn btn-link" href="<?= url('readings') ?>">Cancel</a>
    </form>
</section>
