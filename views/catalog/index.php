<?php  ?>
<div class="catalog-app" data-active-supplier="<?= (int)$active ?>">
    <div class="catalog-topline">
        <div class="supplier-picker">
            <label><?= e(__('Supplier')) ?>:</label>
            <select id="supplier-select">
                <?php foreach ($suppliers as $s): ?>
                    <option value="<?= (int)$s['id'] ?>" <?= $s['id']==$active?'selected':'' ?>>
                        <?= e($s['name']) ?> (<?= (int)$s['products_count'] ?> <?= e(__('items short')) ?>)
                    </option>
                <?php endforeach; ?>
                <?php if (!$suppliers): ?><option value="0"><?= e(__('No suppliers option')) ?></option><?php endif; ?>
            </select>
            <a class="btn btn-sm" href="<?= e(base_url('/suppliers')) ?>"><?= e(__('Add supplier')) ?></a>
        </div>
        <div class="header-stats" id="header-stats"></div>
        <div class="selection-bar">
            <span id="selection-count" class="pill"><?= e(__('Selected')) ?>: 0</span>
            <button class="btn btn-sm" id="btn-clear-selection"><?= e(__('Reset')) ?></button>
            <button class="btn btn-sm" id="btn-bulk"><?= e(__('Bulk edit')) ?></button>
            <a class="btn btn-sm" href="<?= e(base_url('/team-work')) ?>"><?= e(__('Team workflow')) ?></a>
            <a class="btn btn-primary btn-sm" href="<?= e(base_url('/workflow/queue')) ?>"><?= e(app_lang()==='ru'?'Конвейер карточек':'Конвеєр карток') ?> →</a>
            <a class="btn btn-primary btn-sm" href="<?= e(base_url('/team-work')) ?>"><?= e(__('Update to')) ?> →</a>
        </div>
    </div>

    <div class="catalog-body">
        <aside class="sidebar">
            <div class="side-head">
                <div class="search-box">
                    <input id="cat-search" placeholder="<?= e(__('Search category')) ?>" autocomplete="off">
                </div>
                <div class="tree-tools">
                    <button type="button" class="tree-tool" id="tree-expand" title="<?= e(__('Expand all')) ?>"><?= e(__('Expand all')) ?></button>
                    <button type="button" class="tree-tool" id="tree-collapse" title="<?= e(__('Collapse all')) ?>"><?= e(__('Collapse all')) ?></button>
                </div>
            </div>
            <div class="tree-wrap" id="tree-wrap"></div>
        </aside>

        <section class="main">
            <div class="list-head">
                <div class="list-head-main">
                    <nav class="crumbs" id="cat-crumbs" aria-label="breadcrumb"></nav>
                    <h2 id="cat-title"><?= e(__('All products')) ?></h2>
                </div>
                <div class="list-count" id="cat-count"></div>
            </div>
            <div class="toolbar">
                <div class="msearch-wrap">
                    <input class="msearch" id="prod-search" placeholder="<?= e(__('Search product')) ?>" autocomplete="off" title="<?= e(__('Shortcut hint')) ?>">
                    <button type="button" class="msearch-clear" id="prod-search-clear" aria-label="<?= e(__('Clear search')) ?>" style="display:none;">×</button>
                    <kbd class="msearch-kbd" id="prod-search-kbd">/</kbd>
                </div>
                <select id="sort-select">
                    <option value="name"><?= e(__('By name')) ?></option>
                    <option value="price_asc"><?= e(__('Price asc')) ?></option>
                    <option value="price_desc"><?= e(__('Price desc')) ?></option>
                    <option value="vendor"><?= e(__('By vendor')) ?></option>
                    <option value="avail"><?= e(__('Available first')) ?></option>
                </select>

                <div class="filters-popover" id="filters-popover">
                    <button type="button" class="btn btn-sm filters-trigger" id="filters-trigger">
                        <?= e(__('Filters')) ?>
                        <span class="filters-badge" id="filters-badge" style="display:none;">0</span>
                    </button>
                    <div class="filters-panel" id="filters-panel">
                        <label class="check"><input type="checkbox" class="filter-toggle" data-key="only_in_stock"> <?= e(__('Only in stock')) ?></label>
                        <label class="check"><input type="checkbox" class="filter-toggle" data-key="only_no_image"> <?= e(__('Only without image')) ?></label>
                        <label class="check"><input type="checkbox" class="filter-toggle" data-key="only_no_descr"> <?= e(__('Only without description')) ?></label>
                        <div class="filters-panel-divider"></div>
                        <label class="check"><input type="checkbox" class="filter-toggle" data-key="only_edited"> <?= e(__('Only edited')) ?></label>
                        <label class="check"><input type="checkbox" class="filter-toggle" data-key="only_exported"> <?= e(__('Only exported')) ?></label>
                        <label class="check"><input type="checkbox" class="filter-toggle" data-key="only_not_exported"> <?= e(__('Not exported')) ?></label>
                        <button class="btn btn-sm filters-reset" id="btn-reset-filters"><?= e(__('Reset filters')) ?></button>
                    </div>
                </div>

                <div class="toolbar-spacer"></div>
                <label class="check"><input type="checkbox" id="select-all"> <?= e(__('Select all on page')) ?></label>
                <div class="count-pill" id="toolbar-count"></div>
                <select id="per-select" title="<?= e(__('Per page')) ?>">
                    <option value="30">30</option>
                    <option value="60">60</option>
                    <option value="120">120</option>
                    <option value="240">240</option>
                </select>
                <div class="seg" role="group" aria-label="view">
                    <button type="button" class="seg-btn" data-view="grid" title="<?= e(__('View grid')) ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                    </button>
                    <button type="button" class="seg-btn" data-view="list" title="<?= e(__('View list')) ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/></svg>
                    </button>
                </div>
            </div>
            <div class="chips" id="active-chips" style="display:none;"></div>

            <div class="bulk-bar" id="bulk-bar" style="display:none;">
                <b><?= e(__('Bulk edit')) ?>:</b>
                <label><?= e(__('Bulk markup')) ?>
                    <input type="text" id="bulk-markup" placeholder="+10 / -5" style="width:110px;">
                    <button class="btn btn-sm btn-primary" data-bulk="markup"><?= e(__('Apply')) ?></button>
                </label>
                <label><?= e(__('Bulk stock')) ?>
                    <button class="btn btn-sm" data-bulk="available" data-value="1"><?= e(__('In stock')) ?></button>
                    <button class="btn btn-sm" data-bulk="available" data-value="0"><?= e(__('Out of stock')) ?></button>
                </label>
                <button class="btn btn-sm" data-bulk="clear_export">↻ <?= e(__('Not exported')) ?></button>
                <button class="btn btn-sm btn-danger" data-bulk="delete"><?= e(__('Delete')) ?></button>
            </div>

            <div class="product-scroll" id="product-scroll">
                <div class="product-grid" id="product-grid"></div>
                <div class="plist" id="product-list" style="display:none;">
                    <table class="plist-table">
                        <thead>
                            <tr>
                                <th class="c-sel"></th>
                                <th class="c-thumb"></th>
                                <th class="c-name sortable" data-sort="name"><?= e(__('Name')) ?></th>
                                <th class="c-brand sortable" data-sort="vendor"><?= e(__('Brand')) ?></th>
                                <th class="c-status sortable" data-sort="avail"><?= e(__('Status')) ?></th>
                                <th class="c-price sortable" data-sort="price"><?= e(__('Price')) ?></th>
                                <th class="c-act"></th>
                            </tr>
                        </thead>
                        <tbody id="product-rows"></tbody>
                    </table>
                </div>
                <div class="no-results" id="no-results" style="display:none;" data-default="<?= e(__('Nothing found')) ?>"><?= e(__('Nothing found')) ?></div>
                <div class="pager-wrap" id="pager-wrap">
                    <div class="pager-info" id="pager-info"></div>
                    <div class="pager" id="pager"></div>
                </div>
            </div>
        </section>
    </div>
</div>
<meta id="csrf" data-token="<?= e(csrf_token()) ?>">
