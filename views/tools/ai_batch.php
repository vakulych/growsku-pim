<div class="page">
    <div class="page-head">
        <div><h1><?= e(__('AI batch drafts')) ?></h1><div class="page-sub"><?= e(__('AI batch explanation')) ?></div></div>
        <a class="btn" href="<?= e(base_url('/features/ai')) ?>"><?= e(__('AI settings')) ?></a>
    </div>
    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$configured): ?>
        <div class="card"><p><?= e(__('AI key missing')) ?></p><a class="btn btn-primary" href="<?= e(base_url('/features/ai')) ?>"><?= e(__('AI settings')) ?></a></div>
    <?php else: ?>
    <div class="card">
        <form method="get" action="<?= e(base_url('/ai-batch')) ?>" class="form-row">
            <label><?= e(__('Supplier')) ?><select name="supplier"><option value="0"><?= e(__('All suppliers')) ?></option><?php foreach($suppliers as $supplier): ?><option value="<?= (int)$supplier['id'] ?>" <?= $supplierId===(int)$supplier['id']?'selected':'' ?>><?= e($supplier['name']) ?></option><?php endforeach; ?></select></label>
            <button class="btn" type="submit"><?= e(__('Apply filter')) ?></button>
        </form>
        <p class="muted"><?= e(__('AI batch safety')) ?></p>
    </div>
    <div class="card">
        <?php if (!$products): ?><div class="empty"><?= e(__('AI batch no products')) ?></div><?php else: ?>
        <form id="ai-batch-form" data-endpoint="<?= e(base_url('/ai-batch/generate')) ?>">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <div class="page-head"><h2><?= e(__('Incomplete products')) ?> (<?= count($products) ?>)</h2><div><button type="button" id="ai-batch-select" class="btn btn-sm"><?= e(__('Select all')) ?></button> <button type="submit" class="btn btn-primary" id="ai-batch-start"><?= e(__('Generate drafts')) ?></button> <button type="button" class="btn" id="ai-batch-stop" disabled><?= e(__('Stop after current')) ?></button></div></div>
            <p id="ai-batch-progress" class="muted" role="status"></p>
            <div class="table-wrap"><table class="mini-table"><thead><tr><th></th><th><?= e(__('Product')) ?></th><th><?= e(__('Supplier')) ?></th><th><?= e(__('Missing content')) ?></th><th><?= e(__('Status')) ?></th></tr></thead><tbody>
                <?php foreach($products as $product): ?><tr data-ai-batch-row="<?= (int)$product['id'] ?>">
                    <td><input type="checkbox" name="product_ids[]" value="<?= (int)$product['id'] ?>" aria-label="<?= e($product['name']) ?>"></td>
                    <td><a href="<?= e(base_url('/product/'.(int)$product['id'])) ?>"><?= e($product['name']) ?></a><div class="mono">#<?= (int)$product['id'] ?></div></td>
                    <td><?= e($product['supplier_name']) ?></td>
                    <td><?= e(implode(', ',array_map(static fn($field)=>__(['short_description'=>'Short description','description'=>'Description','meta_title'=>'Meta title','meta_description'=>'Meta description','tags'=>'Tags'][$field]??$field),$product['missing']))) ?></td>
                    <td class="ai-batch-row-status">—</td>
                </tr><?php endforeach; ?>
            </tbody></table></div>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
