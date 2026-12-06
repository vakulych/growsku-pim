<?php ?>
<div class="page">
    <div class="page-head">
        <div>
            <h1><?= e(__('Map feed fields')) ?> · <?= e($supplier['name']) ?></h1>
            <div class="page-sub"><?= e(__('Supplier mapping help')) ?></div>
        </div>
        <a class="btn" href="<?= e(base_url('/suppliers')) ?>">← <?= e(__('Suppliers')) ?></a>
    </div>

    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <div class="card">
        <h2><?= e(__('Feed columns')) ?></h2>
        <p class="muted"><?= e(__('Supplier mapping auto hint')) ?></p>
        <?php if ($headers): ?><datalist id="supplier-feed-columns"><?php foreach($headers as $header): ?><option value="<?= e($header) ?>"><?php endforeach; ?></datalist><p class="help-text"><?= e(__('Detected columns')) ?>: <?= e(implode(' · ', $headers)) ?></p><?php endif; ?>
        <form method="post" action="<?= e(base_url('/suppliers/' . (int)$supplier['id'] . '/mapping')) ?>" class="form grid-2">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <?php foreach ($fields as $field => $label): ?>
                <label><?= e($label) ?>
                    <input type="text" name="mapping[<?= e($field) ?>]" value="<?= e($mapping[$field] ?? '') ?>" maxlength="120" placeholder="<?= e(__('Auto detect')) ?>" list="supplier-feed-columns">
                </label>
            <?php endforeach; ?>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit"><?= e(__('Save mapping')) ?></button>
                <a class="btn" href="<?= e(base_url('/suppliers')) ?>"><?= e(__('Cancel')) ?></a>
            </div>
        </form>
    </div>

    <div class="card">
        <h2><?= e(__('Apply mapping')) ?></h2>
        <p class="muted"><?= e(__('Supplier mapping apply hint')) ?></p>
        <form method="post" action="<?= e(base_url('/suppliers/' . (int)$supplier['id'] . '/reparse')) ?>">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button class="btn btn-primary" type="submit"><?= e(__('Sync now')) ?></button>
        </form>
    </div>
</div>
