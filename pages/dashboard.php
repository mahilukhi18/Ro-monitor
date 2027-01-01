<?php
defined('AQUA') or exit;
$title = 'Dashboard';
$snap = snapshot($purifier, '3d');
$last = $snap['last'];
?>
<div id="dashboard" data-purifier="<?= (int) $purifier['id'] ?>">
<script type="application/json" id="snapshot"><?= json_encode($snap, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>

<section class="panel" aria-label="Current state">
    <p class="clock">Simulated time <strong data-live="clock"><?= e($snap['clock']) ?></strong></p>
    <?= flow_strip($snap) ?>
    <dl class="stats">
        <div class="stat"><dt>TDS reduction</dt><dd><span data-live="reduction"><?= $last ? num($last['reduction'], 1) : '–' ?></span> <small>%</small></dd></div>
        <div class="stat"><dt>UV lamp</dt><dd data-live="uv"><?= $last ? ($last['uv_on'] ? 'ON' : 'OFF') : '–' ?></dd></div>
        <div class="stat"><dt>Water used today</dt><dd><span data-live="litres"><?= num($snap['litres_today'], 1) ?></span> <small>litres</small></dd></div>
        <div class="stat"><dt>Last reading</dt><dd data-live="source"><?= $last ? ucfirst($last['source']) : 'None yet' ?></dd></div>
    </dl>
</section>

<div class="split">
    <section class="panel" aria-label="Trends">
        <div class="panel-head">
            <h2>Trends</h2>
            <label class="inline-select">Period
                <select class="form-select" id="range"><?= options(array_map(fn($r) => $r[0], CHART_RANGES), '3d') ?></select>
            </label>
        </div>
        <h3>Output TDS, ppm</h3>
        <div class="chart"><canvas id="chart-output" role="img" aria-label="Output TDS over time"></canvas></div>
        <div class="chart-pair">
            <div><h3>Input TDS, ppm</h3><div class="chart chart-small"><canvas id="chart-input" role="img" aria-label="Input TDS over time"></canvas></div></div>
            <div><h3>TDS reduction, %</h3><div class="chart chart-small"><canvas id="chart-reduction" role="img" aria-label="TDS reduction over time"></canvas></div></div>
        </div>
        <p class="chart-note"><span class="key-dot" aria-hidden="true"></span> Unusual reading found by the AI model. <a href="<?= url('readings') ?>">See every reading in a table</a></p>
    </section>

    <div class="stack">
        <section class="panel" aria-labelledby="sim-title">
            <h2 id="sim-title">Simulator</h2>
            <p class="muted">Each live reading moves the purifier forward by one simulated hour.</p>
            <button class="btn btn-primary w-100" id="live" aria-pressed="false">Start live readings</button>
            <div class="forward" role="group" aria-label="Skip ahead">
                <span>Skip ahead</span>
                <button class="btn btn-outline-primary" data-forward="1">1 day</button>
                <button class="btn btn-outline-primary" data-forward="7">7 days</button>
                <button class="btn btn-outline-primary" data-forward="30">30 days</button>
            </div>
            <label class="form-label" for="scenario">Water condition</label>
            <select class="form-select mb-3" id="scenario">
                <?= options(['normal' => 'Normal', 'input_spike' => 'High-TDS water supply', 'membrane_leak' => 'Leaking RO membrane'], $snap['scenario']) ?>
            </select>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="uv-switch"<?= $snap['uv_switch'] ? ' checked' : '' ?>>
                <label class="form-check-label" for="uv-switch">UV lamp on</label>
            </div>
            <button class="btn btn-outline-primary w-100 mt-3" id="analyse">Run AI analysis</button>
            <p class="status-line" id="sim-status" role="status"></p>
        </section>

        <section class="panel" aria-labelledby="alerts-title">
            <div class="panel-head"><h2 id="alerts-title">Open alerts</h2><a href="<?= url('alerts') ?>">All alerts</a></div>
            <ul class="alert-list" id="alert-list"></ul>
        </section>
    </div>
</div>
</div>
