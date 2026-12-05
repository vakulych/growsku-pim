<?php  ?>
<div class="page">
    <div class="page-head">
        <h1><?= e(__('Suppliers')) ?></h1>
        <div class="page-sub"><?= e(__('Suppliers subtitle')) ?></div>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error):  ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="card">
        <h2><?= e(__('Upload new XML')) ?></h2>
        <form method="post" action="<?= e(base_url('/suppliers/upload')) ?>" enctype="multipart/form-data" class="form-row">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <label class="grow"><?= e(__('Supplier name')) ?>
                <input type="text" name="name" required placeholder="<?= e(__('Supplier name placeholder')) ?>">
            </label>
            <label class="grow2"><?= e(__('XML URL')) ?>
                <input type="url" name="source_url" placeholder="https://supplier.com/catalog.xml">
            </label>
            <label class="file-col"><?= e(__('XML file')) ?>
                <input type="file" name="xml" accept=".xml,application/xml,text/xml">
            </label>
            <label class="narrow"><?= e(__('Supplier markup')) ?>
                <input type="text" name="markup_percent" value="0" placeholder="15">
            </label>
            <label class="narrow"><?= e(__('Sync interval')) ?>
                <input type="text" name="sync_interval_hours" placeholder="24">
            </label>
            <button type="submit" class="btn btn-primary"><?= e(__('Upload and process')) ?></button>
        </form>
        <p class="help-text"><?= e(__('Upload XML help')) ?></p>
    </div>

    <div class="card">
        <h2><?= e(__('Suppliers list')) ?></h2>
        <?php if (!$suppliers): ?>
            <div class="empty"><?= e(__('No suppliers')) ?></div>
        <?php else: ?>
        <div class="table-wrap">
        <table class="table table-suppliers">
            <thead><tr>
                <th>#</th><th><?= e(__('Name')) ?></th><th><?= e(__('Categories')) ?></th><th><?= e(__('Products')) ?></th><th><?= e(__('Format')) ?></th><th><?= e(__('Source')) ?></th><th><?= e(__('Markup')) ?></th><th><?= e(__('Sync')) ?></th><th><?= e(__('Date')) ?></th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($suppliers as $s): ?>
                <?php $formId = 'supplier-settings-' . (int)$s['id']; ?>
                <tr>
                    <td>#<?= (int)$s['id'] ?></td>
                    <td>
                        <input form="<?= e($formId) ?>" class="cell-input" type="text" name="name" value="<?= e($s['name']) ?>">
                        <a href="<?= e(base_url('/catalog?supplier=' . (int)$s['id'])) ?>"><?= e(__('Open catalog')) ?></a>
                    </td>
                    <td><?= (int)$s['categories_count'] ?></td>
                    <td><?= (int)$s['products_count'] ?></td>
                    <td><?= e($s['format']) ?></td>
                    <td>
                        <input form="<?= e($formId) ?>" class="cell-input" type="url" name="source_url" value="<?= e($s['source_url']) ?>" placeholder="<?= e(__('XML URL')) ?>">
                        <div class="mono"><?= e($s['source_filename']) ?></div>
                    </td>
                    <td><input form="<?= e($formId) ?>" class="cell-input small" type="text" name="markup_percent" value="<?= e($s['markup_percent']) ?>"></td>
                    <td>
                        <input form="<?= e($formId) ?>" class="cell-input small" type="text" name="sync_interval_hours" value="<?= e($s['sync_interval_hours']) ?>" placeholder="24">
                        <div class="mono"><?= e(__('Next sync')) ?>: <?= e($s['next_sync_at'] ?: '—') ?></div>
                    </td>
                    <td><?= e($s['imported_at']) ?></td>
                    <td class="row-actions">
                        <form id="<?= e($formId) ?>" method="post" action="<?= e(base_url('/suppliers/' . (int)$s['id'] . '/settings')) ?>" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <button class="btn btn-sm" type="submit"><?= e(__('Save')) ?></button>
                        </form>
                        <form method="post" action="<?= e(base_url('/suppliers/' . (int)$s['id'] . '/reparse')) ?>" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <button class="btn btn-sm" type="submit"><?= e(__('Sync now')) ?></button>
                        </form>
                        <form method="post" action="<?= e(base_url('/suppliers/' . (int)$s['id'] . '/delete')) ?>" style="display:inline" onsubmit="return confirm('<?= e(__('Delete supplier confirm')) ?>')">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <button class="btn btn-sm btn-danger" type="submit"><?= e(__('Delete')) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
</div>
