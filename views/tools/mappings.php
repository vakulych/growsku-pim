<div class="page mapping-page">
    <div class="page-head">
        <h1><?= e(__('Category mapping')) ?></h1>
        <div class="page-sub"><?= e(__('Category mapping subtitle')) ?></div>
    </div>
    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>

    <section class="card mapping-guide">
        <h2><?= e(__('Mapping guide title')) ?></h2>
        <ol>
            <li><?= e(__('Mapping step supplier')) ?></li>
            <li><?= e(__('Mapping step destination')) ?></li>
            <li><?= e(__('Mapping step categories')) ?></li>
        </ol>
        <p class="muted"><?= e(__('Mapping code help')) ?></p>
    </section>

    <form class="form-row card" method="get" action="<?= e(base_url('/mappings')) ?>">
        <label class="grow"><?= e(__('Suppliers')) ?>
            <select name="supplier"><?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $supplierId===(int)$s['id']?'selected':'' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
        </label>
        <label class="grow"><?= e(__('Export destination code')) ?>
            <input type="text" name="marketplace" value="<?= e($marketplace) ?>" placeholder="generic">
        </label>
        <button class="btn"><?= e(__('Mapping load')) ?></button>
    </form>

    <?php if (!$cats): ?>
        <div class="card empty-state">
            <h2><?= e(__('No supplier categories yet')) ?></h2>
            <p><?= e(__('No supplier categories hint')) ?></p>
        </div>
    <?php else: ?>
        <div class="mapping-toolbar">
            <label class="mapping-search"><?= e(__('Search mapping categories')) ?><input id="mapping-search" type="search" autocomplete="off"></label>
            <span class="muted" id="mapping-visible-count" data-total="<?= count($cats) ?>"><?= e(sprintf(__('Mapping visible count'), count($cats), count($cats))) ?></span>
            <span class="mapped-status"><?= e(__('Mapped categories count', $mappedCount, count($cats))) ?></span>
        </div>
        <form method="post" action="<?= e(base_url('/mappings')) ?>" class="card">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="supplier_id" value="<?= (int)$supplierId ?>">
            <input type="hidden" name="marketplace" value="<?= e($marketplace) ?>">
            <div class="table-wrap"><table class="mini-table">
                <thead><tr><th><?= e(__('Source category')) ?></th><th><?= e(__('Target category ID')) ?></th><th><?= e(__('Target category name')) ?></th></tr></thead>
                <tbody id="mapping-rows"><?php foreach ($cats as $c): ?><tr data-mapping-row>
                    <td><?= e($c['name']) ?><div class="muted mono"><?= e($c['external_id']) ?></div><input type="hidden" name="source_category_id[]" value="<?= e($c['external_id']) ?>"></td>
                    <td><input type="text" name="target_category_id[]" value="<?= e($c['target_category_id']) ?>" aria-label="<?= e(__('Target category ID')) ?>: <?= e($c['name']) ?>"></td>
                    <td><input type="text" name="target_category_name[]" value="<?= e($c['target_category_name']) ?>" aria-label="<?= e(__('Target category name')) ?>: <?= e($c['name']) ?>"></td>
                </tr><?php endforeach; ?><tr id="mapping-no-results" hidden><td colspan="3" class="empty-state"><?= e(__('No mapping matches')) ?></td></tr></tbody>
            </table></div>
            <button class="btn btn-primary"><?= e(__('Save mapping')) ?></button>
        </form>
    <?php endif; ?>
</div>
