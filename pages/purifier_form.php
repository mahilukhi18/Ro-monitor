<?php
defined('AQUA') or exit;
$id = (int) get('id');
$editing = $id ? find_purifier($id) : null;
if ($id && !$editing) {
    flash('That purifier was not found.', 'danger');
    redirect(url('purifiers'));
}
$title = $editing ? 'Edit purifier' : 'Add a purifier';
$defaults = $editing ?? ['name' => '', 'location' => '', 'model' => '', 'base_tds' => 450, 'daily_litres' => 20, 'output_limit' => 120, 'input_limit' => 900, 'min_reduction' => 75];
$numbers = ['base_tds' => [30, 3000], 'daily_litres' => [1, 500], 'output_limit' => [5, 1000], 'input_limit' => [50, 5000], 'min_reduction' => [10, 99]];
$errors = [];
$v = [];
foreach (['name', 'location', 'model', ...array_keys($numbers)] as $k) {
    $v[$k] = post($k, is_numeric($defaults[$k]) ? (string) (float) $defaults[$k] : $defaults[$k]);
}
if ($isPost) {
    if ($v['name'] === '' || mb_strlen($v['name']) > 80) {
        $errors['name'] = 'Enter a name of up to 80 characters.';
    }
    foreach (['location' => 120, 'model' => 80] as $k => $max) {
        if (mb_strlen($v[$k]) > $max) {
            $errors[$k] = "Use $max characters or fewer.";
        }
    }
    foreach ($numbers as $k => [$min, $max]) {
        if (number_in($v[$k], $min, $max) === null) {
            $errors[$k] = "Enter a number from $min to $max.";
        }
    }
    if (!$errors && $editing) {
        q(
            'UPDATE purifiers SET name = ?, location = ?, model = ?, base_tds = ?, daily_litres = ?, output_limit = ?, input_limit = ?, min_reduction = ? WHERE id = ?',
            [$v['name'], $v['location'], $v['model'], $v['base_tds'], $v['daily_litres'], $v['output_limit'], $v['input_limit'], $v['min_reduction'], $id]
        );
        log_activity('purifier_edited', $v['name']);
        flash('The changes were saved.');
        redirect(url('purifiers'));
    }
    if (!$errors) {
        set_time_limit(180);
        $history = post('history') === '1' ? 30 : 0;
        $newId = create_purifier((int) $user['id'], $v, $history);
        if ($history) {
            run_analysis($newId);
        }
        log_activity('purifier_added', $v['name']);
        flash($v['name'] . ' was added.');
        redirect(url('dashboard', ['purifier' => $newId]));
    }
}
?>
<section class="panel narrow">
    <form method="post" data-busy="Saving">
        <?= csrf_field() ?>
        <?= field('name', 'Name', $v['name'], $errors, 'type="text" required maxlength="80"', 'For example, Kitchen purifier.') ?>
        <div class="row">
            <div class="col-sm"><?= field('location', 'Location (optional)', $v['location'], $errors, 'type="text" maxlength="120"') ?></div>
            <div class="col-sm"><?= field('model', 'Model (optional)', $v['model'], $errors, 'type="text" maxlength="80"') ?></div>
        </div>
        <h2>Water supply</h2>
        <div class="row">
            <div class="col-sm"><?= field('base_tds', 'Usual input TDS, ppm', $v['base_tds'], $errors, 'type="number" step="0.1" min="30" max="3000" required', 'The simulator varies readings around this value.') ?></div>
            <div class="col-sm"><?= field('daily_litres', 'Water used per day, litres', $v['daily_litres'], $errors, 'type="number" step="0.1" min="1" max="500" required') ?></div>
        </div>
        <h2>Alert limits</h2>
        <div class="row">
            <div class="col-sm"><?= field('output_limit', 'Output TDS above, ppm', $v['output_limit'], $errors, 'type="number" step="0.1" min="5" max="1000" required') ?></div>
            <div class="col-sm"><?= field('input_limit', 'Input TDS above, ppm', $v['input_limit'], $errors, 'type="number" step="0.1" min="50" max="5000" required') ?></div>
            <div class="col-sm"><?= field('min_reduction', 'TDS reduction below, %', $v['min_reduction'], $errors, 'type="number" step="0.1" min="10" max="99" required') ?></div>
        </div>
        <?php if (!$editing): ?>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" id="history" name="history" value="1"<?= !$isPost || post('history') === '1' ? ' checked' : '' ?>>
            <label class="form-check-label" for="history">Fill in the last 30 days with simulated readings</label>
        </div>
        <?php endif ?>
        <button class="btn btn-primary"><?= $editing ? 'Save changes' : 'Add purifier' ?></button>
        <a class="btn btn-link" href="<?= url('purifiers') ?>">Cancel</a>
    </form>
</section>
