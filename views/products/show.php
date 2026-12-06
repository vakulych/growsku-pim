<?php  ?>
<?php
$__cover = $images[0]['url'] ?? '';
$__chain = array_map(fn($c) => $c['name'], $chain ?? []);
$__cur = $p['currency'] ?: 'UAH';
?>
<div class="page product-page">
    <a href="<?= e(base_url('/catalog?supplier=' . (int)$p['supplier_id'])) ?>" class="back-link js-back-catalog"><?= e(__('Back to catalog')) ?></a>
    <div class="pe-head">
        <div class="pe-cover"><?php if ($__cover): ?><img src="<?= e($__cover) ?>" alt="" onerror="this.remove()"><?php endif; ?></div>
        <div class="pe-title">
            <?php if ($__chain): ?><div class="pe-crumbs" title="<?= e($p['category_external_id']) ?>"><?= e(implode(' / ', $__chain)) ?></div><?php endif; ?>
            <h1><?= e($p['name']) ?></h1>
            <div class="pe-meta">
                <span class="mono">ID <?= e($p['external_id']) ?></span>
                <?php if ($p['article']): ?><span class="pe-dot"></span><span><?= e(__('article short')) ?> <span class="mono"><?= e($p['article']) ?></span></span><?php endif; ?>
                <span class="pe-dot"></span>
                <?php if ($p['available']): ?><span class="pe-badge pe-ok"><?= e(__('In stock')) ?></span><?php else: ?><span class="pe-badge pe-no"><?= e(__('Out of stock')) ?></span><?php endif; ?>
                <?php if ($p['is_edited']): ?><span class="pe-badge pe-edit"><?= e(__('edited')) ?></span><?php endif; ?>
                <?php if (!empty($p['last_exported_at'])): ?>
                    <span class="pe-badge"><?= e(__('Last export')) ?>: <?= e($p['last_exported_at']) ?> (×<?= (int)$p['export_count'] ?>)</span>
                <?php else: ?>
                    <span class="pe-badge"><?= e(__('Not exported')) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="pe-kpis">
            <div class="pe-kpi">
                <small><?= e(__('Price')) ?></small>
                <b><?= e($p['price'] !== '' && $p['price'] !== null ? $p['price'] : '—') ?> <i><?= e($__cur) ?></i></b>
                <?php if (!empty($p['old_price'])): ?><s><?= e($p['old_price']) ?> <?= e($__cur) ?></s><?php endif; ?>
            </div>
            <?php if (($p['quantity'] ?? '') !== '' && $p['quantity'] !== null): ?>
            <div class="pe-kpi">
                <small><?= e(__('Quantity')) ?></small>
                <b><?= e($p['quantity']) ?></b>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="two-col">
        <div>
            <form method="post" action="<?= e(base_url('/product/' . (int)$p['id'])) ?>" class="form" id="prod-form">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="_bool_submitted" value="1">

                <div class="tabs" id="prod-tabs">
                    <div class="tab-list">
                        <button type="button" class="tab-btn active" data-tab="main"><?= e(__('Main info')) ?></button>
                        <button type="button" class="tab-btn" data-tab="pricing"><?= e(__('Price')) ?></button>
                        <button type="button" class="tab-btn" data-tab="stock"><?= e(__('Stock section')) ?></button>
                        <button type="button" class="tab-btn" data-tab="dims"><?= e(__('Dimensions weight')) ?></button>
                        <button type="button" class="tab-btn" data-tab="seo"><?= e(__('SEO section')) ?></button>
                        <button type="button" class="tab-btn" data-tab="advanced"><?= e(__('Additional info')) ?></button>
                    </div>

                    <div class="tab-panel active" data-tab="main">
                        <div class="card">
                            <label><?= e(__('Name')) ?><input type="text" name="name" value="<?= e($p['name']) ?>" required></label>
                            <div class="grid-2">
                                <label><?= e(__('Article')) ?><input type="text" name="article" value="<?= e($p['article']) ?>"></label>
                                <label><?= e(__('Supplier article')) ?><input type="text" name="supplier_article" value="<?= e($p['supplier_article']) ?>"></label>
                                <label><?= e(__('Brand')) ?><input type="text" name="vendor" value="<?= e($p['vendor']) ?>"></label>
                                <label><?= e(__('Manufacturer')) ?><input type="text" name="manufacturer" value="<?= e($p['manufacturer']) ?>"></label>
                                <label><?= e(__('EAN13')) ?><input type="text" name="ean13" value="<?= e($p['ean13']) ?>"></label>
                                <label><?= e(__('UPC')) ?><input type="text" name="upc" value="<?= e($p['upc']) ?>"></label>
                            </div>
                            <div class="fs-sep"></div>
                            <label><?= e(__('Short description')) ?>
                                <textarea class="html-source-editor" name="short_description" rows="3" spellcheck="false" wrap="off"><?= e($p['short_description']) ?></textarea>
                            </label>
                            <label><?= e(__('Description')) ?>
                                <textarea class="html-source-editor" name="description" rows="12" spellcheck="false" wrap="off"><?= e($p['description']) ?></textarea>
                                <small class="field-hint"><?= e(__('HTML source editor hint')) ?></small>
                            </label>
                            <div class="ai-card-tools">
                                <button type="button" class="btn btn-sm" id="generate-ai-card"><?= e(__('AI card generate')) ?></button>
                                <span id="ai-card-status" role="status" class="muted"></span>
                                <div id="ai-card-preview" class="card ai-card-preview" hidden>
                                    <p><?= e(__('AI card review hint')) ?></p>
                                    <div class="table-wrap"><table class="mini-table"><tbody></tbody></table></div>
                                    <label class="check-inline"><input type="checkbox" id="ai-card-overwrite"> <?= e(__('AI card overwrite')) ?></label>
                                    <button type="button" class="btn btn-primary" id="apply-ai-card"><?= e(__('AI card apply')) ?></button>
                                </div>
                            </div>
                            <label><?= e(__('Tags')) ?>
                                <input type="text" name="tags" value="<?= e($p['tags']) ?>" placeholder="tag1, tag2, tag3">
                            </label>
                            <div class="grid-2">
                                <label><?= e(__('Page URL')) ?><input type="url" name="url" value="<?= e($p['url']) ?>"></label>
                                <label><?= e(__('Video')) ?><input type="url" name="video" value="<?= e($p['video']) ?>"></label>
                            </div>
                            <div class="fs-sep"></div>
                            <div class="check-group">
                                <label class="check-inline"><input type="checkbox" name="available" value="1" <?= $p['available']?'checked':'' ?>> <?= e(__('In stock')) ?></label>
                                <label class="check-inline"><input type="checkbox" name="active" value="1" <?= $p['active']?'checked':'' ?>> <?= e(__('Active')) ?></label>
                                <label class="check-inline"><input type="checkbox" name="online_only" value="1" <?= !empty($p['online_only'])?'checked':'' ?>> <?= e(__('Online only')) ?></label>
                                <label class="check-inline"><input type="checkbox" name="on_sale" value="1" <?= !empty($p['on_sale'])?'checked':'' ?>> <?= e(__('On sale')) ?></label>
                            </div>
                            <div class="grid-2">
                                <label><?= e(__('Visibility')) ?>
                                    <select name="visibility">
                                        <option value="both"       <?= ($p['visibility']??'both')==='both'?'selected':'' ?>>both</option>
                                        <option value="catalog"    <?= ($p['visibility']??'')==='catalog'?'selected':'' ?>>catalog</option>
                                        <option value="search"     <?= ($p['visibility']??'')==='search'?'selected':'' ?>>search</option>
                                        <option value="none"       <?= ($p['visibility']??'')==='none'?'selected':'' ?>>none</option>
                                    </select>
                                </label>
                                <label><?= e(__('Condition')) ?>
                                    <select name="condition">
                                        <option value="new"         <?= ($p['condition']??'new')==='new'?'selected':'' ?>>new</option>
                                        <option value="used"        <?= ($p['condition']??'')==='used'?'selected':'' ?>>used</option>
                                        <option value="refurbished" <?= ($p['condition']??'')==='refurbished'?'selected':'' ?>>refurbished</option>
                                    </select>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="tab-panel" data-tab="pricing">
                        <div class="card">
                            <div class="grid-2">
                                <label><?= e(__('Price')) ?><input type="text" name="price" value="<?= e($p['price']) ?>"></label>
                                <label><?= e(__('Wholesale price')) ?><input type="text" name="wholesale_price" value="<?= e($p['wholesale_price']) ?>"></label>
                                <label><?= e(__('Old price')) ?><input type="text" name="old_price" value="<?= e($p['old_price']) ?>"></label>
                                <label><?= e(__('RRP (UAH)')) ?><input type="text" name="price_rrc_uah" value="<?= e($p['price_rrc_uah']) ?>"></label>
                                <label><?= e(__('Discount amount')) ?><input type="text" name="discount_amount" value="<?= e($p['discount_amount']) ?>"></label>
                                <label><?= e(__('Discount percent')) ?><input type="text" name="discount_percent" value="<?= e($p['discount_percent']) ?>"></label>
                                <label><?= e(__('Discount from')) ?><input type="date" name="discount_from" value="<?= e($p['discount_from']) ?>"></label>
                                <label><?= e(__('Discount to')) ?><input type="date" name="discount_to" value="<?= e($p['discount_to']) ?>"></label>
                                <label><?= e(__('Currency')) ?>
                                    <select name="currency">
                                        <?php foreach (['UAH','USD','EUR','PLN','GBP'] as $cur): ?>
                                            <option value="<?= e($cur) ?>" <?= ($p['currency']??'UAH')===$cur?'selected':'' ?>><?= e($cur) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label><?= e(__('Ecotax')) ?><input type="text" name="ecotax" value="<?= e($p['ecotax']) ?>"></label>
                                <label><?= e(__('Delivery addcost')) ?><input type="text" name="delivery_addcost" value="<?= e($p['delivery_addcost']) ?>"></label>
                                <label><?= e(__('Unit price ratio')) ?><input type="text" name="unit_price_ratio" value="<?= e($p['unit_price_ratio']) ?>" placeholder="kg / шт"></label>
                            </div>
                        </div>
                    </div>

                    <div class="tab-panel" data-tab="stock">
                        <div class="card">
                            <div class="grid-2">
                                <label><?= e(__('Balance')) ?><input type="text" name="balance" value="<?= e($p['balance']) ?>"></label>
                                <label><?= e(__('Quantity')) ?><input type="text" name="quantity" value="<?= e($p['quantity']) ?>"></label>
                                <label><?= e(__('Min quantity')) ?><input type="text" name="min_quantity" value="<?= e($p['min_quantity']) ?>"></label>
                                <label><?= e(__('Warehouse')) ?><input type="text" name="warehouse" value="<?= e($p['warehouse']) ?>"></label>
                                <label><?= e(__('Store ID')) ?><input type="text" name="store_id" value="<?= e($p['store_id']) ?>"></label>
                                <label><?= e(__('Available date')) ?><input type="date" name="available_date" value="<?= e($p['available_date']) ?>"></label>
                                <label><?= e(__('Product created at')) ?><input type="date" name="product_created_at" value="<?= e($p['product_created_at']) ?>"></label>
                            </div>
                            <label><?= e(__('Available now text')) ?><input type="text" name="available_now_text" value="<?= e($p['available_now_text']) ?>"></label>
                            <label><?= e(__('Available later text')) ?><input type="text" name="available_later_text" value="<?= e($p['available_later_text']) ?>"></label>
                            <div class="check-group">
                                <label class="check-inline"><input type="checkbox" name="available_for_order" value="1" <?= !empty($p['available_for_order'])?'checked':'' ?>> <?= e(__('Available for order')) ?></label>
                                <label class="check-inline"><input type="checkbox" name="action_when_out_of_stock" value="1" <?= !empty($p['action_when_out_of_stock'])?'checked':'' ?>> <?= e(__('Action when out of stock')) ?></label>
                                <label class="check-inline"><input type="checkbox" name="advanced_stock_management" value="1" <?= !empty($p['advanced_stock_management'])?'checked':'' ?>> <?= e(__('Advanced stock management')) ?></label>
                                <label class="check-inline"><input type="checkbox" name="depends_on_stock" value="1" <?= !empty($p['depends_on_stock'])?'checked':'' ?>> <?= e(__('Depends on stock')) ?></label>
                            </div>
                        </div>
                    </div>

                    <div class="tab-panel" data-tab="dims">
                        <div class="card">
                            <div class="grid-2">
                                <label><?= e(__('Width')) ?><input type="text" name="width" value="<?= e($p['width']) ?>"></label>
                                <label><?= e(__('Height')) ?><input type="text" name="height" value="<?= e($p['height']) ?>"></label>
                                <label><?= e(__('Depth')) ?><input type="text" name="depth" value="<?= e($p['depth']) ?>"></label>
                                <label><?= e(__('Weight')) ?><input type="text" name="weight" value="<?= e($p['weight']) ?>"></label>
                            </div>
                        </div>
                    </div>

                    <div class="tab-panel" data-tab="seo">
                        <div class="card">
                            <label><?= e(__('Meta title')) ?><input type="text" name="meta_title" value="<?= e($p['meta_title']) ?>" maxlength="255"></label>
                            <label><?= e(__('Meta description')) ?><textarea name="meta_description" rows="2" maxlength="500"><?= e($p['meta_description']) ?></textarea></label>
                            <label><?= e(__('Meta keywords')) ?><input type="text" name="meta_keywords" value="<?= e($p['meta_keywords']) ?>"></label>
                            <label><?= e(__('Slug (URL)')) ?><input type="text" name="slug" value="<?= e($p['slug']) ?>" placeholder="auto-generate-from-name"></label>
                        </div>
                    </div>

                    <div class="tab-panel" data-tab="advanced">
                        <div class="card">
                            <div class="check-group">
                                <label class="check-inline"><input type="checkbox" name="customizable" value="1" <?= !empty($p['customizable'])?'checked':'' ?>> <?= e(__('Customizable')) ?></label>
                                <label class="check-inline"><input type="checkbox" name="uploadable_files" value="1" <?= !empty($p['uploadable_files'])?'checked':'' ?>> <?= e(__('Uploadable files')) ?></label>
                                <label class="check-inline"><input type="checkbox" name="text_fields" value="1" <?= !empty($p['text_fields'])?'checked':'' ?>> <?= e(__('Text fields')) ?></label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button class="btn btn-primary btn-lg" type="submit"><?= e(__('Save')) ?></button>
                    <a class="btn btn-lg js-back-catalog" href="<?= e(base_url('/catalog?supplier=' . (int)$p['supplier_id'])) ?>"><?= e(__('Back to catalog')) ?></a>
                    <span class="dirty-hint"><?= e(__('Unsaved changes')) ?></span>
                </div>
            </form>

            <section class="card" id="preferred-offer">
