<?php  ?>
<div class="page">
    <div class="page-head">
        <h1><?= e(__('Catalog export')) ?></h1>
        <div class="page-sub"><?= __('Selected set count', count($selection)) ?></div>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error):  ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="tabs" id="export-tabs">
        <div class="tab-list">
            <button type="button" class="tab-btn active" data-tab="new"><?= e(__('Build file')) ?></button>
            <button type="button" class="tab-btn" data-tab="exported">
                <?= e(__('Already exported')) ?>
                <span class="pill" style="background:#eff6ff; color:var(--primary-dark); margin-left:6px;"><?= (int)($exportedStats['c'] ?? 0) ?></span>
            </button>
            <button type="button" class="tab-btn" data-tab="feeds"><?= e(__('Exports history')) ?></button>
        </div>

        <div class="tab-panel active" data-tab="new">
            <div class="card">
                <form method="post" action="<?= e(base_url('/export/build')) ?>" class="form">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

                    <label><?= e(__('Data source')) ?></label>
                    <div class="radio-row">
                        <label class="check-inline"><input type="radio" name="source" value="selection" checked> <?= e(__('Selected products')) ?> (<?= count($selection) ?>)</label>
                        <label class="check-inline"><input type="radio" name="source" value="supplier"> <?= e(__('Full supplier catalog')) ?></label>
                    </div>

                    <label><?= e(__('Supplier full catalog label')) ?>
                        <select name="supplier">
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <div class="grid-2">
                        <label><?= e(__('Format')) ?>
                            <select name="format">
                                <option value="xml"><?= e(__('XML format')) ?></option>
                                <option value="csv"><?= e(__('CSV format')) ?></option>
                                <option value="xlsx">Excel (XLSX)</option>
                                <option value="json">JSON</option>
                            </select>
                        </label>

                        <label><?= e(__('Marketplace')) ?>
                            <select name="marketplace">
                                <option value="rozetka">Rozetka</option>
                                <option value="prom">Prom.ua</option>
                                <option value="hotline">Hotline</option>
                                <option value="google">Google Merchant</option>
                                <option value="facebook">Facebook / Meta</option>
                                <option value="generic"><?= e(__('Generic YML')) ?></option>
                            </select>
                        </label>
                    </div>

                    <label><?= e(__('Export result')) ?></label>
                    <div class="radio-row">
                        <label class="check-inline"><input type="radio" name="output" value="link" checked> <?= e(__('XML feed link')) ?></label>
                        <label class="check-inline"><input type="radio" name="output" value="download"> <?= e(__('Download file')) ?></label>
                    </div>

                    <label class="check-inline"><input type="checkbox" name="available_only" value="1" checked> <?= e(__('Available only')) ?></label>

                    <button type="submit" class="btn btn-primary"><?= e(__('Build file')) ?></button>
                </form>
            </div>
        </div>

        <div class="tab-panel" data-tab="exported">
            <div class="card">
                <div style="display:flex; align-items:center; gap:12px; margin-bottom:12px;">
                    <b><?= e(__('Already exported')) ?>:</b>
                    <span class="pill"><?= (int)($exportedStats['c'] ?? 0) ?> <?= e(__('products count')) ?></span>
                    <?php if (!empty($exportedStats['latest'])): ?>
                        <span class="muted"><?= e(__('Last export')) ?>: <span class="mono"><?= e($exportedStats['latest']) ?></span></span>
                    <?php endif; ?>
                    <form method="post" action="<?= e(base_url('/export/refresh-all')) ?>" style="margin-left:auto">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <button class="btn btn-primary btn-sm" type="submit">↻ <?= e(__('Update exported')) ?></button>
                    </form>
                </div>
                <p class="help-text">
                    <?= e(__('Update exported')) ?> — обновит XML-файлы всех активных фидов свежими ценами и остатками. Товары, попавшие в любую выгрузку, помечаются автоматически.
                </p>
                <?php $exportedList = App\DB::fetchAll(
                    "SELECT p.id, p.name, p.article, p.price, p.currency, p.last_exported_at, p.export_count, s.name AS supplier_name
                       FROM products p
                       LEFT JOIN suppliers s ON s.id = p.supplier_id
                      WHERE p.last_exported_at IS NOT NULL AND p.is_deleted = 0
                      ORDER BY p.last_exported_at DESC
                      LIMIT 200"); ?>
                <?php if (!$exportedList): ?>
                    <div class="empty"><?= e(__('Not exported')) ?></div>
                <?php else: ?>
                    <div class="table-wrap">
                    <table class="table">
                        <thead><tr>
                            <th>ID</th><th><?= e(__('Name')) ?></th><th><?= e(__('Article')) ?></th>
                            <th><?= e(__('Supplier')) ?></th><th><?= e(__('Price')) ?></th>
                            <th><?= e(__('Times exported')) ?></th><th><?= e(__('Last export')) ?></th><th></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($exportedList as $ex): ?>
                            <tr>
                                <td>#<?= (int)$ex['id'] ?></td>
                                <td><a href="<?= e(base_url('/product/' . (int)$ex['id'])) ?>"><?= e($ex['name']) ?></a></td>
                                <td class="mono"><?= e($ex['article']) ?></td>
                                <td><?= e($ex['supplier_name']) ?></td>
                                <td><?= e($ex['price']) ?> <?= e($ex['currency']) ?></td>
                                <td><span class="pill pill-exp">×<?= (int)$ex['export_count'] ?></span></td>
                                <td class="mono"><?= e($ex['last_exported_at']) ?></td>
                                <td><a class="btn btn-sm" href="<?= e(base_url('/product/' . (int)$ex['id'])) ?>"><?= e(__('Edit arrow')) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="tab-panel" data-tab="feeds">
            <div class="card">
                <h2><?= e(__('Exports history')) ?></h2>
                <?php if (empty($jobs)): ?>
                    <div class="empty"><?= e(__('No active feeds')) ?></div>
                <?php else: ?>
                    <div class="table-wrap">
                    <table class="table">
                        <thead><tr>
                            <th>#</th><th><?= e(__('Marketplace')) ?></th><th><?= e(__('Source')) ?></th>
                            <th><?= e(__('Products')) ?></th><th><?= e(__('XML link')) ?></th>
                            <th><?= e(__('Updated')) ?></th><th></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($jobs as $j): ?>
                            <?php $feedUrl = $j['public_enabled'] ? base_url('/feed/' . $j['public_token']) : ''; ?>
                            <tr>
                                <td>#<?= (int)$j['id'] ?></td>
                                <td><?= e($j['marketplace']) ?> <span class="pill"><?= e($j['format']) ?></span></td>
                                <td><?= e($j['source'] === 'supplier' ? ($j['supplier_name'] ?: '—') : __('Selected products')) ?></td>
                                <td><?= (int)$j['products_count'] ?></td>
                                <td class="mono feed-url">
                                    <?php if ($feedUrl): ?>
                                        <a href="<?= e($feedUrl) ?>" target="_blank"><?= e($feedUrl) ?></a>
                                        <button type="button" class="btn btn-sm btn-copy" data-copy="<?= e($feedUrl) ?>"><?= e(__('Copy link')) ?></button>
                                    <?php else: ?>
                                        <span class="muted">— file only —</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($j['updated_at'] ?: $j['created_at']) ?></td>
                                <td>
                                    <div class="row-actions">
                                        <?php if ($j['public_enabled']): ?>
                                            <form method="post" action="<?= e(base_url('/export/' . (int)$j['id'] . '/refresh')) ?>" style="display:inline">
                                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                                <button class="btn btn-sm" type="submit">↻ <?= e(__('Refresh XML')) ?></button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (!empty($j['filename'])): ?>
                                            <a class="btn btn-sm" href="<?= e(base_url('/export/download/' . rawurlencode((string)$j['filename']))) ?>">↓</a>
                                        <?php endif; ?>
                                        <form method="post" action="<?= e(base_url('/export/' . (int)$j['id'] . '/delete')) ?>" style="display:inline"
                                              onsubmit="return confirm('<?= e(__('Delete feed')) ?>?')">
                                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                            <button class="btn btn-sm btn-danger" type="submit">×</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
