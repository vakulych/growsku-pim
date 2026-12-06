<div class="page quality-page">
    <div class="page-head">
        <div><h1><?= e(__('Catalog quality')) ?></h1><div class="page-sub"><?= e(__('Catalog quality hint')) ?></div></div>
        <a class="btn" href="<?= e(base_url('/ai-batch')) ?>"><?= e(__('AI batch drafts')) ?></a>
    </div>
    <div class="grid-2 quality-summary">
        <div class="card"><div class="muted"><?= e(__('Products in catalog')) ?></div><strong><?= number_format((int)($summary['total']??0),0,'.',' ') ?></strong><small><?= e(__('Catalog products hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Missing price')) ?></div><strong><?= number_format((int)($summary['no_price']??0),0,'.',' ') ?></strong><small><?= e(__('Quality price hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Missing image')) ?></div><strong><?= number_format((int)($summary['no_image']??0),0,'.',' ') ?></strong><small><?= e(__('Quality image hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Missing description')) ?></div><strong><?= number_format((int)($summary['no_description']??0),0,'.',' ') ?></strong><small><?= e(__('Quality description hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Missing short description')) ?></div><strong><?= number_format((int)($summary['no_short']??0),0,'.',' ') ?></strong><small><?= e(__('Quality short description hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Missing SEO title')) ?></div><strong><?= number_format((int)($summary['no_meta_title']??0),0,'.',' ') ?></strong><small><?= e(__('Quality seo hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Missing SEO description')) ?></div><strong><?= number_format((int)($summary['no_meta_description']??0),0,'.',' ') ?></strong><small><?= e(__('Quality seo description hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Missing product identifier')) ?></div><strong><?= number_format((int)($summary['no_identifiers']??0),0,'.',' ') ?></strong><small><?= e(__('Quality identifier hint')) ?></small></div>
    </div>

    <div class="card">
        <form method="get" action="<?= e(base_url('/quality')) ?>" class="form form-row filter-form">
            <label><?= e(__('Supplier')) ?><select name="supplier"><option value="0"><?= e(__('All suppliers')) ?></option><?php foreach($suppliers as $supplier): ?><option value="<?= (int)$supplier['id'] ?>" <?= $supplierId===(int)$supplier['id']?'selected':'' ?>><?= e($supplier['name']) ?></option><?php endforeach; ?></select></label>
            <label><?= e(__('Maximum quality score')) ?><select name="max_score"><?php foreach([40,55,70,85,99] as $score): ?><option value="<?= $score ?>" <?= $maxScore===$score?'selected':'' ?>>≤ <?= $score ?></option><?php endforeach; ?></select></label>
            <label class="grow"><?= e(__('Search label')) ?><input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e(__('Product search placeholder')) ?>"></label>
            <button class="btn btn-primary" type="submit"><?= e(__('Apply filter')) ?></button>
        </form>
        <p class="muted"><?= e(__('Quality score explanation')) ?></p>
    </div>

    <div class="card">
        <div class="page-head"><h2><?= e(__('Products to improve')) ?> (<?= count($rows) ?>)</h2><span class="muted"><?= e(__('Quality limited list')) ?></span></div>
        <?php if(!$rows): ?><div class="empty"><?= e(__('No products need improvement')) ?></div><?php else: ?>
        <div class="table-wrap"><table class="mini-table quality-table">
            <thead><tr><th><?= e(__('Quality score')) ?></th><th><?= e(__('Product')) ?></th><th><?= e(__('Supplier')) ?></th><th><?= e(__('Quality issues')) ?></th><th></th></tr></thead>
            <tbody><?php foreach($rows as $product): ?><tr>
                <td><span class="quality-score <?= (int)$product['quality_score']<40?'low':((int)$product['quality_score']<70?'mid':'high') ?>"><?= (int)$product['quality_score'] ?>/100</span></td>
                <td><a href="<?= e(base_url('/product/'.(int)$product['id'])) ?>"><?= e($product['name']) ?></a><div class="mono">#<?= e($product['external_id']) ?> · <?= e($product['article']?:$product['ean13']?:'—') ?></div></td>
                <td><?= e($product['supplier_name']) ?></td>
                <td class="quality-issues"><?php foreach($product['issues'] as $issue): ?><span><?= e(__('Quality issue '.$issue)) ?></span><?php endforeach; ?></td>
                <td><a class="btn btn-sm" href="<?= e(base_url('/product/'.(int)$product['id'])) ?>"><?= e(__('Improve card')) ?></a></td>
            </tr><?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </div>
</div>