<?php if(!empty($p['preferred_offer_id'])): ?><script>document.addEventListener('DOMContentLoaded',()=>{<?= json_encode(\App\PreferredOffer::FIELDS) ?>.forEach(k=>document.querySelectorAll('#prod-form [name="'+k+'"]').forEach(e=>e.disabled=true));});</script><?php endif; ?>
<h2><?= e(__('Preferred supplier')) ?></h2><p><?= e(__('Preferred supplier hint')) ?></p>
<?php if (!empty($p['preferred_offer_id'])): ?><p><a href="<?= e(base_url('/product/'.(int)$p['preferred_offer_id'])) ?>"><?= e(__('Source offer')) ?> #<?= (int)$p['preferred_offer_id'] ?></a></p><?php endif; ?>
<?php if (\App\Auth::isAdmin()): ?><form class="form" method="post" action="<?= e(base_url('/product/'.(int)$p['id'].'/preferred-offer')) ?>">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
<select id="preferred-offer-select"><option value="0"><?= e(__('Own supplier')) ?></option>
<?php foreach($offers as $offer): ?><option value="<?= (int)$offer['id'] ?>" <?= (int)$p['preferred_offer_id']===(int)$offer['id']?'selected':'' ?>><?= e($offer['supplier_name'].' · #'.$offer['id'].' · '.$offer['name'].' · '.$offer['price'].' '.$offer['currency']) ?></option><?php endforeach; ?></select>
<label><?= e(__('Source offer ID')) ?><input type="number" min="0" name="offer_id" id="preferred-offer-id" value="<?= (int)($p['preferred_offer_id']??0) ?>"></label>
<button class="btn"><?= e(__('Save')) ?></button></form>
<script>document.getElementById('preferred-offer-select').addEventListener('change',function(){document.getElementById('preferred-offer-id').value=this.value;});</script>
<?php endif; ?></section>
            <div class="card">
                <h2><?= e(__('Characteristics')) ?></h2>
                <form method="post" action="<?= e(base_url('/product/' . (int)$p['id'] . '/params')) ?>" id="params-form">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <div id="params-list">
                        <?php foreach ($params as $pr): ?>
                            <div class="param-row">
                                <input type="text" name="pname[]"  value="<?= e($pr['name']) ?>"  placeholder="<?= e(__('Parameter name')) ?>">
                                <input type="text" name="pvalue[]" value="<?= e($pr['value']) ?>" placeholder="<?= e(__('Value')) ?>">
                                <button type="button" class="btn btn-sm btn-danger btn-remove-param">×</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn btn-sm" id="generate-params"><?= e(__('AI generate')) ?></button><p id="ai-params-status" role="status" style="margin:8px 0"></p>
                    <div id="ai-params-preview" hidden><p><?= e(__('AI review hint')) ?></p><table class="mini-table"><tbody></tbody></table><button type="button" class="btn" id="apply-ai-params"><?= e(__('AI apply')) ?></button><button type="button" class="btn" id="dismiss-ai-params"><?= e(__('Cancel')) ?></button></div>
                    <button type="button" class="btn btn-sm" id="add-param"><?= e(__('Add row')) ?></button>
                    <button type="submit" class="btn"><?= e(__('Save characteristics')) ?></button>
                </form>
            </div>
        </div>

        <div>
            <?php if(\App\Auth::isAdmin()): ?>
            <section class="card ai-style-card">
                <div class="ai-style-head"><h2><?= e(__('AI tone and examples')) ?></h2><a href="<?= e(base_url('/features/ai')) ?>"><?= e(__('Settings')) ?></a></div>
                <div class="ai-example-row">
                    <div class="ai-example-copy"><strong><?= e(__('Characteristics')) ?></strong><p><?= e(__('AI example hint')) ?></p></div>
                    <form method="post" action="<?= e(base_url('/product/'.(int)$p['id'].'/ai-example')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="btn btn-sm"><?= e(__('AI remember')) ?></button></form>
                </div>
                <div class="ai-example-row">
                    <div class="ai-example-copy"><strong><?= e(__('Description')) ?></strong><p><?= e(__('AI card example hint')) ?></p></div>
                    <form method="post" action="<?= e(base_url('/product/'.(int)$p['id'].'/ai-card-example')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="btn btn-sm"><?= e(__('AI card remember')) ?></button></form>
                </div>
            </section>
            <?php endif; ?>
            <div class="card">
                <h2><?= e(__('Photo')) ?> (<?= count($images) ?>)</h2>
                <p class="images-hint"><?= e(__('Drag to reorder')) ?></p>
                <form method="post" action="<?= e(base_url('/product/' . (int)$p['id'] . '/images')) ?>" id="images-form">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <div id="images-list">
                        <?php foreach ($images as $i => $img): ?>
                            <div class="img-row">
                                <span class="img-drag" draggable="true" title="<?= e(__('Drag to reorder')) ?>"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="8" cy="5" r="1.6"/><circle cx="8" cy="12" r="1.6"/><circle cx="8" cy="19" r="1.6"/><circle cx="15" cy="5" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="15" cy="19" r="1.6"/></svg></span>
                                <div class="img-thumb-wrap">
                                    <img src="<?= e($img['url']) ?>" onerror="this.style.display='none'">
                                    <?php if ($i === 0): ?><span class="img-cover-badge"><?= e(__('Cover photo')) ?></span><?php endif; ?>
                                </div>
                                <input type="url" name="image_url[]" value="<?= e($img['url']) ?>">
                                <button type="button" class="btn btn-sm btn-danger btn-remove-img">×</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn btn-sm" id="add-image"><?= e(__('Add photo')) ?></button>
                    <button type="submit" class="btn"><?= e(__('Save photo')) ?></button>
                </form>
            </div>

            <div class="card" id="translations-card">
                <h2><?= e(__('Translations')) ?></h2>
                <p class="images-hint"><?= e(__('Translate hint')) ?></p>
                <div class="tr-auto-row">
                    <select id="tr-source" aria-label="<?= e(__('Source language')) ?>"><option value="auto"><?= e(__('Auto detect')) ?></option><option value="uk">Українська</option><option value="ru">Русский</option><option value="en">English</option></select>
                    <button type="button" class="btn btn-sm" id="btn-auto-translate"><?= e(__('Auto translate btn')) ?></button>
                    <label class="check-inline tr-overwrite"><input type="checkbox" id="tr-overwrite"> <?= e(__('Overwrite existing')) ?></label>
                    <span class="tr-status" id="tr-status"></span>
                </div>
                <?php $trBy = []; foreach (($translations ?? []) as $tr) $trBy[$tr['lang']] = $tr; ?>
                <form method="post" action="<?= e(base_url('/product/' . (int)$p['id'] . '/translations')) ?>" class="form" id="translations-form">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <div class="tabs" id="tr-tabs">
                        <div class="tab-list">
                            <?php foreach (['uk'=>'UA','ru'=>'RU','en'=>'EN'] as $code=>$label): ?>
                                <button type="button" class="tab-btn<?= $code==='uk'?' active':'' ?>" data-tab="tr-<?= e($code) ?>"><?= e($label) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <?php foreach (['uk'=>'UA','ru'=>'RU','en'=>'EN'] as $code=>$label): $tr=$trBy[$code]??[]; ?>
                            <div class="tab-panel<?= $code==='uk'?' active':'' ?>" data-tab="tr-<?= e($code) ?>">
                                <label><?= e(__('Name')) ?><input type="text" name="tr_name[<?= e($code) ?>]" data-tr-field="name" data-tr-lang="<?= e($code) ?>" value="<?= e($tr['name'] ?? '') ?>"></label>
                                <label><?= e(__('Short description')) ?><textarea class="html-source-editor" name="tr_short[<?= e($code) ?>]" data-tr-field="short_description" data-tr-lang="<?= e($code) ?>" rows="3" spellcheck="false" wrap="off"><?= e($tr['short_description'] ?? '') ?></textarea></label>
                                <label><?= e(__('Description')) ?><textarea class="html-source-editor" name="tr_desc[<?= e($code) ?>]" data-tr-field="description" data-tr-lang="<?= e($code) ?>" rows="8" spellcheck="false" wrap="off"><?= e($tr['description'] ?? '') ?></textarea><small class="field-hint"><?= e(__('HTML source editor hint')) ?></small></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button class="btn" type="submit"><?= e(__('Save translations')) ?></button>
                </form>
            </div>

            <div class="card">
                <h2>История цен и остатков</h2>
                <?php if (empty($history)): ?>
                    <p class="muted">Изменений пока нет.</p>
                <?php else: ?>
                    <div class="table-wrap">
                    <table class="mini-table">
                        <tr><th>Дата</th><th>Поле</th><th>Было</th><th>Стало</th><th>Источник</th></tr>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td><?= e($h['created_at']) ?></td><td><?= e($h['field']) ?></td>
                                <td><?= e($h['old_value']) ?></td><td><?= e($h['new_value']) ?></td><td><?= e($h['source']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
