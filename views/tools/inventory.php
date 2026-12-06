<div class="page">
    <?php $rangeStart=($page-1)*$perPage+1; $rangeEnd=min($totalRows,$page*$perPage); ?>
    <div class="page-head"><div><h1><?= e(__('Inventory control')) ?></h1><div class="page-sub"><?= e(__('Inventory control hint')) ?></div></div></div>
    <div class="grid-2 quality-summary">
        <div class="card"><div class="muted"><?= e(__('Products in catalog')) ?></div><strong><?= number_format((int)($summary['total']??0),0,'.',' ') ?></strong><small><?= e(__('Inventory total hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Out of stock')) ?></div><strong><?= number_format((int)($summary['out_of_stock']??0),0,'.',' ') ?></strong><small><?= e(__('Inventory out hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Low stock')) ?></div><strong><?= number_format((int)($summary['low_stock']??0),0,'.',' ') ?></strong><small><?= e(__('Inventory low hint')) ?></small></div>
        <div class="card"><div class="muted"><?= e(__('Stock availability mismatch')) ?></div><strong><?= number_format((int)($summary['unavailable_with_stock']??0)+(int)($summary['available_without_stock']??0),0,'.',' ') ?></strong><small><?= e(__('Inventory mismatch hint')) ?></small></div>
    </div>
    <div class="card">
        <form method="get" action="<?= e(base_url('/inventory')) ?>" class="form form-row filter-form">
            <label><?= e(__('Supplier')) ?><select name="supplier"><option value="0"><?= e(__('All suppliers')) ?></option><?php foreach($suppliers as $supplier): ?><option value="<?= (int)$supplier['id'] ?>" <?= $supplierId===(int)$supplier['id']?'selected':'' ?>><?= e($supplier['name']) ?></option><?php endforeach; ?></select></label>
            <label><?= e(__('Inventory status')) ?><select name="status"><?php foreach(['exceptions'=>'Inventory exceptions','out'=>'Out of stock','low'=>'Low stock','unavailable'=>'Unavailable with stock','inconsistent'=>'Available without stock','all'=>'All products'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $status===$value?'selected':'' ?>><?= e(__($label)) ?></option><?php endforeach; ?></select></label>
            <label class="grow"><?= e(__('Search label')) ?><input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e(__('Product search placeholder')) ?>"></label>
            <button class="btn btn-primary" type="submit"><?= e(__('Apply filter')) ?></button>
        </form>
        <p class="muted"><?= e(__('Inventory quantity explanation')) ?></p>
    </div>
    <div class="card"><div class="page-head"><h2><?= e(__('Inventory products')) ?> (<?= number_format($totalRows,0,'.',' ') ?>)</h2><span class="muted"><?= $totalRows?e(sprintf(__('Inventory page count'),$rangeStart,$rangeEnd,$totalRows)):'' ?></span></div>
        <?php if(!$rows): ?><div class="empty-state"><?= e(__('No inventory exceptions')) ?></div><?php else: ?><div class="table-wrap"><table class="mini-table inventory-table">
            <thead><tr><th><?= e(__('Product')) ?></th><th><?= e(__('Supplier')) ?></th><th><?= e(__('Stock quantity')) ?></th><th><?= e(__('Minimum quantity')) ?></th><th><?= e(__('Estimated cover')) ?></th><th><?= e(__('Feed balance')) ?></th><th><?= e(__('Availability')) ?></th><th><?= e(__('Warehouse')) ?></th><th></th></tr></thead>
            <tbody><?php foreach($rows as $product): ?><tr>
                <td><a href="<?= e(base_url('/product/'.(int)$product['id'])) ?>"><?= e($product['name']) ?></a><div class="mono"><?= e($product['article']?:'—') ?><?= $product['vendor']?' · '.e($product['vendor']):'' ?></div></td>
                <td><?= e($product['supplier_name']) ?></td><td><strong><?= (int)$product['quantity'] ?></strong></td><td><?= (int)$product['min_quantity'] ?></td><td><?= $product['cover_days']===null?e(__('No reliable trend')):e(sprintf(__('Estimated cover days'),$product['cover_days'])) ?></td><td><?= e($product['balance']??'—') ?></td>
                <td><?= (int)$product['available']?e(__('Available state yes')):e(__('Available state no')) ?></td><td><?= e($product['warehouse']??'—') ?></td><td><a class="btn btn-sm" href="<?= e(base_url('/product/'.(int)$product['id'])) ?>"><?= e(__('Open')) ?></a></td>
            </tr><?php endforeach; ?></tbody></table></div>
        <?php if($totalPages>1): $pageUrl=static fn(int $target)=>base_url('/inventory?'.http_build_query(['supplier'=>$supplierId,'status'=>$status,'q'=>$search,'page'=>$target])); ?>
            <nav class="inventory-pager" aria-label="<?= e(__('Inventory pages')) ?>"><a class="btn btn-sm" href="<?= e($pageUrl(max(1,$page-1))) ?>" <?= $page<=1?'aria-disabled="true" tabindex="-1"':'' ?>>‹</a>
                <?php $from=max(1,$page-2); $to=min($totalPages,$page+2); if($from>1): ?><a class="btn btn-sm" href="<?= e($pageUrl(1)) ?>">1</a><?php if($from>2): ?><span>…</span><?php endif; ?><?php endif; ?>
                <?php for($n=$from;$n<=$to;$n++): ?><a class="btn btn-sm<?= $n===$page?' btn-primary':'' ?>" href="<?= e($pageUrl($n)) ?>" <?= $n===$page?'aria-current="page"':'' ?>><?= $n ?></a><?php endfor; ?>
                <?php if($to<$totalPages): ?><?php if($to<$totalPages-1): ?><span>…</span><?php endif; ?><a class="btn btn-sm" href="<?= e($pageUrl($totalPages)) ?>"><?= $totalPages ?></a><?php endif; ?>
                <a class="btn btn-sm" href="<?= e($pageUrl(min($totalPages,$page+1))) ?>" <?= $page>=$totalPages?'aria-disabled="true" tabindex="-1"':'' ?>>›</a></nav>
        <?php endif; ?><?php endif; ?>
    </div>
</div>
