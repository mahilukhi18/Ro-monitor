<?php
/** JSON endpoint used by the dashboard. */
define('AQUA', true);
define('AQUA_JSON', true);
require __DIR__ . '/app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

if (!current_user()) {
    reply(['ok' => false, 'error' => 'Your session has ended. Sign in again.'], 401);
}
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost && !csrf_ok()) {
    reply(['ok' => false, 'error' => 'This page is out of date. Reload it and try again.'], 403);
}
// Let other pages load while an analysis is running.
session_write_close();

$id = (int) ($isPost ? post('purifier') : get('purifier'));
$purifier = find_purifier($id);
if (!$purifier) {
    reply(['ok' => false, 'error' => 'This purifier was not found.'], 404);
}

$extra = [];
if ($isPost) {
    set_time_limit(180);
    switch (post('action')) {
        case 'tick':
            run_simulation($id, 1);
            break;
        case 'forward':
            $days = (int) post('days');
            if (!in_array($days, [1, 7, 30], true)) {
                reply(['ok' => false, 'error' => 'Choose 1, 7 or 30 days.'], 422);
            }
            run_simulation($id, $days * 24);
            $extra = run_analysis($id);
            log_activity('fast_forward', "{$purifier['name']}: $days days");
            break;
        case 'analyse':
            $extra = run_analysis($id);
            break;
        case 'scenario':
            $scenario = post('value');
            if (!in_array($scenario, ['normal', 'input_spike', 'membrane_leak'], true)) {
                reply(['ok' => false, 'error' => 'Unknown condition.'], 422);
            }
            q('UPDATE purifiers SET scenario = ? WHERE id = ?', [$scenario, $id]);
            break;
        case 'uv':
            q('UPDATE purifiers SET uv_switch = ? WHERE id = ?', [post('value') === '1' ? 1 : 0, $id]);
            break;
        default:
            reply(['ok' => false, 'error' => 'Unknown action.'], 422);
    }
}
$range = $isPost ? post('range') : get('range');
reply(['ok' => true, 'result' => $extra] + snapshot(find_purifier($id), isset(CHART_RANGES[$range]) ? $range : '3d'));
