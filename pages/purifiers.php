<?php
defined('AQUA') or exit;
$title = 'Purifiers';
if ($isPost) {
    $p = find_purifier((int) post('id'));
    if ($p && post('action') === 'delete') {
        q('DELETE FROM purifiers WHERE id = ?', [$p['id']]);
        log_activity('purifier_deleted', $p['name']);
        flash($p['name'] . ' and its readings were deleted.');
    }
    redirect(url('purifiers'));
}
?>
<section class="panel">
    <div class="panel-head">
        <p class="mb-0"><?= $purifiers ? count($purifiers) . (count($purifiers) === 1 ? ' purifier' : ' purifiers') : '' ?></p>
        <a class="btn btn-primary" href="<?= url('purifier_form') ?>">Add a purifier</a>
    </div>
    <?php if (!$purifiers): ?>
        <p class="empty">You have no purifiers yet. Add one, and the simulator will create readings for it.</p>
    <?php else: ?>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Name</th><?php if (is_admin()): ?><th>Owner</th><?php endif ?><th>Location</th><th>Model</th><th class="n">Latest output, ppm</th><th>Next part to replace</th><th>Actions</th></tr></thead>
        <tbody><?php foreach ($purifiers as $p):
            $last = latest_reading((int) $p['id']);
            $next = row('SELECT type, predicted_days FROM filters WHERE purifier_id = ? AND replaced_at IS NULL AND predicted_days IS NOT NULL ORDER BY predicted_days LIMIT 1', [$p['id']]); ?>
            <tr>
                <td><a href="<?= e(url('dashboard', ['purifier' => $p['id']])) ?>"><?= e($p['name']) ?></a></td>
                <?php if (is_admin()): ?><td><?= e($p['owner_name']) ?></td><?php endif ?>
                <td><?= e($p['location'] ?: '–') ?></td>
                <td><?= e($p['model'] ?: '–') ?></td>
                <td class="n"><?= $last ? num($last['output_tds'], 1) : '–' ?></td>
                <td><?= $next ? e(FILTER_LABELS[$next['type']] . ', ' . lcfirst(life_text((float) $next['predicted_days']))) : 'Not analysed yet' ?></td>
                <td class="nowrap">
                    <a class="btn btn-sm btn-outline-primary" href="<?= e(url('purifier_form', ['id' => $p['id']])) ?>">Edit</a>
                    <form class="d-inline" method="post" data-confirm="Delete <?= e($p['name']) ?> with all its readings, alerts and maintenance records? This cannot be undone.">
                        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach ?></tbody>
    </table></div>
    <?php endif ?>
</section>
