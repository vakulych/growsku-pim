<div class="page">
    <?php $fieldNames=['name'=>__('Name'),'article'=>__('Article'),'supplier_article'=>__('Supplier article'),'manufacturer'=>__('Manufacturer'),'vendor'=>__('Brand'),'ean13'=>'EAN','upc'=>'UPC','currency'=>__('Currency'),'balance'=>__('Balance'),'url'=>__('Product URL'),'video'=>__('Video'),'short_description'=>__('Short description'),'description'=>__('Description'),'tags'=>__('Tags'),'meta_title'=>__('Meta title'),'meta_keywords'=>__('Meta keywords'),'meta_description'=>__('Meta description'),'slug'=>'Slug','available'=>__('Available'),'active'=>__('Active'),'quantity'=>__('Quantity'),'price'=>__('Price'),'old_price'=>__('Old price'),'is_edited'=>__('Edited')]; ?>
    <div class="page-head"><h1><?= e(__('Drafts and moderation')) ?></h1><a class="btn" href="<?= e(base_url('/ai-batch')) ?>"><?= e(__('AI batch drafts')) ?></a></div>
    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <div class="card"><div class="table-wrap"><table class="mini-table">
        <thead><tr><th>ID</th><th><?= e(__('Date')) ?></th><th><?= e(__('Product')) ?></th><th><?= e(__('Author')) ?></th><th><?= e(__('Status')) ?></th><th><?= e(__('Draft source')) ?></th><th><?= e(__('Fields')) ?></th><th></th></tr></thead>
        <tbody><?php foreach ($drafts as $d): $payload=json_decode($d['payload'],true)?:[]; ?>
            <tr><td><?= (int)$d['id'] ?></td><td><?= e($d['created_at']) ?></td><td><a href="<?= e(base_url('/product/'.(int)$d['product_id'])) ?>"><?= e($d['product_name']) ?></a></td><td><?= e($d['login']??'—') ?></td><td><?= e(__($d['status'])) ?></td><td><?= e(($d['source']??'manual')==='ai_batch'?__('AI generated draft'):__('Manual draft')) ?></td>
                <td><details><summary><?= e(implode(', ',array_map(static fn($field)=>$fieldNames[$field]??$field,array_keys($payload)))) ?></summary><table class="mini-table"><tbody><?php foreach($payload as $field=>$value): ?><tr><th><?= e($fieldNames[$field]??$field) ?></th><td><?= e(is_scalar($value)?(string)$value:json_encode($value,JSON_UNESCAPED_UNICODE)) ?></td></tr><?php endforeach; ?></tbody></table></details></td>
                <td><?php if($d['status']==='pending'): ?><form method="post" action="<?= e(base_url('/drafts/'.(int)$d['id'].'/review')) ?>" style="display:inline"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="btn btn-sm btn-primary" name="decision" value="approve"><?= e(__('Approve')) ?></button><button class="btn btn-sm btn-danger" name="decision" value="reject"><?= e(__('Reject')) ?></button></form><?php endif; ?></td>
            </tr>
        <?php endforeach; ?></tbody>
    </table></div></div>
</div>
