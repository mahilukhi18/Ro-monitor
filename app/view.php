<?php
/** Small pieces of HTML shared by the pages. */
defined('AQUA') or exit;

function field(string $name, string $label, mixed $value, array $errors, string $attrs = 'type="text"', string $help = ''): string
{
    $bad = isset($errors[$name]);
    $described = $bad ? "$name-error" : ($help !== '' ? "$name-help" : '');
    return '<div class="mb-3"><label class="form-label" for="' . $name . '">' . e($label) . '</label>'
        . '<input class="form-control' . ($bad ? ' is-invalid' : '') . '" id="' . $name . '" name="' . $name . '" ' . $attrs
        . ($described ? ' aria-describedby="' . $described . '"' : '') . ' value="' . e($value) . '">'
        . ($bad ? '<div class="invalid-feedback" id="' . $name . '-error">' . e($errors[$name]) . '</div>' : '')
        . ($help !== '' && !$bad ? '<div class="form-text" id="' . $name . '-help">' . e($help) . '</div>' : '')
        . '</div>';
}

function options(array $choices, string $selected): string
{
    $html = '';
    foreach ($choices as $value => $label) {
        $html .= '<option value="' . e($value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html;
}

/** One chart. assets/js/app.js draws it from the JSON. */
function chart(string $label, array $config, string $size = ''): string
{
    return '<div class="chart ' . $size . '"><canvas role="img" aria-label="' . e($label) . '" data-chart="'
        . e(json_encode($config, JSON_THROW_ON_ERROR)) . '"></canvas></div>';
}

/** Purifier picker at the top of pages that show one purifier. */
function purifier_picker(array $purifiers, array $current, string $page): string
{
    if (count($purifiers) < 2) {
        return '<p class="picker-single">' . e($current['name']) . '</p>';
    }
    $choices = [];
    foreach ($purifiers as $p) {
        $choices[$p['id']] = is_admin() ? "{$p['name']} ({$p['owner_name']})" : $p['name'];
    }
    return '<form class="picker" method="get" action="index.php"><input type="hidden" name="page" value="' . e($page) . '">'
        . '<label class="visually-hidden" for="purifier-pick">Purifier</label>'
        . '<select class="form-select" id="purifier-pick" name="purifier" data-autosubmit>' . options($choices, (string) $current['id']) . '</select>'
        . '<noscript><button class="btn btn-outline-primary">Show</button></noscript></form>';
}

function figure(string $label, string $value, string $unit = '', string $note = ''): string
{
    return '<div class="stat"><dt>' . e($label) . '</dt><dd>' . e($value) . ($unit ? ' <small>' . e($unit) . '</small>' : '') . '</dd>'
        . ($note ? '<dd class="stat-note">' . e($note) . '</dd>' : '') . '</div>';
}

/** The purifier drawn as a line of stages from input water to output water. */
function flow_strip(array $snap): string
{
    $last = $snap['last'];
    $html = '<div class="flow" data-flow><div class="flow-end flow-in"><span class="flow-label">Input TDS</span>'
        . '<span class="flow-value"><b data-live="input">' . ($last ? num($last['input']) : '–') . '</b> ppm</span></div><ol class="flow-stages">';
    foreach ($snap['filters'] as $f) {
        $off = $f['type'] === 'uv_lamp' && $last && !$last['uv_on'];
        $html .= '<li class="stage stage-' . $f['type'] . ($off ? ' is-off' : '') . '" data-stage="' . $f['type'] . '" data-state="' . $f['state'] . '">'
            . '<span class="canister" aria-hidden="true"><span class="canister-fill" style="height:' . $f['left_pct'] . '%"></span></span>'
            . '<span class="stage-name">' . e($f['label']) . '</span><span class="stage-life" data-life>' . e($f['life']) . '</span>'
            . '<span class="stage-state" data-state-label>' . e($off ? 'Lamp is OFF' : $f['state_label']) . '</span></li>';
    }
    return $html . '</ol><div class="flow-end flow-out"><span class="flow-label">Output TDS</span>'
        . '<span class="flow-value"><b data-live="output">' . ($last ? num($last['output']) : '–') . '</b> ppm</span></div></div>';
}
