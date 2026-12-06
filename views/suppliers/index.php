<?php  ?>
<div class="page">
    <div class="page-head">
        <h1><?= e(__('Suppliers')) ?></h1>
        <div class="page-sub"><?= e(__('Suppliers subtitle')) ?></div>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error):  ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <section class="card supplier-jobs" id="supplier-import-jobs" data-url="<?= e(base_url('/suppliers/jobs')) ?>">
        <div class="page-head"><div><h2>Імпорт прайсів</h2><p class="muted">Додавання та оновлення проходять у фоні — можна не чекати на цій сторінці.</p></div></div>
        <div class="supplier-job-list" data-job-list>
            <?php if (empty($jobs)): ?><div class="empty" data-job-empty>Черга поки порожня.</div><?php endif; ?>
            <?php foreach ($jobs as $job): ?>
                <div class="supplier-job-row is-<?= e($job['status']) ?>" data-job-id="<?= (int)$job['id'] ?>">
                    <div class="supplier-job-main"><strong><?= e($job['supplier_name'] ?: 'Поставщик') ?></strong><span><?= e($job['message'] ?: $job['stage']) ?></span></div>
                    <div class="supplier-job-status <?= e('is-' . $job['status']) ?>"><?= e(['queued'=>'У черзі','running'=>'Виконується','review'=>'Потрібна перевірка','success'=>'Завершено','error'=>'Помилка'][$job['status']] ?? $job['status']) ?></div>
                    <div class="supplier-job-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$job['progress'] ?>"><i style="width:<?= (int)$job['progress'] ?>%"></i></div>
                    <b class="supplier-job-percent"><?= (int)$job['progress'] ?>%</b>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <script>
    (() => {
      const root = document.getElementById('supplier-import-jobs');
      if (!root) return;
      const list = root.querySelector('[data-job-list]');
      const labels = {queued:'У черзі',running:'Виконується',review:'Потрібна перевірка',success:'Завершено',error:'Помилка'};
      const draw = items => {
        list.replaceChildren();
        if (!items.length) { const empty=document.createElement('div'); empty.className='empty'; empty.textContent='Черга поки порожня.'; list.append(empty); return; }
        items.forEach(job => {
          const row=document.createElement('div'); row.className='supplier-job-row is-'+job.status;
          const main=document.createElement('div'); main.className='supplier-job-main';
          const name=document.createElement('strong'); name.textContent=job.supplier_name || 'Поставщик';
          const message=document.createElement('span'); message.textContent=job.message || job.stage || '';
          main.append(name,message);
          const status=document.createElement('div'); status.className='supplier-job-status is-'+job.status; status.textContent=labels[job.status] || job.status;
          const meter=document.createElement('div'); meter.className='supplier-job-meter'; meter.setAttribute('role','progressbar'); meter.setAttribute('aria-valuemin','0'); meter.setAttribute('aria-valuemax','100'); meter.setAttribute('aria-valuenow',String(job.progress));
          const fill=document.createElement('i'); fill.style.width=Math.max(0,Math.min(100,Number(job.progress)||0))+'%'; meter.append(fill);
          const pct=document.createElement('b'); pct.className='supplier-job-percent'; pct.textContent=(Number(job.progress)||0)+'%';
          row.append(main,status,meter,pct); list.append(row);
        });
        return items.some(job => ['queued','running'].includes(job.status));
      };
      let timer=null;
      const refresh = () => fetch(root.dataset.url,{credentials:'same-origin',headers:{'Accept':'application/json'}}).then(r=>r.ok?r.json():null).then(data=>{
        if(!data||!Array.isArray(data.items)) return;
        if(draw(data.items)){ if(timer===null) timer=window.setInterval(refresh,3000); }
        else if(timer!==null){ window.clearInterval(timer); timer=null; }
      }).catch(()=>{});
      if (root.querySelector('.supplier-job-row.is-queued, .supplier-job-row.is-running')) timer=window.setInterval(refresh,3000);
    })();
    </script>

    <?php if (!empty($reviews)): ?>
    <div class="card import-review-queue">
        <h2><?= e(__('Import review queue')) ?> <span class="count-pill"><?= count($reviews) ?></span></h2>
        <p class="muted"><?= e(__('Import review explanation')) ?></p>
        <?php foreach ($reviews as $review): $summary=$review['summary']; ?>
            <section class="import-review-item">
                <div class="page-head"><h3><?= e($review['supplier_name'] ?: __('Supplier')) ?></h3><span class="mono">#<?= (int)$review['id'] ?> · <?= e($review['started_at']) ?></span></div>
                <?php if (in_array('first_import', $summary['reasons'] ?? [], true)): ?><p class="muted"><?= e(__('First supplier import review')) ?></p><?php endif; ?>
                <div class="import-review-stats">
                    <span><?= e(__('Current products')) ?>: <b><?= (int)($summary['existing_products']??0) ?></b></span>
                    <span><?= e(__('Incoming products')) ?>: <b><?= (int)($summary['incoming_products']??0) ?></b></span>
                    <span><?= e(__('Matched products')) ?>: <b><?= (int)($summary['matched_products']??0) ?></b></span>
                    <span><?= e(__('New products')) ?>: <b><?= (int)($summary['new_products']??0) ?></b></span>
                    <span><?= e(__('Products omitted')) ?>: <b><?= (int)($summary['missing_products']??0) ?> (<?= e($summary['missing_products_percent']??0) ?>%)</b></span>
                    <span><?= e(__('Prices missing')) ?>: <b><?= (int)($summary['missing_prices']??0) ?></b></span>
                    <span><?= e(__('Large price changes')) ?>: <b><?= (int)($summary['large_price_changes']??0) ?></b></span>
                    <span><?= e(__('Stock and availability conflicts')) ?>: <b><?= (int)($summary['stock_mismatches']??0) ?></b></span>
                </div>
                <?php if (!empty($summary['price_change_samples'])): ?>
                    <div class="table-wrap"><table class="mini-table"><tr><th><?= e(__('External ID')) ?></th><th><?= e(__('Name')) ?></th><th><?= e(__('Price')) ?></th><th><?= e(__('New price')) ?></th><th><?= e(__('Change')) ?></th></tr>
                    <?php foreach(array_slice($summary['price_change_samples'],0,8) as $change): ?><tr><td class="mono"><?= e($change['external_id']) ?></td><td><?= e($change['name']) ?></td><td><?= e($change['old']) ?></td><td><?= e($change['new']) ?></td><td><?= e($change['change_percent']) ?>%</td></tr><?php endforeach; ?></table></div>
                <?php endif; ?>
                <?php if (!empty($summary['stock_mismatch_samples'])): ?><div class="table-wrap"><table class="mini-table"><tr><th><?= e(__('External ID')) ?></th><th><?= e(__('Name')) ?></th><th><?= e(__('Available')) ?></th><th><?= e(__('Quantity')) ?></th></tr>
                    <?php foreach(array_slice($summary['stock_mismatch_samples'],0,8) as $mismatch): ?><tr><td class="mono"><?= e($mismatch['external_id']) ?></td><td><?= e($mismatch['name']) ?></td><td><?= e($mismatch['available']?__('Available state yes'):__('Available state no')) ?></td><td><?= e($mismatch['quantity']) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
                <?php if (!empty($summary['missing_product_samples'])): ?><div class="table-wrap"><table class="mini-table"><tr><th><?= e(__('Products omitted')) ?></th><th><?= e(__('Name')) ?></th></tr>
                    <?php foreach(array_slice($summary['missing_product_samples'],0,8) as $missing): ?><tr><td class="mono"><?= e($missing['external_id']) ?></td><td><?= e($missing['name']) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
                <div class="import-review-actions">
                    <form method="post" action="<?= e(base_url('/suppliers/imports/'.(int)$review['id'].'/apply')) ?>" onsubmit="return confirm('<?= e(__('Import apply confirm')) ?>')"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="btn btn-primary"><?= e(__('Apply import')) ?></button></form>
                    <form method="post" action="<?= e(base_url('/suppliers/imports/'.(int)$review['id'].'/reject')) ?>" onsubmit="return confirm('<?= e(__('Import reject confirm')) ?>')"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="btn btn-danger"><?= e(__('Reject import')) ?></button></form>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="card">
        <h2><?= e(__('Add supplier feed')) ?></h2>
        <form id="supplier-add-form" method="post" action="<?= e(base_url('/suppliers/upload')) ?>" enctype="multipart/form-data" class="form-row">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <label class="grow"><?= e(__('Supplier name')) ?>
                <input type="text" name="name" required placeholder="<?= e(__('Supplier name placeholder')) ?>">
            </label>
            <div class="supplier-source-picker" role="group" aria-label="<?= e(__('Supplier source type')) ?>">
                <span><?= e(__('Supplier source type')) ?></span>
                <label class="supplier-source-option"><input type="radio" name="supplier_source_mode" value="url" checked> <?= e(__('Supplier source URL option')) ?></label>
                <label class="supplier-source-option"><input type="radio" name="supplier_source_mode" value="file"> <?= e(__('Supplier source file option')) ?></label>
            </div>
            <label class="grow2 supplier-source-field" data-supplier-source="url"><?= e(__('Supplier feed URL')) ?>
                <input type="url" name="source_url" required placeholder="https://supplier.com/catalog.xml">
            </label>
            <label class="file-col supplier-source-field" data-supplier-source="file" hidden><?= e(__('Supplier feed file')) ?>
                <input type="file" name="xml" disabled accept=".xml,.csv,.json,.xlsx,.txt,application/xml,text/xml,text/csv,application/json,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
            </label>
            <label class="narrow"><?= e(__('Supplier markup')) ?>
                <input type="text" name="markup_percent" value="0" placeholder="15">
            </label>
            <label class="narrow"><?= e(__('Sync interval')) ?>
                <input type="text" name="sync_interval_hours" placeholder="24">
            </label>
            <button type="submit" class="btn btn-primary"><?= e(__('Upload and process')) ?></button>
        </form>
        <p class="supplier-add-steps"><?= e(__('Supplier add steps')) ?></p>
        <p class="help-text"><?= e(__('Supplier feed help')) ?></p>
        <script>
        (() => {
          const form=document.getElementById('supplier-add-form');
          if(!form) return;
          const panels=[...form.querySelectorAll('[data-supplier-source]')];
          const setMode=mode=>panels.forEach(panel=>{
            const active=panel.dataset.supplierSource===mode;
            panel.hidden=!active;
            const input=panel.querySelector('input');
            input.disabled=!active;
            input.required=active;
          });
          form.querySelectorAll('[name="supplier_source_mode"]').forEach(radio=>radio.addEventListener('change',()=>setMode(radio.value)));
          setMode(form.querySelector('[name="supplier_source_mode"]:checked')?.value||'url');
        })();
        </script>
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
                        <a href="<?= e(base_url('/suppliers/' . (int)$s['id'] . '/mapping')) ?>"><?= e(__('Map feed fields')) ?></a>
                    </td>
                    <td><?= (int)$s['categories_count'] ?></td>
                    <td><?= (int)$s['products_count'] ?></td>
                    <td><?= e($s['format']) ?></td>
                    <td>
                        <input form="<?= e($formId) ?>" class="cell-input" type="url" name="source_url" value="<?= e($s['source_url']) ?>" placeholder="<?= e(__('Supplier feed URL')) ?>">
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
